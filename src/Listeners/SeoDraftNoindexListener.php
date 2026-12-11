<?php

namespace Plugins\G7\Builder\Listeners;

use App\Contracts\Extension\HookListenerInterface;

/**
 * Adds noindex to a bot home request with a `draft` query — the `core.seo.filter_view_data` filter.
 *
 * Bots are guests and always get the published layout. Still, an indexed `/?draft=…` address would be a duplicate of
 * the same content, so only that address is marked `robots: noindex, nofollow`. The bot cache key includes the query,
 * so nothing mixes into the cache of `/`.
 *
 * A `preset` query gets the same mark (even with a value outside the allow list — again a duplicate of the published
 * content). The visitor screen (SPA shell) cannot get it: this filter fires only in the core bot render
 * (`SeoRenderer`).
 */
class SeoDraftNoindexListener implements HookListenerInterface
{
    public const TAG = '<meta name="robots" content="noindex, nofollow">';

    public static function getSubscribedHooks(): array
    {
        return [
            'core.seo.filter_view_data' => [
                'method' => 'noindex',
                'type' => 'filter',
                'priority' => 30,
            ],
        ];
    }

    public function handle(...$args): void {}

    /**
     * @param  array<string, mixed>  $viewData  bot HTML blade variables
     * @param  array<string, mixed>  $meta  layoutName and others
     * @return array<string, mixed>
     */
    public function noindex(array $viewData, array $meta = []): array
    {
        return self::apply($viewData, $meta, request()->query->has('draft') || request()->query->has('preset'));
    }

    /**
     * Pure decision (for unit tests).
     *
     * @param  array<string, mixed>  $viewData
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function apply(array $viewData, array $meta, bool $hasDraftQuery): array
    {
        if (! $hasDraftQuery || ($meta['layoutName'] ?? null) !== 'home') {
            return $viewData;
        }

        $extra = is_string($viewData['extraHeadTags'] ?? null) ? $viewData['extraHeadTags'] : '';

        if (! str_contains($extra, self::TAG)) {
            $viewData['extraHeadTags'] = $extra.self::TAG."\n";
        }

        return $viewData;
    }
}
