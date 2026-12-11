<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\FieldSanitizer;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * 0.9.0: every block kind spans the window in a full-width section — no block of its own limits the box width there.
 * Blocks whose letters would otherwise touch the window edge (text, a hero without its own background, buttons, a flat
 * feature grid) keep the page frame's side gutter inside their box (`gbuilder-fb`); card-shaped blocks, images and
 * the spacer go edge to edge as they are. Line length inside a block follows the block's own settings.
 */

const G7B_FB_TYPES = ['text', 'recent', 'popular', 'ticker', 'html', 'gallery', 'webzine', 'spacer', 'button', 'image', 'grid', 'hero', 'cta', 'stats', 'faq', 'social', 'youtube', 'map', 'slider'];

const G7B_FB_YT = ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'caption' => 'c'];
const G7B_FB_MAP = ['code' => 'https://www.google.com/maps/embed?pb=!1m0', 'caption' => 'c'];

/** @return array<string, mixed> a block's screen data in a section of the given width (default props) */
function g7b_fb_block(string $type, string $width, array $props = []): array
{
    $registry = BlockRegistry::defaults();
    $props += FieldSanitizer::sanitizeAll($registry->get($type)->fields(), []);
    $doc = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => ['width' => $width], 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => $type, 'props' => $props]]]]],
    ]];
    $config = (new PageSanitizer($registry))->sanitize($doc)->config;

    return (new PageViewBuilder($registry))->build($config, 1, true)['sections'][0]['cols'][0]['blocks'][0];
}

T::case('블록 종류 전수 — 등록부 19종 = 블록 추가 모달 타일 18종 + 히어로(이미지 타일에서 모양 바꿈)', function (): void {
    $names = BlockRegistry::defaults()->names();
    sort($names);
    $want = G7B_FB_TYPES;
    sort($want);
    T::same($want, $names, '등록부 블록 종류');
    $tiles = array_merge(...array_values(G7BuilderDev\AdminLayoutGenerator::BLOCK_GROUPS));
    $tiles[] = 'hero';
    sort($tiles);
    T::same($want, $tiles, '모달 타일 + 히어로');
});

T::case('전체 폭 — 블록마다 박스 폭을 묶는 클래스 없음(최대 폭·가운데·내용 폭)', function (): void {
    foreach (G7B_FB_TYPES as $type) {
        $wrap = (string) (g7b_fb_block($type, 'full')['wrap_class'] ?? '');
        T::same(0, preg_match('/gbuilder:(max-w-|mx-auto|w-fit|w-auto|self-|justify-self-|w-\[)/', $wrap), $type.' 감싸개에 폭 제한 없음');
    }
});

T::case('전체 폭 — 글자가 창 가장자리에 붙는 블록만 바깥 틀 여백(gbuilder-fb)', function (): void {
    $edge = ['text' => [], 'button' => [], 'hero' => [], 'grid' => ['style' => 'flat'], 'stats' => ['style' => 'flat']];
    foreach ($edge as $type => $props) {
        T::true(str_contains((string) g7b_fb_block($type, 'full', $props)['wrap_class'], 'gbuilder-fb'), $type.' 옆 여백');
    }
    $plain = ['recent' => [], 'popular' => [], 'ticker' => [], 'html' => [], 'gallery' => [], 'webzine' => [], 'spacer' => [], 'image' => [],
        'grid' => ['style' => 'card'], 'hero' => ['background' => 'color', 'bg_color' => '#123456'], 'cta' => [], 'stats' => ['style' => 'card'],
        'youtube' => G7B_FB_YT, 'map' => G7B_FB_MAP, 'slider' => ['items' => [['src' => '/a.png', 'caption' => 'c']]]];
    foreach ($plain as $type => $props) {
        T::same(false, str_contains((string) (g7b_fb_block($type, 'full', $props)['wrap_class'] ?? ''), 'gbuilder-fb'), $type.' 끝까지 그대로(여백 없음)');
    }
});

T::case('전체 폭 — 이미지 아래 캡션·캡션 제목은 바깥 틀 여백(그림은 끝까지), 겹침 캡션·다른 폭은 그대로', function (): void {
    $below = g7b_fb_block('image', 'full', ['src' => '/a.png', 'caption' => 'c', 'caption_title' => 't']);
    T::true(str_contains($below['caption_class'], 'gbuilder-fb') && str_contains($below['caption_title_class'], 'gbuilder-fb'), '아래 캡션·제목 옆 여백');
    T::same(false, str_contains($below['wrap_class'], 'gbuilder-fb'), '그림 상자는 끝까지(감싸개 여백 없음)');
    $over = g7b_fb_block('image', 'full', ['src' => '/a.png', 'caption' => 'c', 'caption_pos' => 'overlay']);
    T::same(false, str_contains(json_encode($over), 'gbuilder-fb'), '겹침 캡션은 자기 여백(p-4)이 있어 그대로');
    $outer = g7b_fb_block('image', 'outer', ['src' => '/a.png', 'caption' => 'c', 'caption_title' => 't']);
    T::same(false, str_contains(json_encode($outer), 'gbuilder-fb'), '와이드 섹션은 그대로');
});

