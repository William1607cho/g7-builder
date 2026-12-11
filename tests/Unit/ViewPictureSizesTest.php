<?php

/*
 * `sizes` of an uploaded picture by section width tier and columns. Body and wide sections take off the page
 * side gutters (2 × 2rem) and the column gaps (1.5rem) below their maximum width, and give the column's real maximum
 * above it; a full-width section is as wide as the window (`100vw` — the 2560 copy at 1440 is the right pick there;
 * a smaller copy would be stretched). Helpers: g7b_ref (UploadedImageTest), g7b_lead_view / g7b_lead_blocks.
 */

T::case('sizes by width tier and columns', function (): void {
    $img = ['type' => 'image', 'props' => ['upload' => g7b_ref('a', 2560, 1440), 'alt' => 'a']];
    $sizes = static function (string $width, int $columns) use ($img): string {
        $blocks = array_fill(0, $columns, $img);

        return g7b_lead_blocks(g7b_lead_view([[['width' => $width], $blocks]], $columns))[0]['pic']['sizes'];
    };
    T::same('(min-width: 960px) 896px, calc(100vw - 64px)', $sizes('content', 1), 'body width, 1 column');
    T::same('(min-width: 960px) 283px, calc((100vw - 112px) / 3)', $sizes('content', 3), 'body width, 3 columns');
    T::same('(min-width: 1280px) 1216px, calc(100vw - 64px)', $sizes('outer', 1), 'wide, 1 column');
    T::same('(min-width: 1280px) 596px, calc((100vw - 88px) / 2)', $sizes('outer', 2), 'wide, 2 columns');
    T::same('100vw', $sizes('full', 1), 'full width, 1 column: the window');
    T::same('calc((100vw - 24px) / 2)', $sizes('full', 2), 'full width, 2 columns');
});

T::case('sizes: slides and banners use the same rule', function (): void {
    $hero = ['type' => 'hero', 'props' => ['title' => 't', 'background' => 'image', 'bg_upload' => g7b_ref('d', 2560, 1477)]];
    $slider = ['type' => 'slider', 'props' => ['items' => [['upload' => g7b_ref('b', 2560, 1440), 'alt' => 'x']]]];
    [$h, $s] = g7b_lead_blocks(g7b_lead_view([[['width' => 'outer'], [$hero, $slider]]]));
    T::same('(min-width: 1280px) 1216px, calc(100vw - 64px)', $h['pic']['sizes'], 'banner');
    T::same('(min-width: 1280px) 1216px, calc(100vw - 64px)', $s['slides'][0]['pic']['sizes'], 'slide');
});
