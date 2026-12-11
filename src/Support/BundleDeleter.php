<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\View\PageCache;
use Throwable;

/**
 * Deletes a template — used by the admin API and by artisan.
 *
 * Its record, draft, published layout and history go in one transaction ({@see BundleStore::delete()}); then the caches:
 * the screen data pointer is forgotten and the block data generation moves on (a template made again under the same name
 * counts its revisions from 1 again, and must not find the old data), and the bot pages of general pages are cleared
 * ({@see PageShowCache}). Home, a malformed key and an unknown template are not deleted.
 */
final class BundleDeleter
{
    public function __construct(
        private readonly BundleStore $bundles,
        private readonly PageCache $pages,
        private readonly BlockDataCache $data,
    ) {}

    /**
     * @return array{pages: int, history: int}|null rows deleted (null: nothing was deleted)
     */
    public function delete(string $pageKey): ?array
    {
        $deleted = $this->bundles->delete($pageKey);

        if ($deleted !== null) {
            // each on its own: one that fails takes neither the other nor the delete back (the old data then stays
            // readable under a template made again with the same name until it expires, a day at most)
            $this->clean(fn () => $this->pages->forget($pageKey));
            $this->clean(fn () => $this->data->bump());
            // the bot pages that showed this template (after the commit; a failure only warns)
            PageShowCache::invalidate();
        }

        return $deleted;
    }

    /**
     * @param  callable(): mixed  $step
     */
    private function clean(callable $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            SafeLog::warning('bundle cache cleanup failed', $e);
        }
    }
}
