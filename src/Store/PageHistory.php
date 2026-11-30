<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;

/**
 * 페이지 이력 표(`builder_page_history`) — 목록·한 줄·최근 백업 id·건수·줄 넣기·종류별 상한 자르기(1e-2 4-5, {@see PageStore} 에서 나눔).
 *
 * 쿼리·칸·값은 나누기 전과 같다(날것 SQL·표 별칭 없음 — 정본 3장 U). 트랜잭션은 부르는 쪽({@see PageStore})이 연다.
 * 종류: 게시 이력 `publish`(상한 {@see PageStore::HISTORY_KEEP}), 「프리셋 적용 전 백업」 `preset_backup`(상한 {@see PageStore::BACKUP_KEEP}),
 * 「가져오기 전 백업」 `import_backup`(상한 {@see PageStore::IMPORT_KEEP}). 모르는 값·옛 줄은 게시 이력으로 본다.
 */
final class PageHistory
{
    public const TABLE = 'builder_page_history';

    /**
     * 0.8.0: rows read for the list. New writes keep 5 per page ({@see PageStore::HISTORY_TOTAL}); a page not written
     * since the upgrade may still hold the old maximum (10 + 5 + 5 + 1), so the list reads that many.
     */
    public const LIST_LIMIT = 21;

    /** 백업 종류 => 상한 */
    public const BACKUP_KINDS = [PageStore::KIND_PRESET_BACKUP => PageStore::BACKUP_KEEP, PageStore::KIND_IMPORT_BACKUP => PageStore::IMPORT_KEEP, PageStore::KIND_DIRECT_BACKUP => PageStore::BACKUP_KEEP];

    /**
     * @return list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null, kind: string, preset: string|null}>
     */
    public function list(string $pageKey): array
    {
        $rows = DB::table(self::TABLE)
            ->where('page_key', $pageKey)
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get(['id', 'revision', 'updated_by', 'published_at', 'archived_at', 'kind', 'preset']);

        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'revision' => (int) $row->revision,
                'updated_by' => $row->updated_by !== null ? (int) $row->updated_by : null,
                'published_at' => $row->published_at !== null ? (string) $row->published_at : null,
                'archived_at' => $row->archived_at !== null ? (string) $row->archived_at : null,
                'kind' => self::kindOf($row->kind ?? null),
                'preset' => is_string($row->preset ?? null) ? $row->preset : null,
            ];
        }

        return $out;
    }

    public function latestBackupId(string $pageKey, string $kind): ?int
    {
        $id = DB::table(self::TABLE)
            ->where('page_key', $pageKey)
            ->where('kind', $kind)
            ->max('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return array{config: array<string, mixed>, revision: int, schema_version: int}|null
     */
    public function find(string $pageKey, int $historyId): ?array
    {
        $row = DB::table(self::TABLE)
            ->where('page_key', $pageKey)
            ->where('id', $historyId)
            ->first(['config', 'revision', 'schema_version']);

        if ($row === null) {
            return null;
        }

        $config = json_decode((string) $row->config, true);

        return [
            'config' => is_array($config) ? $config : [],
            'revision' => (int) $row->revision,
            'schema_version' => (int) $row->schema_version,
        ];
    }

    public function count(string $pageKey): int
    {
        return DB::table(self::TABLE)->where('page_key', $pageKey)->count();
    }

    /**
     * 이력 한 줄을 넣는다 — 페이지 표에서 읽은 줄(`$from`)을 그대로 옮긴다.
     *
     * @param  object  $from  `revision`·`schema_version`·`config`·`updated_by`·`updated_at` 를 가진 페이지 줄
     * @param  string|null  $marker  백업 표식(`preset` 칸) — 게시 이력이면 null(칸을 넣지 않는다)
     * @return int 새 이력 id
     */
    public function insert(string $pageKey, object $from, int $revision, mixed $archivedAt, string $kind, ?string $marker): int
    {
        $row = [
            'page_key' => $pageKey,
            'revision' => $revision,
            'schema_version' => (int) $from->schema_version,
            'config' => (string) $from->config,
            'updated_by' => $from->updated_by,
            'published_at' => $from->updated_at,
            'archived_at' => $archivedAt,
            'kind' => $kind,
        ];
        if ($marker !== null) {
            $row['preset'] = $marker;
        }

        return (int) DB::table(self::TABLE)->insertGetId($row);
    }

    /**
     * 0.8.0: keeps the newest {@see PageStore::HISTORY_TOTAL} rows of this page, whatever the kind. Called only by writes
     * that add a history row of this page (publish, direct save, preset, import) — never on read, never for another page,
     * so rows beyond 5 from before the upgrade stay until the page's next such write.
     */
    public function prune(string $pageKey): void
    {
        $ids = [];

        // the query builder returns a collection — read it with foreach (not array_map)
        foreach (DB::table(self::TABLE)->where('page_key', $pageKey)->get(['id']) as $row) {
            $ids[] = (int) $row->id;
        }

        $stale = HistoryPolicy::stale($ids, PageStore::HISTORY_TOTAL);

        if ($stale !== []) {
            DB::table(self::TABLE)->where('page_key', $pageKey)->whereIn('id', $stale)->delete();
        }
    }

    /** 저장된 종류 값 → 아는 종류(모르는 값·옛 줄은 게시 이력) */
    public static function kindOf(mixed $kind): string
    {
        return is_string($kind) && isset(self::BACKUP_KINDS[$kind]) ? $kind : PageStore::KIND_PUBLISH;
    }
}
