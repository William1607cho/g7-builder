<?php

namespace Plugins\G7\Builder\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Plugins\G7\Builder\Embed\CodeGuard;
use Plugins\G7\Builder\Support\PageShowCache;

/**
 * A general page changed → clear the bot cache of general pages.
 *
 * On create, update, delete, publish (one or many) and **version restore** (`after_restore`, a hook of its own) the
 * `page/show` bot cache is cleared ({@see PageShowCache} — after the commit, a failure only warns). The page module
 * already clears the cache of that page; it is cleared here once more so that putting a template code into a body, or
 * taking it out, surely shows. Only when the body held a template code before the change or holds one after it (a
 * restore: always). Runs in the same request (`sync`), like the page module's own listener.
 */
class PageShowCacheListener implements HookListenerInterface
{
    public const PAGE_HOOKS = [
        'sirsoft-page.page.after_create',
        'sirsoft-page.page.after_update',
        'sirsoft-page.page.after_delete',
        'sirsoft-page.page.after_publish',
        'sirsoft-page.page.after_restore',
    ];

    public static function getSubscribedHooks(): array
    {
        $hooks = [];
        foreach (self::PAGE_HOOKS as $hook) {
            // a restore does not pass the body from before the restore: always clear there
            $method = $hook === 'sirsoft-page.page.after_restore' ? 'onPageRestored' : 'onPageChanged';
            $hooks[$hook] = ['method' => $method, 'priority' => 30, 'sync' => true];
        }

        return $hooks;
    }

    public function handle(...$args): void {}

    /**
     * Create (page, data), update (page, data, snapshot before), delete (page), publish (page, bool): clear only when the
     * body held a template code before or holds one now. When no body can be read from the arguments, clear.
     */
    public function onPageChanged(mixed ...$args): void
    {
        $read = false;
        foreach ($args as $arg) {
            $content = null;
            try {
                $content = is_object($arg) ? ($arg->content ?? null) : (is_array($arg) ? ($arg['content'] ?? null) : null);
            } catch (\Throwable) {
                $content = null;
            }
            if ($content === null) {
                continue;
            }
            $read = true;
            if (CodeGuard::names($content) !== []) {
                PageShowCache::invalidate();

                return;
            }
        }

        if (! $read) {
            PageShowCache::invalidate();
        }
    }

    public function onPageRestored(mixed ...$args): void
    {
        PageShowCache::invalidate();
    }
}
