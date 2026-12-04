<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * Number highlights — 1–6 items (number, prefix, suffix, label, icon) laid out like the feature grid.
 * The real number text is always in the page (screen readers, bots, reduced motion); a CSS-only counter on top of it
 * runs once on load as decoration and is hidden from assistive technology.
 */

/** @return array<string, mixed> view of the one block in a section with the given settings */
function g7b_stats_view(array $settings, array $props): array
{
    $doc = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => $settings, 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'stats', 'props' => $props]]]]],
    ]];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::true($r->ok, '정제 통과');

    return (new PageViewBuilder(BlockRegistry::defaults()))->build($r->config, 1, true)['sections'][0]['cols'][0]['blocks'][0] ?? [];
}

T::case('숫자 강조 — 스키마(항목 1~6, 숫자 0~999,999,999, 붙임 8자, 설명 80자, 열 2~4·모바일 1~2, 카드·평면, 움직임)', function (): void {
    T::true(BlockRegistry::defaults()->has('stats'), '등록부에 stats');
    $b = g7b_one_block(['type' => 'stats', 'props' => []]);
    T::same(3, count($b['props']['items']), '기본 항목 3개');
    T::same(['3', '2', 'flat', true], [$b['props']['cols'], $b['props']['cols_mobile'], $b['props']['style'], $b['props']['animate']], '기본 3열·모바일 2열·평면·움직임 켬');
    T::same(['value' => 0, 'prefix' => '', 'suffix' => '', 'label' => '', 'icon' => ''], $b['props']['items'][0], '항목 기본값');
    T::same(1, count(g7b_one_block(['type' => 'stats', 'props' => ['items' => []]])['props']['items']), '빈 목록 → 하한 1');
    T::same(6, count(g7b_one_block(['type' => 'stats', 'props' => ['items' => array_fill(0, 9, ['value' => 1])]])['props']['items']), '상한 6');
    $x = g7b_one_block(['type' => 'stats', 'props' => ['items' => [
        ['value' => 1000000000, 'prefix' => str_repeat('+', 12), 'suffix' => '<i>%</i>', 'label' => str_repeat('가', 90), 'icon' => 'nope'],
        ['value' => '1234', 'label' => 'a'],
        ['value' => -5],
        ['value' => 12.5],
    ], 'cols' => '6', 'cols_mobile' => '3', 'style' => 'glass', 'animate' => 'yes']]);
    $it = $x['props']['items'];
    T::same([0, 8, '%', 80, ''], [$it[0]['value'], mb_strlen($it[0]['prefix']), $it[0]['suffix'], mb_strlen($it[0]['label']), $it[0]['icon']], '범위 밖 숫자 → 0, 붙임 8, 태그 지움, 설명 80, 아이콘 목록 밖');
    T::same([1234, 0, 0], [$it[1]['value'], $it[2]['value'], $it[3]['value']], '숫자 문자열 받음, 음수·소수 → 0');
    T::same(['3', '2', 'flat', true], [$x['props']['cols'], $x['props']['cols_mobile'], $x['props']['style'], $x['props']['animate']], '목록 밖 → 기본');
    T::same(999999999, g7b_one_block(['type' => 'stats', 'props' => ['items' => [['value' => 999999999]]]])['props']['items'][0]['value'], '상한 값');
});

