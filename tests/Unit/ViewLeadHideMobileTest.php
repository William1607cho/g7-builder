<?php

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Embed\PageEmbedder;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PagePictures;

/*
 * Which picture is the page's first one: not one in a first section hidden on phones (`hide_mobile` — phones would ask
 * for a picture they never show, at once and with high priority), and only one on a general page with several templates.
 * Helpers: g7b_ref (UploadedImageTest), g7b_lead_view / g7b_lead_blocks (tests/helpers.php), g7b_embed_env
 * (EmbedPublicTest).
 */

T::case('first section hidden on phones: its picture is not the first picture', function (): void {
    $img = ['type' => 'image', 'props' => ['upload' => g7b_ref('a', 2560, 1440), 'alt' => 'a']];
    $v = g7b_lead_view([[['hide_mobile' => true], [$img]], [[], [$img]]]);
    [$first, $second] = g7b_lead_blocks($v);
    T::same(['lazy', 'auto'], [$first['pic']['loading'], $first['pic']['priority']], 'hidden first section: lazy, normal priority');
    T::same(['lazy', 'auto'], [$second['pic']['loading'], $second['pic']['priority']], 'second section: still not the first picture');
    $v = g7b_lead_view([[[], [$img]], [[], [$img]]]);
    [$first, $second] = g7b_lead_blocks($v);
    T::same(['eager', 'high'], [$first['pic']['loading'], $first['pic']['priority']], 'shown first section: first picture (as before)');
    T::same(['lazy', 'auto'], [$second['pic']['loading'], $second['pic']['priority']], 'second picture lazy (as before)');
});

T::case('slider in a first section hidden on phones: no eager first slide', function (): void {
    $slider = ['type' => 'slider', 'props' => ['items' => [['upload' => g7b_ref('b', 2560, 1440), 'alt' => 'x'], ['upload' => g7b_ref('c', 2560, 1440), 'alt' => 'y']]]];
    [$s] = g7b_lead_blocks(g7b_lead_view([[['hide_mobile' => true], [$slider]]]));
    T::same([['lazy', 'lazy'], ['auto', 'auto']], [array_column($s['slides'], 'loading'), array_column($s['slides'], 'priority')], 'slides lazy');
});

T::case('several templates on one page: one first picture, in the first template that holds any', function (): void {
    [$embeds, $editor, $bundles] = g7b_embed_env();
    $doc = static fn (array $blocks): array => ['_meta' => ['version' => 2], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => $blocks]]]]];
    $up = ['id' => 'b', 'type' => 'image', 'props' => ['upload' => g7b_ref('a', 2560, 1440), 'alt' => 'a']];
    $templates = [
        'text' => [['id' => 'b', 'type' => 'text', 'props' => ['title' => 't']]],
        'up' => [$up],
        'address' => [['id' => 'b', 'type' => 'image', 'props' => ['src' => '/a.png', 'alt' => 'a']]],
        'slides' => [['id' => 'b', 'type' => 'slider', 'props' => ['items' => [['upload' => g7b_ref('b', 2560, 1440), 'alt' => 'x'], ['src' => '/b.png', 'alt' => 'y']]]]],
        'board' => [['id' => 'b', 'type' => 'gallery', 'props' => []]],
        'empty' => [['id' => 'b', 'type' => 'gallery', 'props' => []]],
        'phone' => [$up],
    ];
    foreach ($templates as $name => $blocks) {
        $bundles->create('embed-'.$name, $name, 1);
        $config = $doc($blocks);
        $config['sections'][0]['settings'] = ['hide_mobile' => $name === 'phone'];
        $editor->saveDraft('embed-'.$name, $config, 1);
        $editor->publish('embed-'.$name, 1);
    }
    // the block data of the board: one post with a thumbnail, and for `empty` one without
    $fill = static function (array $view, string $key, Audience $audience): array {
        $view = BlockDataService::strip($view);
        foreach ($view['sections'] as $s => $section) {
            foreach ($section['cols'][0]['blocks'] as $b => $block) {
                if ($block['type'] === 'gallery') {
                    $view['sections'][$s]['cols'][0]['blocks'][$b]['items'] = [['has_thumbnail' => $key === 'embed-board']];
                }
            }
        }

        return [$view, false];
    };
    $marks = static function (array $names) use ($embeds, $fill): array {
        $body = implode('', array_map(static fn (string $n): string => "<p>[g7-builder:{$n}]</p>", $names));
        $out = (new PageEmbedder($embeds, null, null, $fill))->embed(['id' => 7, 'content' => $body, 'content_mode' => 'html'], Audience::caller());

        return array_map(static function (array $piece): string {
            $b = $piece['sections'][0]['cols'][0]['blocks'][0];

            return (string) ($b['pic']['loading'] ?? $b['img_loading'] ?? $b['slides'][0]['loading'] ?? (isset($b['lead_items']) ? 'eager' : 'lazy'))
                .'/'.($b['pic']['priority'] ?? $b['img_priority'] ?? $b['slides'][0]['priority'] ?? '-');
        }, $out['segments']);
    };
    T::same(['lazy/-', 'eager/high', 'lazy/auto', 'lazy/auto', 'lazy/-'], $marks(['text', 'up', 'address', 'slides', 'board']), 'a template without a picture does not count; every one after the first is lazy');
    T::same(['eager/high', 'lazy/auto'], $marks(['up', 'up']), 'the same template twice');
    T::same(['eager/-', 'lazy/auto'], $marks(['board', 'up']), 'a board picture block first');
    T::same(['eager/high', 'lazy/-'], $marks(['slides', 'board']), 'a slider first');
    T::same(['lazy/auto', 'eager/high', 'lazy/auto'], $marks(['phone', 'up', 'up']), 'a template hidden on phones does not take the place');
    T::same(['eager/-', 'eager/high', 'lazy/-'], $marks(['empty', 'up', 'board']), 'nor does a board block without a thumbnail');
    T::same([false, false], [PagePictures::any([]), PagePictures::any([['cols' => [['blocks' => [['type' => 'text']]]]]])], 'no picture');
});

T::case('screen data shape marker moves on (the same layout draws differently)', function (): void {
    T::same('w8', PageCache::VIEW_SCHEME, 'marker w8');
    T::same('gbuilder:page:home:w8:rev:3', (new PageCache)->dataKey('home', 3), 'data key');
});
