<?php

namespace Plugins\G7\Builder\Data;

/**
 * Swaps gallery and webzine block thumbnails for image-delivery copies — pure functions.
 * Taken from the g7-home-widgets v0.5.0 thumbnail variant helpers (the 0.4.2 way). The rule (`applyItem`) is copied
 * as it is; collecting and applying walk the builder's block data list (`[{type, items}]`) instead of sections and
 * slots.
 *
 * One lookup per answer — {@see self::urls()} collects every block's thumbnail address, the contract is called once,
 * and {@see self::apply()} puts the result in. It runs per request after the cache, so a new copy is used from the
 * next request on.
 *
 * Rules
 * - Base `thumbnail` = the 240 copy (else the smallest there is). `thumbnail_srcset` = whichever of 240 and 960 exist.
 *   With no 960 (an original of 960 or less) and a JPEG or WebP original wider than 240, the original is added as a
 *   candidate at its own width.
 * - No copies: the values stay — the original address, no `thumbnail_srcset`.
 * - Secret posts, posts without a thumbnail (`thumbnail` null) and the webzine stand-in image (`fallback_image`) are
 *   not touched.
 */
final class ThumbnailVariants
{
    /** Block types that get the copies */
    public const TYPES = ['gallery', 'webzine'];

    public const BASE_WIDTH = 240;

    public const SRCSET_WIDTHS = [240, 960];

    public const ORIGINAL_MIMES = ['image/jpeg', 'image/webp'];

    /**
     * @param  array<array-key, array<string, mixed>>  $blocks  block data (`type`, `items`)
     * @return array<int, string>
     */
    public static function urls(array $blocks): array
    {
        $urls = [];
        foreach ($blocks as $block) {
            if (! self::applies($block)) {
                continue;
            }
            foreach ($block['items'] as $item) {
                $url = self::target($item);
                if ($url !== null) {
                    $urls[$url] = true;
                }
            }
        }

        return array_keys($urls);
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $found  address => contract result
     * @return array<array-key, array<string, mixed>>
     */
    public static function apply(array $blocks, array $found): array
    {
        foreach ($blocks as $k => $block) {
            if (! self::applies($block)) {
                continue;
            }
            foreach ($block['items'] as $i => $item) {
                $blocks[$k]['items'][$i] = self::applyItem($item, $found);
            }
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $found
     * @return array<string, mixed>
     */
    public static function applyItem(array $item, array $found): array
    {
        $item['thumbnail_srcset'] = null;
        $url = self::target($item);
        $hit = $url !== null && is_array($found[$url] ?? null) ? $found[$url] : null;
        $variants = is_array($hit['variants'] ?? null) && ! empty($hit['available']) ? $hit['variants'] : [];
        $variants = array_filter($variants, static fn ($v): bool => is_array($v) && is_string($v['url'] ?? null) && $v['url'] !== '');
        if ($variants === []) {
            return $item;
        }
        ksort($variants);

        $base = $variants[self::BASE_WIDTH] ?? reset($variants);
        $candidates = [];
        foreach (self::SRCSET_WIDTHS as $w) {
            if (isset($variants[$w])) {
                $candidates[] = $variants[$w]['url'].' '.((int) $variants[$w]['width'] ?: $w).'w';
            }
        }
        $source = is_array($hit['source'] ?? null) ? $hit['source'] : [];
        $srcWidth = (int) ($source['width'] ?? 0);
        if (! isset($variants[960]) && $srcWidth > self::BASE_WIDTH
            && in_array(strtolower((string) ($source['mime'] ?? '')), self::ORIGINAL_MIMES, true)) {
            $candidates[] = $url.' '.$srcWidth.'w';
        }

        $item['thumbnail'] = $base['url'];
        $item['thumbnail_srcset'] = count($candidates) > 1 ? implode(', ', $candidates) : null;

        return $item;
    }

    /**
     * @param  mixed  $block
     */
    private static function applies(mixed $block): bool
    {
        return is_array($block) && in_array($block['type'] ?? null, self::TYPES, true) && is_array($block['items'] ?? null);
    }

    private static function target(mixed $item): ?string
    {
        if (! is_array($item) || ! empty($item['is_secret'])) {
            return null;
        }
        $url = $item['thumbnail'] ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }
}
