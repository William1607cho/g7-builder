<?php

use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Schema\RefWalk;
use Plugins\G7\Builder\Support\PageKeys;

/*
 * One walk for uploaded file references, the route constraints built from shared parts — the strings the routes get are
 * the 0.11.0 ones (route:list unchanged). And no check lets a line break through at the end of a value.
 */

T::case('a line break at the end of a value is never let through', function (): void {
    $hex = str_repeat('a', 32);
    T::same('', IconRef::clean(IconRef::PREFIX.$hex.".png\n"), 'icon address');
    T::same(null, Plugins\G7\Builder\Presets\PresetSlots::number("1\n"), 'slot number');
    T::same(5, Plugins\G7\Builder\Schema\ImageSizes::focus("1\n"), 'cut place');
    T::same(null, Plugins\G7\Builder\Schema\Contrast::toneFor("#000000\n"), 'colour tone');
    $clean = static fn (array $field, mixed $v): mixed => Plugins\G7\Builder\Schema\FieldSanitizer::sanitize($field, $v);
    T::same('', $clean(['kind' => 'color', 'default' => ''], "#112233\n"), 'colour');
    T::same(1, $clean(['kind' => 'int', 'min' => 1, 'max' => 9, 'default' => 1], "5\n"), 'whole number');
    T::same(['mode' => 'only', 'ids' => [2]], $clean(['kind' => 'boards', 'default' => ['mode' => 'all', 'ids' => []]], ['mode' => 'only', 'ids' => ["1\n", '2']]), 'board id');
    T::same(['mode' => 'only', 'ids' => []], $clean(['kind' => 'boards', 'default' => ['mode' => 'all', 'ids' => []]], ['mode' => 'only', 'ids' => [], 'slug' => "notice\n"]), 'board slug');
    $doc = (new Plugins\G7\Builder\Schema\PageSanitizer(Plugins\G7\Builder\Schema\BlockRegistry::defaults()))->sanitize(['_meta' => ['version' => 2], 'sections' => [['id' => "abc\n", 'columns' => [['id' => 'c', 'blocks' => []]]]]]);
    T::same('s1', $doc->config['sections'][0]['id'] ?? null, 'section id: the place-based one instead');
});

T::case('route constraint strings are those of 0.11.0', function (): void {
    T::same('[a-f0-9]{32}-[1-9][0-9]{0,3}x[1-9][0-9]{0,4}(-x|-s[1-9])?\.(webp|jpg|png)', ImageRef::ROUTE_PATTERN, 'image route');
    T::same('[a-f0-9]{32}-[1-9][0-9]{0,3}x[1-9][0-9]{0,4}\.(webp|jpg|png)', ImageRef::BASE_ROUTE_PATTERN, 'image base route');
    T::same('[a-f0-9]{32}\.(png|webp|jpg)', IconRef::ROUTE_PATTERN, 'icon route');
    T::same('/^[a-f0-9]{32}\.(png|webp|jpg)$/D', IconRef::NAME_PATTERN, 'icon name rule');
    T::same('home|embed-[a-z0-9-]{1,32}', PageKeys::ROUTE_PATTERN, 'page key route');
    T::same('embed-[a-z0-9-]{1,32}', PageKeys::EMBED_ROUTE_PATTERN, 'template key route');
    $hex = str_repeat('a', 32);
    foreach (["{$hex}-1280x720.webp" => '', "{$hex}-2560x1440-x.webp" => 'x', "{$hex}-1600x1600-s5.jpg" => 's5'] as $name => $variant) {
        T::same($variant, ImageRef::parse($name)['variant'] ?? null, 'parse: '.$name);
        T::same(1, preg_match('#^(?:'.ImageRef::ROUTE_PATTERN.')$#', $name), 'route matches: '.$name);
    }
    foreach (["{$hex}-12800x720.webp", "{$hex}-1280x720.gif", "{$hex}-1280x720-s0.webp", strtoupper($hex).'-1280x720.webp'] as $bad) {
        T::same(null, ImageRef::parse($bad), 'parse refuses: '.$bad);
    }
});

T::case('one walk, the reading of a name decides', function (): void {
    $hex = str_repeat('b', 32);
    $img = ImageRef::PREFIX."{$hex}-1280x720.webp";
    $icon = IconRef::PREFIX.str_repeat('c', 32).'.png';
    $layout = ['sections' => [['a' => $img, 'b' => [$icon, $img], 'c' => 7, 'd' => ImageRef::PREFIX."{$hex}-1280x720-x.webp"]]];
    T::same(["{$hex}-1280x720.webp"], ImageRef::collect($layout), 'images: base names once, a copy address is not a reference');
    T::same([str_repeat('c', 32).'.png'], IconRef::collect($layout), 'icons');
    $gone = ImageRef::dropMissing($layout, static fn (string $n): bool => false);
    T::same(['', [$icon, ''], 7], [$gone['sections'][0]['a'], $gone['sections'][0]['b'], $gone['sections'][0]['c']], 'missing image references emptied, the rest kept');
    T::same($layout, IconRef::dropMissing($layout, static fn (string $n): bool => true), 'all icons there: unchanged');
    T::same(['x', 'y'], RefWalk::collect(['x', ['y', 'x'], 'z'], static fn (string $s): string => $s === 'z' ? '' : $s), 'walk with any reader');
});
