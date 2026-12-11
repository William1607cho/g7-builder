<?php

namespace Plugins\G7\Builder\Support;

use App\Seo\Contracts\SeoCacheManagerInterface;
use Plugins\G7\Builder\View\PageCache;

/**
 * Clears the caches after a change: the screen data pointer, and the bot pages that show the layout — the cached bot home
 * page (`invalidateByLayout('home')`) for home, the cached bot pages of general pages for a template
 * ({@see PageShowCache}, after the commit). A step that fails only warns.
 */
final class PageInvalidator implements Invalidator
{
    public function __construct(private readonly PageCache $cache) {}

    public function published(string $pageKey): void
    {
        try {
            $this->cache->forget($pageKey);
        } catch (\Throwable $e) {
            // the layout is already stored: the save did not fail, and the bot pages are still cleared
            SafeLog::warning('page cache cleanup failed', $e);
        }

        if (PageKeys::isEmbed($pageKey)) {
            PageShowCache::invalidate();

            return;
        }

        if (! PageKeys::isHome($pageKey)) {
            return;
        }

        try {
            app(SeoCacheManagerInterface::class)->invalidateByLayout('home');
        } catch (\Throwable $e) {
            SafeLog::warning('bot home cache invalidation failed', $e);
        }
    }

    public function draftChanged(string $pageKey): void
    {
        // nothing to clear: a draft is never cached (the public paths cache the published layout only)
    }
}
