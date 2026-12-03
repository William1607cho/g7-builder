<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Blocks\GridBlock;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SectionSettings;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * 0.9.0 visitor output of the three widths. Each section row gets the builder's own CSS classes (resources/css/main.css,
 * not template classes): width min(max, window − scrollbar − side gutters), centred on its (centred) parent, so a
 * section may leave the page body of a general page. Full sections keep their blocks inside the inner content width
 * (padding on the column grid); the background of the grid spans the window.
 */

/** @return array<string, mixed> */
function g7b_wv_view(array $settings, bool $embed = false, string $blockType = 'text', array $props = ['title' => 'T']): array
{
    $doc = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => $settings, 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => $blockType, 'props' => $props]]]]],
    ]];
    $config = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc)->config;

    return (new PageViewBuilder(BlockRegistry::defaults()))->build($config, 1, $embed)['sections'][0];
}

T::case('폭 — 섹션 줄 클래스: 빌더 자체 CSS(기본·모바일 = 바깥 틀 여백 1rem, 데스크톱 = 2rem)', function (): void {
    foreach (['content', 'outer', 'full'] as $w) {
        $s = g7b_wv_view(['width' => $w, 'padding' => 'md']);
        T::same('gbuilder-w gbuilder-w-'.$w.' gbuilder:py-8', $s['row_class'], $w.' 기본');
        T::same($s['row_class'], $s['row_mobile_class'], $w.' 모바일 = 기본');
        T::same('gbuilder-w gbuilder-w-desk gbuilder-w-'.$w.' gbuilder:py-8', $s['row_desktop_class'], $w.' 데스크톱');
    }
    T::same('gbuilder:hidden', g7b_wv_view(['width' => 'outer', 'hide_mobile' => true])['row_mobile_class'], '모바일 숨김 그대로');
    $home = g7b_wv_view(['width' => 'full']);
    $emb = g7b_wv_view(['width' => 'full'], true);
    T::same([$home['row_class'], $home['row_desktop_class'], $home['grid_class']], [$emb['row_class'], $emb['row_desktop_class'], $emb['grid_class']], '홈·템플릿 같은 클래스(맥락으로 폭을 바꾸지 않음)');
});

T::case('폭 — 안쪽 내용 폭: 전체 폭 섹션만, 칸 없으면 와이드, 배경은 창 끝까지(모서리 둥글림 없음)', function (): void {
    foreach (['outer', 'content', 'full'] as $in) {
        $s = g7b_wv_view(['width' => 'full', 'inner_width' => $in]);
        T::true(str_contains($s['grid_class'], ' gbuilder-in gbuilder-in-'.$in), '안쪽 '.$in.' (기본)');
        T::true(str_contains($s['grid_mobile_class'], ' gbuilder-in gbuilder-in-'.$in), '안쪽 '.$in.' (모바일)');
    }
    T::true(str_contains(g7b_wv_view(['width' => 'full'])['grid_class'], 'gbuilder-in gbuilder-in-outer'), '칸 없음 = 와이드');
    T::true(str_contains(g7b_wv_view(['width' => 'full', 'inner_width' => 'zzz'])['grid_class'], 'gbuilder-in-outer'), '밖 값 = 와이드');
    foreach (['content', 'outer'] as $w) {
        $s = g7b_wv_view(['width' => $w, 'inner_width' => 'full', 'background' => '#123456']);
        T::same(false, str_contains($s['grid_class'].$s['grid_mobile_class'], 'gbuilder-in'), $w.' 섹션은 안쪽 폭 칸을 쓰지 않음');
        T::true(str_contains($s['grid_class'], 'gbuilder:rounded-lg'), $w.' 배경 상자는 그대로(둥근 모서리)');
    }
    $bg = g7b_wv_view(['width' => 'full', 'background' => '#123456']);
    T::same(false, str_contains($bg['grid_class'].$bg['grid_mobile_class'], 'rounded'), '전체 폭 배경은 둥근 모서리 없음');
    T::true(str_contains($bg['grid_class'], 'gbuilder-in-pad') && str_contains($bg['grid_mobile_class'], 'gbuilder-in-pad'), '배경 있으면 안쪽 최소 여백(1rem)');
    T::same(false, str_contains(g7b_wv_view(['width' => 'full'])['grid_class'], 'gbuilder-in-pad'), '배경 없으면 최소 여백 없음');
    T::same('#123456', $bg['vars']['accent'], '배경 변수 그대로');
});

