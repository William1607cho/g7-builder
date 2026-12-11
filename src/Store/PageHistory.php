<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;

/**
 * Page history table (`builder_page_history`) — list, one row, latest backup id, count, inserting a row and cutting
 * to the limit. No raw SQL, no table alias; the caller ({@see PageStore}) opens the transaction.
 * Kinds: publish history `publish`, "before a preset" `preset_backup`, "before an import" `import_backup`, "before a
 * direct-edit save" `direct_backup`. The limit is a total per page whatever the kind, {@see PageStore::HISTORY_TOTAL}.
 * Unknown values and old rows count as publish history.
 */
final class PageHistory
{
    public const TABLE = 'builder_page_history';

    /**
     * Rows read for the list. Writes keep 5 per page ({@see PageStore::HISTORY_TOTAL}); a page not written since before
     * 0.8.0 may still hold the old maximum (10 + 5 + 5 + 1), so the list reads that many.
     */
    public const LIST_LIMIT = 21;

    /** Backup kinds (the cap is one total for all kinds — {@see PageStore::HISTORY_TOTAL}) */
    public const BACKUP_KINDS = [PageStore::KIND_PRESET_BACKUP, PageStore::KIND_IMPORT_BACKUP, PageStore::KIND_DIRECT_BACKUP];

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
     * Inserts one history row — the page row read from the page table (`$from`) is copied as it is.
     *
     * @param  object  $from  page row with `revision`, `schema_version`, `config`, `updated_by`, `updated_at`
     * @param  string|null  $marker  backup marker (`preset` column) — null for publish history (the column is not set)
     * @return int the new history id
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
     * Keeps the newest {@see PageStore::HISTORY_TOTAL} rows of this page, whatever the kind. Called only by writes that add
     * a history row of this page (publish, direct save, preset) — never on read, never for another page.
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

    /** Stored kind value → a known kind (unknown values and old rows are publish history) */
    public static function kindOf(mixed $kind): string
    {
        return is_string($kind) && in_array($kind, self::BACKUP_KINDS, true) ? $kind : PageStore::KIND_PUBLISH;
    }
}
