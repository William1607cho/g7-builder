<?php

namespace Plugins\G7\Builder\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Support\Facades\DB;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Support\PageShowCache;
use Plugins\G7\Builder\Support\SafeLog;

/**
 * Moves the block data cache's generation on when the board lists may have changed.
 *
 * - A post written, changed, deleted, hidden or restored, a board changed: the generation moves on, and, when there is
 *   any template, the bot pages of general pages are cleared. (The board module clears the bot home page on the same
 *   events; the generation has to move with it, or the bot page drawn next would read the old lists —
 *   {@see BlockDataCache}.)
 * - The webzine add-on switched on or off: webzine blocks change between webzine and recent posts, so the bot home page
 *   is cleared too (the core does not clear the bot cache when a plugin is switched off).
 *
 * Runs in the same request (`sync`): a queued listener runs when the queue gets to it — never, on a site without a queue
 * worker — and the lists would stay old until they expire. After the commit, so nobody puts the old lists back between
 * the two.
 */
class BlockDataGenerationListener implements HookListenerInterface
{
    public const BOARD_HOOKS = [
        'sirsoft-board.post.after_create',
        'sirsoft-board.post.after_update',
        'sirsoft-board.post.after_delete',
        'sirsoft-board.post.after_blind',
        'sirsoft-board.post.after_restore',
        'sirsoft-board.board.after_update',
    ];

    public const ADDON_TOGGLE_HOOKS = ['core.plugins.activated', 'core.plugins.after_deactivate'];

    public static function getSubscribedHooks(): array
    {
        return array_fill_keys(self::BOARD_HOOKS, ['method' => 'onBoardDataChanged', 'priority' => 30, 'sync' => true])
            + array_fill_keys(self::ADDON_TOGGLE_HOOKS, ['method' => 'onPluginToggled', 'priority' => 30, 'sync' => true]);
    }

    public function handle(...$args): void {}

    public function onBoardDataChanged(...$args): void
    {
        $this->bump();
        $this->pageShow();
    }

    /**
     * Clears the bot pages of general pages when there is any template (its board blocks are old now; the board module
     * clears only the home and board addresses). When the templates cannot be counted: clear, rather than leave an old
     * page.
     */
    private function pageShow(): void
    {
        try {
            $has = app(BundleStore::class)->count() > 0;
        } catch (\Throwable $e) {
            SafeLog::warning('bundle count failed', $e);
            $has = true;
        }

        if ($has) {
            PageShowCache::invalidate();
        }
    }

    /**
     * @param  mixed  $identifier  the plugin's identifier (ignored when not a string)
     */
    public function onPluginToggled(mixed $identifier = null, mixed ...$rest): void
    {
        if ($identifier !== ExtensionContract::WEBZINE) {
            return;
        }
        $this->bump();

        try {
            app(SeoCacheManagerInterface::class)->invalidateByLayout('home');
        } catch (\Throwable $e) {
            SafeLog::warning('home seo cache invalidation failed', $e);
        }
        // webzine blocks in templates change the same way
        $this->pageShow();
    }

    /** After the commit (at once outside a transaction); a failure only warns — writing a post goes on */
    private function bump(): void
    {
        try {
            DB::afterCommit(static function (): void {
                try {
                    app(BlockDataCache::class)->bump();
                } catch (\Throwable $e) {
                    SafeLog::warning('block data generation bump failed', $e);
                }
            });
        } catch (\Throwable $e) {
            SafeLog::warning('block data generation bump failed', $e);
        }
    }
}
