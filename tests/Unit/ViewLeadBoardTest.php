<?php

/*
 * Board picture blocks (gallery, webzine) take part in the first picture rule. As the page's first picture
 * block their first row loads at once (`lead_items` — gallery 4, webzine 1; the first one with high priority); after
 * them no uploaded picture is the first one. Helpers: g7b_ref (UploadedImageTest), g7b_lead_view / g7b_lead_blocks
 * (tests/helpers.php).
 */

function g7b_overlay_imgs(array $node, array &$out, ?string $iter = null): void
{
    if (isset($node['iteration']['index_var'])) {
        $iter = $node['iteration']['item_var'].'/'.$node['iteration']['index_var'];
    }
    if (($node['name'] ?? '') === 'Img' && str_contains((string) ($node['props']['src'] ?? ''), 'item.')) {
        $out[] = [$iter, $node['props']['src'], $node['props']['loading'] ?? null, $node['props']['fetchPriority'] ?? null];
    }
    foreach ($node as $key => $child) {
        if (is_array($child) && $key !== 'props' && $key !== 'iteration') {
            g7b_overlay_imgs($child, $out, $iter);
        }
    }
}

T::case('gallery or webzine as the first picture block: first row at once', function (): void {
    $gallery = ['type' => 'gallery', 'props' => []];
    $webzine = ['type' => 'webzine', 'props' => []];
    $img = ['type' => 'image', 'props' => ['upload' => g7b_ref('a', 2560, 1440), 'alt' => 'a']];
    [$g, $i] = g7b_lead_blocks(g7b_lead_view([[[], [$gallery, $img]]]));
    T::same(4, $g['lead_items'] ?? null, 'gallery first: 4 thumbnails at once');
    T::same(['lazy', 'auto'], [$i['pic']['loading'], $i['pic']['priority']], 'uploaded picture after it: not the first picture');
    [$w] = g7b_lead_blocks(g7b_lead_view([[[], [$webzine]]]));
    T::same(1, $w['lead_items'] ?? null, 'webzine first: 1 thumbnail at once');
    [$i, $g] = g7b_lead_blocks(g7b_lead_view([[[], [$img, $gallery]]]));
    T::same(['eager', false], [$i['pic']['loading'], array_key_exists('lead_items', $g)], 'gallery after the first picture: nothing at once');
    [, $g] = g7b_lead_blocks(g7b_lead_view([[[], [['type' => 'text', 'props' => ['title' => 't']]]], [[], [$gallery]]]));
    T::same(false, array_key_exists('lead_items', $g), 'gallery in a later section: nothing at once');
    [$g] = g7b_lead_blocks(g7b_lead_view([[['hide_mobile' => true], [$gallery]]]));
    T::same(false, array_key_exists('lead_items', $g), 'gallery in a first section hidden on phones: nothing at once');
});

T::case('overlay: gallery and webzine thumbnails follow lead_items (home and page-show)', function (): void {
    foreach (['home.json', 'page-show.json'] as $file) {
        $doc = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/'.$file), true);
        $imgs = [];
        g7b_overlay_imgs($doc, $imgs);
        $want = [
            ['item/gn', '{{item.thumbnail}}', "{{(blk.lead_items ?? 0) > gn ? 'eager' : 'lazy'}}", "{{(blk.lead_items ?? 0) > 0 && gn === 0 ? 'high' : 'auto'}}"],
            ['item/wn', '{{item.thumbnail}}', "{{(blk.lead_items ?? 0) > wn ? 'eager' : 'lazy'}}", "{{(blk.lead_items ?? 0) > 0 && wn === 0 ? 'high' : 'auto'}}"],
            ['item/wn', '{{item.fallback_image}}', "{{(blk.lead_items ?? 0) > wn ? 'eager' : 'lazy'}}", "{{(blk.lead_items ?? 0) > 0 && wn === 0 ? 'high' : 'auto'}}"],
        ];
        T::same($want, array_values(array_filter($imgs, static fn (array $r): bool => $r[0] !== null)), $file.': gallery and webzine thumbnails');
    }
});

T::case('gallery and webzine first row: the bot evaluator (core PHP) reads the same expressions', function (): void {
    if (! class_exists(\App\Seo\ExpressionEvaluator::class)) {
        fwrite(STDOUT, "건너뜀 [갤러리·웹진 첫 줄 봇 식] 코어 평가기 없음\n");

        return;
    }
    $ev = new \App\Seo\ExpressionEvaluator;
    $load = "{{(blk.lead_items ?? 0) > gn ? 'eager' : 'lazy'}}";
    $prio = "{{(blk.lead_items ?? 0) > 0 && gn === 0 ? 'high' : 'auto'}}";
    $got = [];
    foreach ([[4, 0], [4, 3], [4, 4], [null, 0]] as [$lead, $n]) {
        $ctx = ['blk' => $lead === null ? [] : ['lead_items' => $lead], 'gn' => $n];
        $got[] = $ev->evaluate($load, $ctx).'/'.$ev->evaluate($prio, $ctx);
    }
    T::same(['eager/high', 'eager/auto', 'lazy/auto', 'lazy/auto'], $got, 'first row at once, the first one high; no lead: lazy');
});
