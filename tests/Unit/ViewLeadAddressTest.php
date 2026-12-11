<?php

/*
 * Pictures given by address (image block, banner background) follow the first picture rule too: at once with
 * high priority only as the page's first picture, lazy otherwise (the banner background had no `loading` at all, the
 * image was always lazy). An image by address with "fit: contain" keeps a 16:9 box until it has loaded (CSS
 * `aspect-ratio: auto 16/9` — the picture's own shape once loaded), so the page does not jump from a zero height.
 * Helpers: g7b_ref (UploadedImageTest), g7b_lead_view / g7b_lead_blocks (tests/helpers.php).
 */

T::case('pictures by address: first picture eager/high, others lazy', function (): void {
    $addr = ['type' => 'image', 'props' => ['src' => '/a.png', 'alt' => 'a']];
    $heroAddr = ['type' => 'hero', 'props' => ['title' => 't', 'background' => 'image', 'bg_image' => '/h.png']];
    $up = ['type' => 'image', 'props' => ['upload' => g7b_ref('a', 2560, 1440), 'alt' => 'u']];
    [$a, $h, $u] = g7b_lead_blocks(g7b_lead_view([[[], [$addr, $heroAddr, $up]]]));
    T::same(['eager', 'high'], [$a['img_loading'] ?? null, $a['img_priority'] ?? null], 'image by address first: eager, high');
    T::same(['lazy', 'auto'], [$h['img_loading'] ?? null, $h['img_priority'] ?? null], 'banner by address after it: lazy');
    T::same('lazy', $u['pic']['loading'], 'uploaded after them: lazy');
    [$h] = g7b_lead_blocks(g7b_lead_view([[[], [$heroAddr]]]));
    T::same(['eager', 'high'], [$h['img_loading'] ?? null, $h['img_priority'] ?? null], 'banner by address first: eager, high');
    [, $a] = g7b_lead_blocks(g7b_lead_view([[[], [$up]], [[], [$addr]]]));
    T::same(['lazy', 'auto'], [$a['img_loading'] ?? null, $a['img_priority'] ?? null], 'later section: lazy');
    [$u] = g7b_lead_blocks(g7b_lead_view([[[], [$up]]]));
    T::same(false, array_key_exists('img_loading', $u), 'uploaded pictures keep their own fields only');
});

T::case('image by address, fit contain: provisional 16:9 box; cover keeps aspect-video; uploaded unchanged', function (): void {
    $view = static fn (array $p): array => g7b_lead_blocks(g7b_lead_view([[[], [['type' => 'image', 'props' => $p]]]]))[0];
    T::true(str_contains($view(['src' => '/a.png'])['img_class'], 'gbuilder:aspect-[auto_16/9]'), 'contain: box until loaded');
    $cover = $view(['src' => '/a.png', 'fit' => 'cover'])['img_class'];
    T::true(str_contains($cover, 'gbuilder:aspect-video') && ! str_contains($cover, 'aspect-[auto'), 'cover: fixed 16:9 as before');
    T::same(false, str_contains($view(['upload' => g7b_ref('b', 2560, 1440)])['img_class'], 'aspect-[auto'), 'uploaded: width/height attributes, no box class');
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    T::true(str_contains($css, 'aspect-ratio:auto 16/9') || str_contains($css, 'aspect-ratio: auto 16/9'), 'built CSS has the box');
});

T::case('overlay: address pictures read img_loading / img_priority (home and page-show)', function (): void {
    foreach (['home.json', 'page-show.json'] as $file) {
        $json = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/'.$file);
        T::same(3, substr_count($json, "\"loading\": \"{{blk.img_loading ?? 'lazy'}}\""), $file.': two image nodes and the banner background');
        T::same(3, substr_count($json, "\"fetchPriority\": \"{{blk.img_priority ?? 'auto'}}\""), $file.': their priority');
        $doc = json_decode($json, true);
        $bg = g7b_node_by_testid($doc, 'gbuilder-hero-bg');
        T::same("{{blk.img_loading ?? 'lazy'}}", $bg['props']['loading'] ?? null, $file.': banner background by address');
    }
});

/** First node with that data-testid whose src reads bg_src (the address background; the uploaded one reads pic) */
function g7b_node_by_testid(array $node, string $id): array
{
    if (($node['props']['data-testid'] ?? null) === $id && ($node['props']['src'] ?? '') === '{{blk.bg_src}}') {
        return $node;
    }
    foreach ($node as $k => $child) {
        if (is_array($child) && $k !== 'props') {
            $hit = g7b_node_by_testid($child, $id);
            if ($hit !== []) {
                return $hit;
            }
        }
    }

    return [];
}
