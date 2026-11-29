<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 페이지 구성 저장소 — `builder_pages`(페이지 키·상태별 한 줄)와 `builder_page_history`.
 *
 * - 조회는 늘 `status` 조건을 건다.
 * - 날것 SQL 을 쓰지 않는다(쿼리 빌더만. 표 별칭 없음 — 정본 3장 U).
 * - 게시할 때 그 전 게시본을 이력에 남기고, 페이지마다 최근 {@see HISTORY_KEEP}개만 둔다.
 * - 게시 판 번호는 페이지 안에서 늘 커진다(게시본을 지운 뒤 다시 게시해도 옛 번호를 다시 쓰지 않는다 — 캐시 키 충돌 방지, {@see PageRevisions}).
 * - 1d-2(명령서 4-6): 프리셋 적용 전 자동 백업도 같은 이력 표에 `kind = preset_backup` 으로 넣는다. 상한은 종류별로 센다
 *   (게시 이력 {@see HISTORY_KEEP}개, 백업 {@see BACKUP_KEEP}개) — 백업 때문에 게시 이력이 밀려나지 않는다.
 * - 1e(명령서 4-2): home-widgets 구성 가져오기 전 백업은 같은 구조로 `kind = import_backup`, `preset = home-widgets`(원천 표식).
 *   상한은 따로 {@see IMPORT_KEEP}개(표 구조 변경 없음 — `kind` 는 문자열 칸).
 * - 1e-2(명령서 4-5): 이력 표 읽기·넣기·자르기는 {@see PageHistory} 가 한다(이 클래스의 공개 메서드는 그대로 넘긴다 — 쿼리·값 같음).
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

    private const PAGES = 'builder_pages';

    private ?PageHistory $history = null;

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
     * 이력 목록 — 시각·수정자 id·판 번호·종류·프리셋 id 만(구성 본문은 싣지 않는다). 최근 것부터. 종류별 상한(게시 10 + 백업 5)만큼 읽는다.
     *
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
        return DB::transaction(function () use ($pageKey, $config, $schemaVersion, $userId, $kind, $marker, $unchanged): int|false|null {
            $source = null;

            foreach ([self::STATUS_DRAFT, self::STATUS_PUBLISHED] as $status) {
                $source = DB::table(self::PAGES)
                    ->where('page_key', $pageKey)
                    ->where('status', $status)
                    ->lockForUpdate()
                    ->first(['status', 'revision', 'schema_version', 'config', 'updated_by', 'updated_at']);

                if ($source !== null) {
                    break;
                }
            }

            if ($unchanged !== null && $source !== null && $source->status === self::STATUS_DRAFT && $unchanged($this->decode($source->config), $source->schema_version ?? null)) {
                return false;
            }

            $backupId = null;

            if ($source !== null) {
                $revision = $source->status === self::STATUS_PUBLISHED ? (int) $source->revision : 0;
                $backupId = $this->history()->insert($pageKey, $source, $revision, now(), $kind, $marker);
            }

            $this->saveDraft($pageKey, $config, $schemaVersion, $userId);
            $this->history()->prune($pageKey);

            return $backupId;
        });
    }

    /**
     * @return array{config: array<string, mixed>, revision: int, schema_version: int}|null
     */
    public function historyFind(string $pageKey, int $historyId): ?array
    {
        return $this->history()->find($pageKey, $historyId);
    }

    /**
     * 초안 한 줄을 넣거나 바꾼다.
     *
     * @param  array<string, mixed>  $config  정제된 구성
     */
    public function saveDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId): void
    {
        $now = now();

        DB::table(self::PAGES)->updateOrInsert(
            ['page_key' => $pageKey, 'status' => self::STATUS_DRAFT],
            [
                'schema_version' => $schemaVersion,
                'revision' => 0,
                'config' => $this->encode($config),
                'updated_by' => $userId,
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );
    }

    /**
     * 게시한다 — 그 전 게시본은 이력으로 옮기고 새 판 번호를 준다.
     *
     * @param  array<string, mixed>  $config  정제된 구성
     * @return int 새 게시 판 번호
     */
    public function publish(string $pageKey, array $config, int $schemaVersion, ?int $userId): int
    {
        return DB::transaction(function () use ($pageKey, $config, $schemaVersion, $userId): int {
            $now = now();

            $current = DB::table(self::PAGES)
                ->where('page_key', $pageKey)
                ->where('status', self::STATUS_PUBLISHED)
                ->lockForUpdate()
                ->first(['id', 'revision', 'schema_version', 'config', 'updated_by', 'updated_at']);

            $next = (new PageRevisions)->next($pageKey);

            if ($current !== null) {
                $this->history()->insert($pageKey, $current, (int) $current->revision, $now, self::KIND_PUBLISH, null);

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
