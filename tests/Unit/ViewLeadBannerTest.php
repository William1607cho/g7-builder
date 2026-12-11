<?php

/*
 * An uploaded banner (hero) background follows the first picture rule like any other uploaded picture — at once
 * and with high priority only as the page's first picture, else lazy (it used to load at once everywhere).
 * Helpers: g7b_ref (UploadedImageTest), g7b_lead_view / g7b_lead_blocks (ViewLeadHideMobileTest).
 */

T::case('uploaded banner background: eager only as the first picture', function (): void {
    $hero = ['type' => 'hero', 'props' => ['title' => 't', 'background' => 'image', 'bg_upload' => g7b_ref('d', 2560, 1477)]];
    $img = ['type' => 'image', 'props' => ['upload' => g7b_ref('a', 2560, 1440), 'alt' => 'a']];
    [$h] = g7b_lead_blocks(g7b_lead_view([[[], [$hero]]]));
    T::same(['eager', 'high'], [$h['pic']['loading'], $h['pic']['priority']], 'banner first: eager, high');
    [$i, $h] = g7b_lead_blocks(g7b_lead_view([[[], [$img, $hero]]]));
    T::same(['eager', 'lazy', 'auto'], [$i['pic']['loading'], $h['pic']['loading'], $h['pic']['priority']], 'banner after the first picture: lazy');
    [, $h] = g7b_lead_blocks(g7b_lead_view([[[], [$img]], [[], [$hero]]]));
    T::same(['lazy', 'auto'], [$h['pic']['loading'], $h['pic']['priority']], 'banner in a later section: lazy');
});

T::case('uploaded banner background: the block alone does not decide (the page builder does)', function (): void {
    $b = new \Plugins\G7\Builder\Schema\Blocks\HeroBlock;
    $v = $b->view(\Plugins\G7\Builder\Schema\FieldSanitizer::sanitizeAll($b->fields(), ['title' => 't', 'background' => 'image', 'bg_upload' => g7b_ref('d', 2560, 1477)]));
    T::same(['lazy', 'auto'], [$v['pic']['loading'], $v['pic']['priority']], 'block view: the uploaded picture default');
    foreach (['home.json', 'page-show.json'] as $file) {
        $json = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/'.$file);
        T::same(0, substr_count($json, "blk.pic?.loading ?? 'eager'"), $file.': no eager fallback left');
    }
});