T::case('전체 폭 — 유튜브·지도: 캡션만 바깥 틀 여백, 지도와 가로 영상은 창 끝까지 사각, 세로 영상은 가운데 360px 그대로', function (): void {
    $yt = g7b_fb_block('youtube', 'full', G7B_FB_YT);
    T::true(str_contains($yt['caption_class'], 'gbuilder-fb'), '유튜브 캡션 옆 여백');
    T::same([0, true], [preg_match('/gbuilder:max-w-/', $yt['box_class']), str_contains($yt['box_class'], PageViewBuilder::SQUARE)], '가로 영상 상자: 창 끝까지(폭 묶음 없음)·사각');
    $fixed = g7b_fb_block('youtube', 'full', G7B_FB_YT + ['height_mode' => 'fixed', 'height' => 400]);
    T::same([0, true, '400px'], [preg_match('/gbuilder:max-w-/', $fixed['box_class']), str_contains($fixed['box_class'], PageViewBuilder::SQUARE), $fixed['height_px']], '직접 입력 높이도 창 끝까지·사각');
    foreach (['outer', 'content'] as $width) {
        $box = g7b_fb_block('youtube', $width, G7B_FB_YT)['box_class'];
        T::same([0, false, true], [preg_match('/gbuilder:max-w-/', $box), str_contains($box, PageViewBuilder::SQUARE), str_contains($box, 'gbuilder:rounded-xl')], $width.' 섹션: 폭은 섹션·열 그대로, 둥근 모서리');
    }
    $map = g7b_fb_block('map', 'full', G7B_FB_MAP);
    T::true(str_contains($map['caption_class'], 'gbuilder-fb'), '지도 캡션 옆 여백');
    T::same([true, 0], [str_contains($map['card_class'], PageViewBuilder::SQUARE), preg_match('/gbuilder:(max-w-|mx-auto)/', $map['card_class'])], '지도 상자: 창 끝까지·사각');
    foreach (['outer', 'content'] as $width) {
        T::same(false, str_contains(json_encode(g7b_fb_block('youtube', $width, G7B_FB_YT)).json_encode(g7b_fb_block('map', $width, G7B_FB_MAP)), 'gbuilder-fb'), $width.' 섹션은 그대로');
        T::same(false, str_contains(g7b_fb_block('map', $width, G7B_FB_MAP)['card_class'], PageViewBuilder::SQUARE), $width.' 지도 모서리 그대로');
    }
    $tall = g7b_fb_block('youtube', 'full', ['url' => 'https://www.youtube.com/shorts/aBcDeFgHiJk']);
    T::true(str_contains($tall['box_class'], 'gbuilder:max-w-[360px]') && str_contains($tall['box_class'], 'gbuilder:aspect-[9/16]'), '세로 영상은 전체 폭에서도 360px 까지');
    T::same([false, true], [str_contains($tall['box_class'], PageViewBuilder::SQUARE), str_contains($tall['box_class'], 'gbuilder:rounded-xl')], '세로 영상은 가운데 놓여 둥근 모서리 그대로');
    $byShape = g7b_fb_block('youtube', 'full', G7B_FB_YT + ['aspect' => 'tall']);
    T::same([false, true], [str_contains($byShape['box_class'], PageViewBuilder::SQUARE), str_contains($byShape['box_class'], 'gbuilder:max-w-[360px]')], '모양 칸으로 세로를 골라도 같음');
    $classic = g7b_fb_block('youtube', 'full', G7B_FB_YT + ['aspect' => 'classic']);
    T::same([true, 0], [str_contains($classic['box_class'], PageViewBuilder::SQUARE), preg_match('/gbuilder:max-w-/', $classic['box_class'])], '4:3 도 창 끝까지·사각');
});

T::case('전체 폭 아닌 섹션 — 블록 화면 데이터 그대로(바깥 틀 여백 없음)', function (): void {
    foreach (['content', 'outer'] as $width) {
        foreach (G7B_FB_TYPES as $type) {
            T::same(false, str_contains((string) (g7b_fb_block($type, $width)['wrap_class'] ?? ''), 'gbuilder-fb'), $width.' '.$type);
        }
    }
});

T::case('전체 폭 — 바깥 틀 여백 CSS: 섹션의 여백 변수 절반(기본 1rem·데스크톱 2rem), 층 밖', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $file) {
        // compared without whitespace (the build has it taken out; a last `;` goes too)
        $css = (string) file_get_contents($root.'/'.$file);
        T::true(g7b_css_has($css, '.gbuilder-fb { padding-inline: calc(var(--gbuilder-gut, 2rem) / 2)'), $file.' — .gbuilder-fb');
    }
    $css = (string) file_get_contents($root.'/dist/css/plugin.css');
    $at = strpos($css, '.gbuilder-fb{');
    $before = substr($css, 0, (int) $at);
    T::same(0, substr_count($before, '{') - substr_count($before, '}'), '중괄호 깊이 0(층 밖)');
});
