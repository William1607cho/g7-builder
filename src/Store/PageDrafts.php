<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;

/**
 * Draft rows of `builder_pages` and the published revision they are based on (split from {@see PageStore}).
 *
 * The draft row's `revision` column records the published revision the draft was based on (0 in rows saved before
 * 0.8.0: unknown). Values per path:
 *   edit save, no draft yet      → the published revision the editor showed (sent by the editor, capped at the current
 *                                  one); without that value the current published revision, 0 when none
 *   edit save, draft exists      → kept, or lowered to the base the editor sent (never raised)
 *   replace (preset · restore · import) → current published revision, 0 when none
 *   copy published → draft       → published revision (same stored config)
 *   publish the draft            → the new revision ({@see syncAfterPublish()})
 *   direct save                  → untouched
 * Query builder only (no raw SQL, no table aliases). The caller opens transactions where it needs one.
 */
final class PageDrafts
{
    private const PAGES = 'builder_pages';

    /**
     * Writes the draft row. `$rebase` true = the draft is replaced (preset, restore, import): base = published now.
     * `$shown` (edit save): the revision the editor's layout was based on (the draft's base when it showed a draft,
     * else the published revision). The recorded base only goes down — an older base means direct edits in between
     * would be lost — never above the current published revision.
     *
     * @param  string  $config  encoded, sanitized layout
     */
    public function write(string $pageKey, string $config, int $schemaVersion, ?int $userId, bool $rebase, ?int $shown = null): void
    {
        $draft = $this->row($pageKey, PageStore::STATUS_DRAFT, ['revision']);

        if ($draft !== null && ! $rebase) {
            $base = $shown === null ? (int) $draft->revision : max(0, min((int) $draft->revision, $shown));
        } else {
            $published = $this->publishedRevision($pageKey);
            $base = ($rebase || $shown === null) ? $published : max(0, min($shown, $published));
        }

        $this->put($pageKey, $base, $config, $schemaVersion, $userId);
    }

    /**
     * The draft row itself: base revision, stored (encoded) layout and its schema version, editor, times.
     */
    private function put(string $pageKey, int $revision, string $config, int $schemaVersion, ?int $userId): void
    {
        $now = now();
        DB::table(self::PAGES)->updateOrInsert(
            ['page_key' => $pageKey, 'status' => PageStore::STATUS_DRAFT],
            [
                'schema_version' => $schemaVersion,
                'revision' => $revision,
                'config' => $config,
                'updated_by' => $userId,
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );
    }

    /**
     * Preset apply (one transaction): back up the current layout (draft, else published, else nothing; a draft backup
     * keeps revision 0 in the history) → replace the draft → prune.
     *
     * @param  string  $config  encoded, sanitized layout
     * @return int|null the backup's history id (null when there was nothing to back up)
     */
    public function backupThenReplace(PageHistory $history, string $pageKey, string $config, int $schemaVersion, ?int $userId, string $kind, string $marker): ?int
    {
        return DB::transaction(function () use ($history, $pageKey, $config, $schemaVersion, $userId, $kind, $marker): ?int {
            $source = null;

            foreach ([PageStore::STATUS_DRAFT, PageStore::STATUS_PUBLISHED] as $status) {
                $source = DB::table(self::PAGES)
                    ->where('page_key', $pageKey)
                    ->where('status', $status)
                    ->lockForUpdate()
                    ->first(['status', 'revision', 'schema_version', 'config', 'updated_by', 'updated_at']);

                if ($source !== null) {
                    break;
                }
            }

            $backupId = null;

            if ($source !== null) {
                $revision = $source->status === PageStore::STATUS_PUBLISHED ? (int) $source->revision : 0;
                $backupId = $history->insert($pageKey, $source, $revision, now(), $kind, $marker);
            }

            $this->write($pageKey, $config, $schemaVersion, $userId, true);
            $history->prune($pageKey);

            return $backupId;
        });
    }

    /**
     * Copies the published layout into the draft (replacing it). Returns the published revision, null when none.
     */
    public function copyFromPublished(string $pageKey, ?int $userId): ?int
    {
        return DB::transaction(function () use ($pageKey, $userId): ?int {
            $published = DB::table(self::PAGES)
                ->where('page_key', $pageKey)
                ->where('status', PageStore::STATUS_PUBLISHED)
                ->lockForUpdate()
                ->first(['revision', 'schema_version', 'config']);

            if ($published === null) {
                return null;
            }

            $this->put($pageKey, (int) $published->revision, (string) $published->config, (int) $published->schema_version, $userId);

            return (int) $published->revision;
        });
    }

    /** After publishing the draft: the draft is now based on the new revision (no other column changes) */
    public function syncAfterPublish(string $pageKey, int $revision): void
    {
        DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', PageStore::STATUS_DRAFT)
            ->update(['revision' => $revision]);
    }

    /**
     * Draft and published rows without decoding: revision and the stored (encoded) config, null when missing.
     *
     * @return array{draft: array{revision: int, config: string}|null, published: array{revision: int, config: string}|null}
     */
    public function pair(string $pageKey): array
    {
        $out = ['draft' => null, 'published' => null];
        $rows = DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->whereIn('status', [PageStore::STATUS_DRAFT, PageStore::STATUS_PUBLISHED])
            ->get(['status', 'revision', 'config']);

        foreach ($rows as $row) {
            $out[(string) $row->status] = ['revision' => (int) $row->revision, 'config' => (string) $row->config];
        }

        return $out;
    }

    private function publishedRevision(string $pageKey): int
    {
        $row = $this->row($pageKey, PageStore::STATUS_PUBLISHED, ['revision']);

        return $row === null ? 0 : (int) $row->revision;
    }

    /**
     * @param  list<string>  $cols
     */
    private function row(string $pageKey, string $status, array $cols): ?object
    {
        return DB::table(self::PAGES)->where('page_key', $pageKey)->where('status', $status)->first($cols);
    }
}