T::case('숫자 강조 — 화면 데이터(천 단위 구분 글자, 빈 항목 뺌, 열 클래스, 움직임 층)', function (): void {
    $blk = BlockRegistry::defaults()->get('stats');
    $v = $blk->view(['items' => [
        ['value' => 1234567, 'prefix' => '+', 'suffix' => '명', 'label' => '가입', 'icon' => 'users'],
        ['value' => 0, 'prefix' => '', 'suffix' => '', 'label' => '', 'icon' => ''],
        ['value' => 0, 'prefix' => '', 'suffix' => '%', 'label' => '', 'icon' => ''],
        ['value' => 42, 'label' => '설명만'],
    ], 'cols' => '4', 'cols_mobile' => '1', 'style' => 'card', 'animate' => true]);
    T::same(3, count($v['items']), '숫자 0·붙임·설명이 모두 빈 항목 뺌');
    $a = $v['items'][0];
    T::same(['1,234,567', '1234567', '+', '명', '가입', 'users'], [$a['num'], $a['n'], $a['prefix'], $a['suffix'], $a['label'], $a['icon']], '글자 숫자는 천 단위 구분, 움직임 목표는 숫자만');
    T::same([true, true, true, true], [$a['has_prefix'], $a['has_suffix'], $a['has_label'], $a['has_icon']], '있음 표식');
    T::same(['0', '%'], [$v['items'][1]['num'], $v['items'][1]['suffix']], '0% 는 그림');
    T::same(false, $v['items'][2]['has_icon'], '아이콘 없음');
    T::true(str_contains($v['grid_class'], 'gbuilder:@3xl:grid-cols-4') && str_contains($v['grid_mobile_class'], 'gbuilder:grid-cols-1'), '열 4·모바일 1(블록 너비 기준)');
    T::same(0, preg_match('/(?:^|\s)gbuilder:(?:sm|md|lg|xl|2xl):/', $v['grid_class'].' '.$v['grid_mobile_class']), '창 폭 접두 0');
    T::true(str_contains($v['card_class'], 'gbuilder:border') && str_contains($v['card_class'], 'gbuilder:p-5'), '카드 모양');
    T::same([true, false], [$v['is_card'], $blk->view(['items' => [['value' => 1]], 'style' => 'flat'])['is_card']], '카드 표식');
    T::same(true, $v['has_anim'], '움직임 켬');
    T::true(str_contains($v['real_class'], 'gbuilder-stat-real') && str_contains($v['deco_class'], 'gbuilder-stat-deco'), '실제 글자 층·장식 층 클래스');
    T::true(str_contains($v['value_class'], 'gbuilder:tabular-nums'), '숫자 폭 고정');
    $still = $blk->view(['items' => [['value' => 5, 'label' => 'x']], 'animate' => false]);
    T::same([false, ''], [$still['has_anim'], $still['real_class']], '움직임 끔 → 장식 층 없음·실제 글자 그대로');
    $flatDark = $blk->view(['items' => [['value' => 5, 'label' => 'x']], 'style' => 'flat'], Contrast::ON_DARK);
    T::true(str_contains($flatDark['value_class'], 'gbuilder:text-white') && str_contains($flatDark['label_class'], 'gbuilder:text-white'), '평면 + 어두운 섹션 → 흰 톤');
    $card = $blk->view(['items' => [['value' => 5, 'label' => 'x']], 'style' => 'card'], Contrast::ON_DARK);
    T::same(false, str_contains($card['value_class'], 'gbuilder:text-white'), '카드는 톤을 바꾸지 않음');
    T::same(false, $blk->view(['items' => [['value' => 0]]])['has_items'], '그릴 항목 없음');
});

T::case('숫자 강조 — 아이콘이 있는 항목과 없는 항목이 섞이면 없는 항목에 같은 크기 빈 자리(줄 맞춤)', function (): void {
    $blk = BlockRegistry::defaults()->get('stats');
    $mixed = $blk->view(['items' => [['value' => 1, 'label' => 'a', 'icon' => 'users'], ['value' => 2, 'label' => 'b', 'icon' => '']]]);
    T::same([false, true], [$mixed['items'][0]['icon_space'], $mixed['items'][1]['icon_space']], '없는 항목만 빈 자리');
    $none = $blk->view(['items' => [['value' => 1, 'label' => 'a'], ['value' => 2, 'label' => 'b']]]);
    T::same([false, false], array_column($none['items'], 'icon_space'), '모두 없으면 빈 자리 없음');
    T::true(str_contains($mixed['icon_space_class'], 'gbuilder:size-7'), '빈 자리는 아이콘과 같은 크기');
    $json = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/home.json');
    T::true(str_contains($json, '"if": "{{st.icon_space === true}}"'), '레이아웃 빈 자리 노드');
});

T::case('숫자 강조 — 전체 폭: 평면은 글자 옆 여백, 카드는 사각', function (): void {
    $flat = g7b_stats_view(['width' => 'full'], ['items' => [['value' => 1, 'label' => 'a']], 'style' => 'flat']);
    T::true(str_contains($flat['wrap_class'], 'gbuilder-fb'), '평면 → 옆 여백');
    $card = g7b_stats_view(['width' => 'full'], ['items' => [['value' => 1, 'label' => 'a']], 'style' => 'card']);
    T::same(false, str_contains($card['wrap_class'], 'gbuilder-fb'), '카드 → 옆 여백 없음');
    T::true(str_contains($card['card_class'], 'gbuilder-sq'), '카드 사각');
});

