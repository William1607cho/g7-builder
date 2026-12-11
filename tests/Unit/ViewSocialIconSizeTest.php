<?php

use Plugins\G7\Builder\Schema\Blocks\SocialBlock;
use Plugins\G7\Builder\Schema\FieldSanitizer;

/*
 * An uploaded social icon has `width`/`height` matching its size class (icon box 32/40/48 px, icon next to a
 * name 20/24/32 px), so the row does not move while the icons load.
 */

T::case('social icons: width and height from the size class', function (): void {
    $b = new SocialBlock;
    $icon = G7B_ICON; // an uploaded icon address (SocialBlockTest, read before this file)
    $view = static function (string $size, string $display) use ($b, $icon): array {
        $items = [['label' => 'A', 'href' => 'https://example.com/a', 'image' => $icon], ['label' => 'B', 'href' => 'https://example.com/b', 'image' => '']];

        return $b->view(FieldSanitizer::sanitizeAll($b->fields(), ['items' => $items, 'size' => $size, 'display' => $display]));
    };
    $got = [];
    foreach (['sm', 'md', 'lg'] as $size) {
        foreach (['icon', 'icon_label'] as $display) {
            $v = $view($size, $display);
            $it = $v['items'][0];
            T::same(true, $it['has_image'], 'icon item has an image ('.$size.'/'.$display.')');
            $got[] = $size.'/'.$display.'='.($it['img_w'] ?? '-').'x'.($it['img_h'] ?? '-');
            T::same(false, array_key_exists('img_w', $v['items'][1]), 'a name-only item gets no size');
        }
    }
    T::same(['sm/icon=32x32', 'sm/icon_label=20x20', 'md/icon=40x40', 'md/icon_label=24x24', 'lg/icon=48x48', 'lg/icon_label=32x32'], $got, 'sizes');
    unset($icon);
});

T::case('overlay: the social icon Img reads img_w / img_h (home and page-show)', function (): void {
    foreach (['home.json', 'page-show.json'] as $file) {
        $json = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/'.$file);
        T::same(1, substr_count($json, '"width": "{{sc.img_w ?? 0}}"') + 0, $file.': width');
        T::same(1, substr_count($json, '"height": "{{sc.img_h ?? 0}}"') + 0, $file.': height');
    }
});
