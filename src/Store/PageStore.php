<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 페이지 구성 저장소 — `builder_pages`(페이지 키·상태별 한 줄)와 `builder_page_history`.
 *
 * - 조회는 늘 `status` 조건을 건다. 날것 SQL 을 쓰지 않는다(쿼리 빌더만, 표 별칭 없음).
 * - 게시할 때 그 전 게시본을 이력에 남긴다. 게시 판 번호는 페이지 안에서 늘 커진다({@see PageRevisions}).
 * - 이력 종류: 게시 `publish`, 프리셋 적용 전 `preset_backup`, 가져오기 전 `import_backup`(표식 home-widgets),
 *   0.8.0 바로 편집 저장 전 `direct_backup`. 이력 표 읽기·넣기·자르기는 {@see PageHistory}.
 * - 0.8.0: 초안 줄 쓰기와 초안이 기댄 게시 판 번호(`revision`)는 {@see PageDrafts}.
 */
final class PageStore implements PageRepository
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const HISTORY_KEEP = 10;

    public const BACKUP_KEEP = 5;

    public const KIND_PUBLISH = 'publish';

    public const KIND_PRESET_BACKUP = 'preset_backup';

    public const KIND_IMPORT_BACKUP = 'import_backup';

    public const IMPORT_KEEP = 5;

    /** 0.8.0: the published layout just before a direct save; history per page = 5 rows in total (all kinds) */
    public const KIND_DIRECT_BACKUP = 'direct_backup';
    public const HISTORY_TOTAL = 5;

    private const PAGES = 'builder_pages';

    private ?PageHistory $history = null;

    private ?PageDrafts $drafts = null;

    /**
     * @return array{config: array<string, mixed>, revision: int, schema_version: int, updated_at: string|null}|null
     */
    public function find(string $pageKey, string $status): ?array
    {
        $this->assertStatus($status);

        $row = DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', $status)
            ->first(['config', 'revision', 'schema_version', 'updated_at']);

        if ($row === null) {
            return null;
        }

        return [
            'config' => $this->decode($row->config),
            'revision' => (int) $row->revision,
            'schema_version' => (int) $row->schema_version,
            'updated_at' => $row->updated_at !== null ? (string) $row->updated_at : null,
        ];
    }

    /**
     * 이력 목록 — 시각·수정자 id·판 번호·종류·프리셋 id 만(구성 본문 없음). 최근 것부터({@see PageHistory::list()}).
     * @return list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null, kind: string, preset: string|null}>
     */
    public function historyList(string $pageKey): array
    {
        return $this->history()->list($pageKey);
    }

    /**
     * 가장 최근 백업 이력 id(없으면 null) — artisan 내보내기용. 기본은 「프리셋 적용 전 백업」, 1e: 「가져오기 전 백업」도.
     */
    public function latestBackupId(string $pageKey, string $kind = self::KIND_PRESET_BACKUP): ?int
    {
        return $this->history()->latestBackupId($pageKey, $kind);
    }

    /**
     * home-widgets 구성을 초안에 가져온다(1e, 명령서 4-2) — 프리셋 적용과 같은 한 트랜잭션(백업 `import_backup` → 초안).
     * 백업이 실패하면 초안을 쓰지 않는다. 게시본은 바꾸지 않는다. 1e-3(4-2): `$unchanged` 를 주면 같은 트랜잭션에서 초안 행을
     * 잠근 뒤 (초안 구성, 초안 schema_version 원값)으로 묻고, 참이면 아무것도 쓰지 않고 false 를 돌려준다.
     *
     * @param  array<string, mixed>  $config  정제된 구성
     * @param  (callable(array<string, mixed>, mixed): bool)|null  $unchanged
     * @return int|false|null 백업 이력 id(백업할 것이 없었으면 null, 같은 구성이라 쓰지 않았으면 false)
     */
    public function applyImport(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $source, ?callable $unchanged = null): int|false|null
    {
        return $this->backupThenDraft($pageKey, $config, $schemaVersion, $userId, self::KIND_IMPORT_BACKUP, $source, $unchanged);
    }

    /**
     * 프리셋을 초안에 적용한다(1d-2, 명령서 4-6) — 한 트랜잭션:
     *   1. 현재 구성을 백업(초안이 있으면 초안, 없으면 게시본, 둘 다 없으면 백업 없음) — 이력 표에 `preset_backup` 표식·시각
     *   2. 정제된 프리셋 구성을 **초안**에 쓴다
     *   3. 게시본은 바꾸지 않는다
     * 1 이 실패하면 2 를 하지 않는다(예외 → 트랜잭션 전부 되돌림).
     *
     * @param  array<string, mixed>  $config  정제된(게시판 slug 를 푼) 프리셋 구성
     * @return int|null 백업 이력 id(백업할 것이 없었으면 null)
     */
    public function applyPreset(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $presetId): ?int
    {
        return $this->backupThenDraft($pageKey, $config, $schemaVersion, $userId, self::KIND_PRESET_BACKUP, $presetId);
    }

    /**
     * 프리셋 적용·가져오기 공통(한 트랜잭션): 지금 구성 백업(`$kind`·표식 `$marker`) → 초안 쓰기 → 종류별 상한.
     *
     * @param  array<string, mixed>  $config
     */
    private function backupThenDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $kind, string $marker, ?callable $unchanged = null): int|false|null
    {
        // 0.8.0: body moved to PageDrafts (same queries and order)
        return $this->drafts()->backupThenReplace($this->history(), $pageKey, $this->encode($config), $schemaVersion, $userId, $kind, $marker, $unchanged);
    }

    /**
     * @return array{config: array<string, mixed>, revision: int, schema_version: int}|null
     */
    public function historyFind(string $pageKey, int $historyId): ?array
    {
        return $this->history()->find($pageKey, $historyId);
    }

    /**
     * 초안 한 줄을 넣거나 바꾼다(편집 저장 — 초안이 기댄 판 번호는 {@see PageDrafts::write()}).
     *
     * @param  array<string, mixed>  $config  정제된 구성
     */
    public function saveDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId, ?int $baseRevision = null): void
    {
        $this->drafts()->write($pageKey, $this->encode($config), $schemaVersion, $userId, false, $baseRevision);
    }

    /** 0.8.0: 초안을 통째로 바꾼다(프리셋·되돌리기·가져오기 — 지금 게시 판 기준) */
    public function replaceDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId): void
    {
        $this->drafts()->write($pageKey, $this->encode($config), $schemaVersion, $userId, true);
    }

    /** 0.8.0: 게시본을 초안으로 복사(게시 판 번호, 게시본이 없으면 null) */
    public function copyToDraft(string $pageKey, ?int $userId): ?int
    {
        return $this->drafts()->copyFromPublished($pageKey, $userId);
    }

    /** 0.8.0: 초안·게시본의 판 번호와 저장된 구성 문자열(디코드 없음) */
    public function pair(string $pageKey): array
    {
        return $this->drafts()->pair($pageKey);
    }

    /**
     * 게시한다 — 그 전 게시본은 이력으로 옮기고 새 판 번호를 준다. 초안은 새 판 기준이 된다.
     *
     * @param  array<string, mixed>  $config  정제된 구성
     * @return int 새 게시 판 번호
     */
    public function publish(string $pageKey, array $config, int $schemaVersion, ?int $userId): int
    {
        return $this->publishAs($pageKey, $config, $schemaVersion, $userId, self::KIND_PUBLISH);
    }

    /** 0.8.0 바로 편집 저장 — 게시와 같고, 저장 직전 게시본은 `direct_backup` 이력, 초안은 그대로 */
    public function publishDirect(string $pageKey, array $config, int $schemaVersion, ?int $userId): int
    {
        return $this->publishAs($pageKey, $config, $schemaVersion, $userId, self::KIND_DIRECT_BACKUP);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function publishAs(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $kind): int
    {
        return DB::transaction(function () use ($pageKey, $config, $schemaVersion, $userId, $kind): int {
            $now = now();

            $current = DB::table(self::PAGES)
                ->where('page_key', $pageKey)
                ->where('status', self::STATUS_PUBLISHED)
                ->lockForUpdate()
                ->first(['id', 'revision', 'schema_version', 'config', 'updated_by', 'updated_at']);

            $next = (new PageRevisions)->next($pageKey);

            if ($current !== null) {
                $this->history()->insert($pageKey, $current, (int) $current->revision, $now, $kind, null);

                DB::table(self::PAGES)
                    ->where('id', $current->id)
                    ->where('status', self::STATUS_PUBLISHED)
                    ->update([
                        'schema_version' => $schemaVersion,
                        'revision' => $next,
                        'config' => $this->encode($config),
                        'updated_by' => $userId,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table(self::PAGES)->insert([
                    'page_key' => $pageKey,
                    'status' => self::STATUS_PUBLISHED,
                    'schema_version' => $schemaVersion,
                    'revision' => $next,
                    'config' => $this->encode($config),
                    'updated_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($kind === self::KIND_PUBLISH) {
                $this->drafts()->syncAfterPublish($pageKey, $next);
            }

            $this->history()->prune($pageKey);

            return $next;
        });
    }

    /**
     * 그 상태의 한 줄만 지운다. 이력은 남긴다. 게시본을 지울 때는 그 판 번호를 먼저 남긴다({@see PageRevisions}).
     *
     * @return int 지운 줄 수(0 또는 1)
     */
    public function clear(string $pageKey, string $status): int
    {
        $this->assertStatus($status);

        return DB::transaction(function () use ($pageKey, $status): int {
            $query = static fn () => DB::table(self::PAGES)->where('page_key', $pageKey)->where('status', $status);

            if ($status === self::STATUS_PUBLISHED) {
                $row = $query()->lockForUpdate()->first(['revision']);
                (new PageRevisions)->remember($pageKey, $row === null ? 0 : (int) $row->revision);
            }

            return $query()->delete();
        });
    }

    /**
     * 이력 줄 수(보고용).
     */
    public function historyCount(string $pageKey): int
    {
        return $this->history()->count($pageKey);
    }

    /** 저장된 종류 값 → 아는 종류(모르는 값·옛 줄은 게시 이력) */
    public static function kindOf(mixed $kind): string
    {
        return PageHistory::kindOf($kind);
    }

    private function history(): PageHistory
    {
        return $this->history ??= new PageHistory;
    }

    private function drafts(): PageDrafts
    {
        return $this->drafts ??= new PageDrafts;
    }

    private function assertStatus(string $status): void
    {
        if ($status !== self::STATUS_DRAFT && $status !== self::STATUS_PUBLISHED) {
            throw new RuntimeException('상태는 draft 또는 published 입니다.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $raw): array
    {
        $config = json_decode((string) $raw, true);

        return is_array($config) ? $config : [];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function encode(array $config): string
    {
        return json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
