<?php

use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Schema\YoutubeUrl;

/*
 * The page script keeps its own copies of a few server rules (image and icon names, the YouTube start
 * bound). Each copy is read out of resources/js/main.js and run here on the same samples as the server rule — they must
 * agree. (The JS literals use only syntax PCRE reads the same way.)
 */

/** The regular expression literal assigned to `var <name>` in main.js, as a PCRE pattern */
function g7b_js_rule(string $name): string
{
    $js = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/main.js');
    T::true(preg_match('/var '.$name.' = \/(.+)\/;\n/', $js, $m) === 1, 'main.js has '.$name);

    return '#'.($m[1] ?? '(?!)').'#D';
}

T::case('image and icon address rules of the script = server rules', function (): void {
    $hex = str_repeat('c', 32);
    $names = ["{$hex}-1280x720.webp", "{$hex}-2560x1440-x.webp", "{$hex}-1600x1600-s5.jpg", "{$hex}-640x640.png", "{$hex}-1280x16383.png",
        "{$hex}-12800x720.webp", "{$hex}-1280x163830.webp", "{$hex}-0x10.webp", "{$hex}-1280x720.gif", "{$hex}-1280x720-s0.webp", strtoupper($hex).'-1280x720.webp', "{$hex}-1280x720.webp/x"];
    $ref = g7b_js_rule('IMAGE_REF');
    $square = g7b_js_rule('SQUARE_URL');
    foreach ($names as $n) {
        $base = preg_match('#^(?:'.ImageRef::BASE_ROUTE_PATTERN.')$#D', $n) === 1;
        T::same($base, preg_match($ref, ImageRef::PREFIX.$n) === 1, 'IMAGE_REF = server base name shape: '.$n);
        $sq = preg_match('#^(?:'.ImageRef::ROUTE_PATTERN.')$#D', $n) === 1 && preg_match('/-s[1-9]\./', $n) === 1;
        T::same($sq, preg_match($square, ImageRef::PREFIX.$n) === 1, 'SQUARE_URL = server square copy shape: '.$n);
    }
    $icon = g7b_js_rule('ICON_URL');
    foreach ([$hex.'.png', $hex.'.webp', $hex.'.jpg', $hex.'.jpeg', $hex.'.gif', substr($hex, 1).'.png', strtoupper($hex).'.png'] as $n) {
        T::same(preg_match(IconRef::NAME_PATTERN, $n) === 1, preg_match($icon, IconRef::PREFIX.$n) === 1, 'ICON_URL = IconRef::NAME_PATTERN: '.$n);
    }
});

T::case('the script\'s YouTube start bound = YoutubeUrl::START_MAX', function (): void {
    $yt = g7b_js_rule('YT_SRC');
    $src = static fn (int $s): string => YoutubeUrl::EMBED.'abcdefghijk?start='.$s;
    foreach ([1, 9, 10, 999, 1000, 9999, 10000, 39999, 40000, 42999, 43000, 43199, YoutubeUrl::START_MAX] as $s) {
        T::same(1, preg_match($yt, $src($s)), 'start taken: '.$s);
    }
    foreach ([0, YoutubeUrl::START_MAX + 1, 43210, 43300, 44000, 50000, 99999, 100000] as $s) {
        T::same(0, preg_match($yt, $src($s)), 'start refused: '.$s);
    }
    T::same(1, preg_match($yt, YoutubeUrl::EMBED.'abcdefghijk'), 'no start');
    T::same(1, preg_match($yt, YoutubeUrl::EMBED.'videoseries?list=PL12'), 'playlist');
});
