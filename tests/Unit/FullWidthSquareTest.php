<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SectionSettings;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * 0.9.0: in a full-width section the outer box of every block is square — card blocks (board lists, HTML), a hero with
 * a background, the picture of an image block and the cards of a card grid lose their rounded corners (builder CSS
 * `gbuilder-sq`, outside the layers, `!important`). Small parts inside a block (buttons, thumbnails) keep theirs. The
 * section's "corner radius" (block border group) is not drawn there; its stored value stays, so switching the width back
 * to wide or content width brings it back. Wide and content width sections are unchanged.
 */

const G7B_SQ_TYPES = ['text', 'recent', 'popular', 'ticker', 'html', 'gallery', 'webzine', 'spacer', 'button', 'image', 'grid', 'hero'];

function g7b_sq_cfg(string $width, array $border = []): array
{
    $blocks = [];
    foreach (G7B_SQ_TYPES as $i => $type) {
        $props = match ($type) {
            'image' => ['src' => '/a.png', 'radius' => 'lg'],
            'hero' => ['heading' => '제목', 'bg_color' => '#223344'],
            'grid' => ['items' => [['title' => '가']], 'card' => true],
            'html' => ['html' => '<p>가</p>'],
            default => [],
        };
        $blocks[] = ['id' => 'b'.$i, 'type' => $type, 'props' => $props];
    }
    $doc = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => ['width' => $width] + $border, 'columns' => [['id' => 'c1', 'blocks' => $blocks]]],
    ]];

    return (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc, 'home')->config;
}

/** @return array<string, array<string, mixed>> block type => block view */
function g7b_sq_blocks(string $width, array $border = []): array
{
    $v = (new PageViewBuilder(BlockRegistry::defaults()))->build(g7b_sq_cfg($width, $border), 1);
    $out = [];
    foreach ($v['sections'][0]['cols'][0]['blocks'] as $b) {
        $out[$b['type']] = $b;
    }

    return $out;
}

/** @return list<string> keys of a block view whose class list holds the square mark */
function g7b_sq_keys(array $view): array
{
    $keys = [];
    array_walk_recursive($view, static function ($v, $k) use (&$keys): void {
        if (is_string($v) && in_array(PageViewBuilder::SQUARE, explode(' ', $v), true)) {
            $keys[] = (string) $k;
        }
    });
    sort($keys);

    return $keys;
}

T::case('전체 폭 — 블록 바깥 상자마다 사각 표식(감싸개·이미지 그림·카드 격자 카드), 안쪽 작은 요소에는 없음', function (): void {
    $full = g7b_sq_blocks('full');
    T::same(count(G7B_SQ_TYPES), count($full), '블록 12종');
    foreach ($full as $type => $b) {
        $want = match ($type) {
            'image' => ['img_class', 'wrap_class'],
            'grid' => ['card_class', 'wrap_class'],
            default => ['wrap_class'],
        };
        T::same($want, g7b_sq_keys($b), $type.' — 바깥 상자만');
    }
    T::same('gbuilder-sq', PageViewBuilder::SQUARE, '표식 이름');
});

T::case('와이드·본문 폭 — 사각 표식 없음, 화면 데이터 그대로(둥근 모서리 유지)', function (): void {
    foreach (['outer', 'content'] as $w) {
        foreach (g7b_sq_blocks($w) as $type => $b) {
            T::same([], g7b_sq_keys($b), "{$w} {$type} — 표식 없음");
        }
        $b = g7b_sq_blocks($w);
        T::true(str_contains($b['recent']['wrap_class'], 'gbuilder:rounded-xl'), "{$w} — 게시판 카드 둥근 모서리 그대로");
        T::true(str_contains($b['image']['img_class'], 'gbuilder:rounded-2xl'), "{$w} — 이미지 둥글기 그대로");
    }
});

T::case('섹션 「모서리 둥글기」 — 전체 폭에서는 그리지 않고 저장 값은 그대로(와이드로 돌리면 다시)', function (): void {
    $border = ['border_color' => '#112233', 'border_radius' => '8'];
    T::same('8', g7b_sq_cfg('full', $border)['sections'][0]['settings']['border_radius'] ?? null, '전체 폭이어도 저장 값 8 유지(정제가 지우지 않음)');
    $full = g7b_sq_blocks('full', $border);
    $outer = g7b_sq_blocks('outer', $border);
    foreach ($full as $type => $b) {
        T::same(false, str_contains($b['wrap_class'], SectionSettings::BORDER_RADIUS_CLASS), "전체 폭 {$type} — 둥글기 클래스 없음");
        T::true(str_contains($b['wrap_class'], SectionSettings::BORDER_BASE_CLASS), "전체 폭 {$type} — 테두리 선은 그대로");
        T::true(str_contains($outer[$type]['wrap_class'], SectionSettings::BORDER_RADIUS_CLASS), "와이드 {$type} — 둥글기 클래스 있음");
    }
});

/** @return array<string, string> selector => body, top-level rules only (comments dropped) */
function g7b_sq_rules(string $file): array
{
    $flat = (string) preg_replace('/\s+/', ' ', (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__, 2).'/'.$file)));
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $flat, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as $r) {
        // declarations without whitespace and without a last `;` (the build has both taken out)
        $out[trim($r[1])] = rtrim((string) preg_replace('/\s+/', '', $r[2]), ';');
    }

    return $out;
}

T::case('CSS — 사각 표식은 층 밖 !important(블록 둥근 모서리 유틸리티보다 앞섬)', function (): void {
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $file) {
        T::same('border-radius:0!important', g7b_sq_rules($file)['.gbuilder-sq'] ?? null, $file.' — 규칙');
        // the ticker's visible box is its band inside the wrapper (fixed class in the overlay, not screen data)
        T::same('border-radius:0!important', g7b_sq_rules($file)['.gbuilder-sq .gbuilder-ticker'] ?? null, $file.' — 티커 띠');
    }
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    $at = strpos($css, '.gbuilder-sq{');
    $before = substr($css, 0, (int) $at);
    T::true($at !== false, '빌드 CSS 에 있음');
    $ext = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/home.json');
    T::true(str_contains($ext, '"className": "gbuilder-ticker '), '티커 띠 클래스가 확장에 그대로(규칙이 잡는 이름)');
    T::same(0, substr_count($before, '{') - substr_count($before, '}'), '중괄호 깊이 0(층 밖)');
});