T::case('폭 — CSS: 세 폭·여백·스크롤바 변수·안쪽 폭 규칙이 빌더 CSS 원본과 빌드 결과에 있음', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $file) {
        $css = (string) file_get_contents($root.'/'.$file);
        $flat = preg_replace('/\s+/', ' ', $css);
        foreach ([
            '.gbuilder-w-content', '.gbuilder-w-outer', '.gbuilder-w-full', '.gbuilder-w-desk', '.gbuilder-in-outer', '.gbuilder-in-content', '.gbuilder-in-full', '.gbuilder-in-pad',
            'var(--gbuilder-sbw, 0px)', '896px', '1216px', '--gbuilder-gut: 2rem', '--gbuilder-gut: 4rem',
        ] as $needle) {
            T::true(str_contains($flat, $needle), $file.' — '.$needle);
        }
        T::true(str_contains($flat, 'margin-inline: calc((100% - var(--gbuilder-w)) / 2)'), $file.' — 부모 가운데 기준으로 꺼냄');
    }
});

T::case('폭 — 빌드 CSS: 폭 규칙은 층(@layer) 밖(같은 칸 유틸리티보다 앞섬), 인쇄 때 스크롤바 변수 0', function (): void {
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    foreach (['.gbuilder-w {', '.gbuilder-w-desk {', '.gbuilder-in {', '.gbuilder-in-pad {'] as $sel) {
        $at = strpos($css, $sel);
        T::true($at !== false, '빌드 CSS 에 있음: '.$sel);
        $before = substr($css, 0, (int) $at);
        T::same(0, substr_count($before, '{') - substr_count($before, '}'), '중괄호 깊이 0(층·미디어 밖): '.$sel);
    }
    $flat = preg_replace('/\s+/', ' ', $css);
    T::true(str_contains($flat, '@media print { :root { --gbuilder-sbw: 0px !important; } }'), '인쇄: 화면에서 잰 스크롤바 폭을 쓰지 않음');
});

T::case('폭 — 스크롤바 보정 JS: 문서 루트 변수 하나, 창·문서 크기 바뀔 때만 다시 계산, 요청 없음', function (): void {
    $js = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/main.js');
    foreach (["'--gbuilder-sbw'", 'window.innerWidth - root.clientWidth', 'ResizeObserver', "addEventListener('resize'"] as $needle) {
        T::true(str_contains($js, $needle), 'main.js — '.$needle);
    }
    foreach (['fetch(', 'XMLHttpRequest', 'import(', 'createElement(\'script'] as $bad) {
        T::same(false, str_contains($js, $bad), 'main.js 요청 없음 — '.$bad);
    }
    $dist = (string) file_get_contents(dirname(__DIR__, 2).'/dist/js/plugin.iife.js');
    T::true(str_contains($dist, "'--gbuilder-sbw'"), '빌드 결과에도');
});

T::case('폭 — 화면 데이터 캐시 키에 폭 체계 판(업데이트 직후 옛 화면 데이터를 쓰지 않음)', function (): void {
    T::same('gbuilder:page:home:w2:rev:3', (new PageCache)->dataKey('home', 3), '데이터 키');
    T::same('gbuilder:page:home:current', (new PageCache)->pointerKey('home'), '포인터 키는 그대로');
});

T::case('격자 블록 열 — 섹션 실제 너비(컨테이너) 기준으로 줄어듦, 모바일 선택은 그대로', function (): void {
    $g = new GridBlock;
    $v4 = $g->view(['items' => [['title' => 'a']], 'cols' => '4', 'cols_mobile' => '2']);
    T::true(str_contains($v4['wrap_class'], 'gbuilder:@container'), '블록 칸이 컨테이너');
    T::same('gbuilder:grid gbuilder:gap-6 gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3 gbuilder:@3xl:grid-cols-4', $v4['grid_class'], '4열: 384px·576px·768px 에서 2·3·4열');
    T::same('gbuilder:grid gbuilder:gap-6 gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3', $g->view(['items' => [['title' => 'a']], 'cols' => '3'])['grid_class'], '3열');
    T::same('gbuilder:grid gbuilder:gap-6 gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2', $g->view(['items' => [['title' => 'a']], 'cols' => '2'])['grid_class'], '2열');
    T::same('gbuilder:grid gbuilder:gap-4 gbuilder:grid-cols-2', $v4['grid_mobile_class'], '모바일은 고른 열 그대로');
});
