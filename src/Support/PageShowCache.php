<?php

namespace Plugins\G7\Builder\Support;

use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Support\Facades\DB;

/**
 * Clears the bot cache of general pages (`page/show`) — in this one place.
 *
 * The bot page of a general page that holds a template goes stale when the template's published layout or its block data
 * changes. There is no index of which page holds which template, so the whole layout is cleared
 * (`invalidateByLayout('page/show')`, the same public means the page module's own SEO cache listener uses).
 *
 * - Always **after the commit** (`DB::afterCommit` — at once outside a transaction). Cleared before it, a bot request in
 *   between would fill the cache with the old data again.
 * - A failure leaves a warning in the log (reason key and exception class) and is swallowed: the save stands and the
 *   caller's answer stays a success.
 */
final class PageShowCache
{
    public const LAYOUT = 'page/show';

    public static function invalidate(): void
    {
        try {
            DB::afterCommit(static function (): void {
                try {
                    app(SeoCacheManagerInterface::class)->invalidateByLayout(self::LAYOUT);
                } catch (\Throwable $e) {
                    SafeLog::warning('page show cache invalidation failed', $e);
                }
            });
        } catch (\Throwable $e) {
            SafeLog::warning('page show cache invalidation failed', $e);
        }
    }
}