T::case('숫자 강조 — 방문자 레이아웃 노드(실제 글자 늘 그림, 장식 층 aria-hidden·변수만)', function (): void {
    $json = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/home.json'), true);
    $found = [];
    $walk = static function (mixed $v) use (&$walk, &$found): void {
        if (! is_array($v)) {
            return;
        }
        if (is_string($v['if'] ?? null) && str_contains($v['if'], "blk.type === 'stats'")) {
            $found[] = $v;
        }
        foreach ($v as $x) {
            $walk($x);
        }
    };
    $walk($json);
    T::same(1, count($found), 'stats 노드 1개(격자)');
    $item = $found[0]['children'][0] ?? [];
    T::same('st', $item['iteration']['item_var'] ?? null, '항목 반복');
    $value = null;
    foreach ($item['children'] ?? [] as $c) {
        if (($c['props']['className'] ?? '') === '{{blk.value_class}}') {
            $value = $c;
        }
    }
    T::true(is_array($value), '숫자 줄');
    $wrap = $value['children'][1] ?? [];
    T::same(['--gbuilder-to' => '{{st.n}}', '--gbuilder-on' => '{{blk.has_anim === true ? 1 : 0}}'], $wrap['props']['style'] ?? null, '움직임 변수는 숫자 감싸개 style 에만(봇에는 안 나감)');
    T::same('{{st.num}}', $wrap['children'][0]['text'] ?? null, '실제 숫자 글자');
    T::same(false, isset($wrap['children'][0]['if']), '실제 글자는 조건 없이 늘 그림');
    $deco = $wrap['children'][1] ?? [];
    T::same(['{{blk.has_anim === true}}', 'true', false], [$deco['if'] ?? null, $deco['props']['aria-hidden'] ?? null, isset($deco['props']['style'])], '장식 층(style 없음)');
});

T::case('숫자 강조 — CSS(@property 정수, 불러오면 한 번, 움직임 줄이기면 최종값만)', function (): void {
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/main.css');
    T::true(str_contains($css, '@property --gbuilder-cur') && str_contains($css, "syntax: '<integer>'"), '@property 정수');
    T::true(str_contains($css, '.gbuilder-stat-deco::after') && str_contains($css, 'counter(gbuilder-n)'), '장식 층은 CSS 카운터');
    T::same(1, preg_match('/@media \(prefers-reduced-motion: reduce\)\s*\{[^@]*\.gbuilder-stat-deco[^}]*display:\s*none/s', $css), '움직임 줄이기 → 장식 층 숨김');
    T::same(1, preg_match('/@media \(prefers-reduced-motion: reduce\)\s*\{[^@]*\.gbuilder-stat-real[^}]*animation:\s*none/s', $css), '움직임 줄이기 → 실제 글자 바로 보임');
    // style 이 빠지면(봇 화면) 움직임 길이 0 → 곧바로 끝 상태(실제 글자 보임·장식 층 투명), 장식 숫자 「0」이 남지 않음
    $flat = preg_replace('/\s+/', ' ', $css);
    T::true(str_contains($flat, '.gbuilder-stat-real { animation: gbuilder-stat-in calc(var(--gbuilder-on, 0) * 1.6s) linear both; }'), '실제 글자 움직임 길이는 변수(없으면 0초)');
    T::same(3, substr_count($flat, 'calc(var(--gbuilder-on, 0) * 1.6s) '), '실제 글자 1 + 장식 층 두 움직임 모두 변수 길이');
    T::same(0, preg_match('/gbuilder-stat-\w+[^}]*animation:[^;]*\b1\.6s/', preg_replace('/calc\(var\(--gbuilder-on, 0\) \* 1\.6s\)/', '', $flat)), '고정 길이 움직임 없음');
    $dist = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    T::true(str_contains($dist, 'gbuilder-stat-deco') && str_contains($dist, '--gbuilder-cur'), '빌드 CSS 에 들어감');
});
