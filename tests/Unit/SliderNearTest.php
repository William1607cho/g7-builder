<?php

use Plugins\G7\Builder\Schema\Blocks\SliderBlock;
use Plugins\G7\Builder\Schema\FieldSanitizer;

/*
 * The picture box of a slide (`frame_class`) skips its drawing while it is off screen (`content-visibility:
 * auto`) — a slide out of the track's view does not ask for its picture until a move brings it into view. The box keeps
 * its size (ratio class), so the track does not change height. No marking from the script (measured: marking the
 * neighbours took most of the saving away on small sliders).
 */

T::case('slide picture box carries the skip class; CSS skips off-screen boxes', function (): void {
    $b = new SliderBlock;
    $v = $b->view(FieldSanitizer::sanitizeAll($b->fields(), ['items' => [['src' => '/a.png', 'alt' => 'a'], ['src' => '/b.png', 'alt' => 'b']]]));
    T::true(str_contains($v['frame_class'], ' gbuilder-sf'), 'frame class');
    T::true(str_contains($v['frame_class'], 'gbuilder:aspect-') , 'the box has its own ratio (keeps its size while skipped)');
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $f) {
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/'.$f);
        T::true(g7b_css_has($css, '.gbuilder-sf { content-visibility: auto'), $f.': skip off screen');
        T::same(0, substr_count($css, 'gbuilder-near'), $f.': no near rule');
    }
});

T::case('the slider script does not mark slides (the browser decides by what is in view)', function (): void {
    foreach (['resources/js/main.js', 'dist/js/plugin.iife.js'] as $f) {
        $js = (string) file_get_contents(dirname(__DIR__, 2).'/'.$f);
        T::same(0, substr_count($js, 'data-gbuilder-near') + substr_count($js, 'function near('), $f.': no near marking');
    }
});
