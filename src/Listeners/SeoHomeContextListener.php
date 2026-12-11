<?php

namespace Plugins\G7\Builder\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Support\PreviewGate;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\FaqState;
use Plugins\G7\Builder\View\PresetPageService;
use Plugins\G7\Builder\View\PublishedPageService;

/**
 * Bot screen home builder data — the `core.seo.filter_context` filter (the home-widgets `SeoHomeContextListener` way).
 *
 * The bot render calls only the layout's `meta.seo.data_sources` (owned by the theme), so the overlay data source
 * (`gbuilder_page`) is not called. This filter puts the same service result as the public API under the same key and in
 * the same shape (`{success, data}`) instead. No HTTP request to the site itself.
 *
 * Always filled on the guest basis ({@see Audience::guest()}). The core SEO middleware also runs for a bot user agent on a
 * request that carries a login session (web guard = session) and keeps the result in a shared cache under a
 * user-independent key (site address | URL | locale) — filling by the request's authentication would let member-only
 * board posts reach guest bots through that cache. The request's authentication is not changed.
 *
 * `?preset=<id>` on the allow list: that preset instead of the published layout, under the same key and in the same shape
 * (guest basis as well, no DB write). Any other value is as if there were none. noindex is added by
 * {@see SeoDraftNoindexListener}. `draft` is always ignored for bots.
 */
class SeoHomeContextListener implements HookListenerInterface
{
    /** Must equal the overlay data source id */
    public const CONTEXT_KEY = 'gbuilder_page';

    public static function getSubscribedHooks(): array
    {
        return [
            'core.seo.filter_context' => [
                'method' => 'fill',
                'type' => 'filter',
                'priority' => 25,
            ],
        ];
    }

    public function handle(...$args): void {}

    /**
     * @param  array<string, mixed>  $context  bot render context
     * @param  array<string, mixed>  $meta  layoutName etc.
     * @return array<string, mixed>
     */
    public function fill(array $context, array $meta = []): array
    {
        if (($meta['layoutName'] ?? null) !== 'home') {
            return $context;
        }

        try {
            // decided on the raw query before trimming (TrimStrings) — the same rule as the public API
            // bundled ids and slot numbers 1–4; a bot is never privileged, so a slot is always its bundled default
            $preset = PreviewGate::decide(PreviewGate::rawQuery(request()->server('QUERY_STRING'), 'preset'), null, null, static fn (object $u): bool => false)['preset'];
            // one resolve() gives both the screen data and the block data cache tag
            $resolved = $preset === null ? null : app(PresetPageService::class)->resolve((string) $preset);
            $view = $resolved['view'] ?? null;
            $tag = $resolved['tag'] ?? null;

            if ($view === null || $tag === null) {
                $view = app(PublishedPageService::class)->view('home');
                $tag = BlockDataCache::NO_PRESET;
            }
            // board block data through the same service (bot = guest basis, stated; sorting and cutting end on the server)
            $service = app(BlockDataService::class);
            // the bot page shows every FAQ answer open
            $view = FaqState::openAll($service->fill($view, 'home', (int) ($view['revision'] ?? 0), false, Audience::guest(), $tag));
            $context[self::CONTEXT_KEY] = ['success' => true, 'data' => $view];

            // a signed-in bot drew an empty part without `g` / a block fill ended in an exception and drew an empty part
            if (app(BlockDataCache::class)->guestMissed() || $service->blocksFailed()) {
                self::markDegraded(request());
            }
        } catch (\Throwable $e) {
            // the whole bot render is not broken — drawn without builder nodes (the overlay root condition is false)
            SafeLog::warning('bot home context failed', $e);
            // a render drawn without the builder part after a failed fill is also marked to stay out of the shared SEO
            // cache (that answer only). This catch also takes exceptions of reading the published layout and of the
            // preset decision — on purpose: either way the result is "a render without the builder part", and keeping it
            // out of the shared cache is the safe side (the cache is used less). Only that one answer is not cached;
            // the next miss draws it again.
            self::markDegradedSafely();
        }

        return $context;
    }

    /** The mark used on the exception path — a failing mark does not break the bot render either */
    private static function markDegradedSafely(): void
    {
        try {
            self::markDegraded(request());
        } catch (\Throwable) {
            // without the request object there is nowhere to mark
        }
    }

    /**
     * When a bot request carrying a login session drew empty blocks because the builder guest part (`g`) was missing, this
     * render is added to the core request attribute `seo_render_degraded` — the core SEO middleware and regenerator keep a
     * render with a non-empty value out of the shared SEO cache (sent to this bot only; the next miss draws it again; the
     * core `SeoMiddleware::handle()` and `SeoRenderer` empty the attribute before the filters). It applies to that one answer
     * only. The core's values (other data source ids) are kept; this one is added after them.
     */
    public static function markDegraded(object $request): void
    {
        $attributes = $request->attributes ?? null;
        if (! is_object($attributes) || ! method_exists($attributes, 'get') || ! method_exists($attributes, 'set')) {
            return;
        }

        $current = $attributes->get('seo_render_degraded', []);
        $current = is_array($current) ? $current : [];
        if (! in_array(self::CONTEXT_KEY, $current, true)) {
            $current[] = self::CONTEXT_KEY;
        }
        $attributes->set('seo_render_degraded', $current);
    }
}
