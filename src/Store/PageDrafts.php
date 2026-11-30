<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;

/**
 * 0.8.0 step 3: draft rows of `builder_pages` and the published revision they are based on (split from {@see PageStore}).
 *
 * The draft row's `revision` column (always 0 before) now records the published revision the draft was based on —
 * no migration. Old draft rows keep 0 ("unknown"). Values per path:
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
        $now = now();
        $draft = $this->row($pageKey, PageStore::STATUS_DRAFT, ['revision']);

        if ($draft !== null && ! $rebase) {
            $base = $shown === null ? (int) $draft->revision : max(0, min((int) $draft->revision, $shown));
        } else {
            $published = $this->publishedRevision($pageKey);
            $base = ($rebase || $shown === null) ? $published : max(0, min($shown, $published));
        }

        DB::table(self::PAGES)->updateOrInsert(
            ['page_key' => $pageKey, 'status' => PageStore::STATUS_DRAFT],
            [
                'schema_version' => $schemaVersion,
                'revision' => $base,
                'config' => $config,
                'updated_by' => $userId,
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );
    }

    /**
     * Preset apply · import (one transaction, moved from {@see PageStore} — same queries): back up the current layout
     * (draft, else published, else nothing; a draft backup keeps revision 0 in the history) → replace the draft → prune.
     * `$unchanged` (import): asked with the locked draft's decoded config; true → nothing is written, false returned.
     *
     * @param  string  $config  encoded, sanitized layout
     */
    public function backupThenReplace(PageHistory $history, string $pageKey, string $config, int $schemaVersion, ?int $userId, string $kind, string $marker, ?callable $unchanged): int|false|null
    {
        return DB::transaction(function () use ($history, $pageKey, $config, $schemaVersion, $userId, $kind, $marker, $unchanged): int|false|null {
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

            if ($unchanged !== null && $source !== null && $source->status === PageStore::STATUS_DRAFT) {
                $decoded = json_decode((string) $source->config, true);

                if ($unchanged(is_array($decoded) ? $decoded : [], $source->schema_version ?? null)) {
                    return false;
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

            $now = now();
            DB::table(self::PAGES)->updateOrInsert(
                ['page_key' => $pageKey, 'status' => PageStore::STATUS_DRAFT],
                [
                    'schema_version' => (int) $published->schema_version,
                    'revision' => (int) $published->revision,
                    'config' => (string) $published->config,
                    'updated_by' => $userId,
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );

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
