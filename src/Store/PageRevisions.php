<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;

/**
 * Published revisions — they only grow within a page (key), so one (page key, revision) never names two layouts. The
 * revision is part of the block data cache's scope and of the screen data key.
 *
 * - Next revision = the highest of the published row, the history and the mark row, plus 1.
 * - When a published layout is deleted its revision is remembered in one row of the same table (`status = revmark`): a
 *   layout that never went into the history (the first one, say) does not give its number to the next one. A lower
 *   number than the one remembered is not written.
 * - The mark row holds the revision only (config `{}`). Every other query filters by `draft`, `published` or `meta`, so
 *   it never reads this row.
 * - Deleting a template takes its mark row along. Made again under the same name it counts from 1 again: the block data
 *   generation and the page cache epoch, both moved on by the delete, keep the old data out.
 * - Query builder only (no raw SQL, no table aliases).
 */
final class PageRevisions
{
    public const STATUS_MARK = 'revmark';

    private const PAGES = 'builder_pages';

    public function next(string $pageKey): int
    {
        $published = (int) DB::table(self::PAGES)->where('page_key', $pageKey)->where('status', PageStore::STATUS_PUBLISHED)->max('revision');
        $mark = (int) DB::table(self::PAGES)->where('page_key', $pageKey)->where('status', self::STATUS_MARK)->max('revision');
        $history = (int) DB::table(PageHistory::TABLE)->where('page_key', $pageKey)->max('revision');

        return max($published, $mark, $history) + 1;
    }

    /**
     * Remembers the revision of a published layout about to be deleted — inside the caller's transaction, before the delete.
     */
    public function remember(string $pageKey, int $revision): void
    {
        if ($revision <= 0) {
            return;
        }

        $row = DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', self::STATUS_MARK)
            ->lockForUpdate()
            ->first(['id', 'revision']);
        $now = now();

        if ($row === null) {
            DB::table(self::PAGES)->insert([
                'page_key' => $pageKey,
                'status' => self::STATUS_MARK,
                'schema_version' => 1,
                'revision' => $revision,
                'config' => '{}',
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return;
        }

        if ((int) $row->revision < $revision) {
            DB::table(self::PAGES)
                ->where('id', $row->id)
                ->where('status', self::STATUS_MARK)
                ->update(['revision' => $revision, 'updated_at' => $now]);
        }
    }
}
