<?php

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SectionSettings;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * Block card border (section settings): optional fields (not added to older layouts), allowed values only, drawn
 * only with a colour — as CSS variables on the section and fixed classes with "no border" fallbacks on each block
 * card of that section (bots get no style objects, so no decoration); admin group under the background colour.
 */

function g7b_border_cfg(array $settings, array $other = []): array
{
    $doc = ['_meta' => ['version' => 1], 'sections' => [
        ['id' => 's1', 'settings' => $settings, 'columns' => [['id' => 'c1', 'blocks' => [
            ['id' => 'b1', 'type' => 'text', 'props' => ['title' => '가']],
            ['id' => 'b2', 'type' => 'recent', 'props' => []],
        ]]]],
        ['id' => 's2', 'settings' => $other, 'columns' => [['id' => 'c2', 'blocks' => [['id' => 'b3', 'type' => 'text', 'props' => ['title' => '나']]]]]],
    ]];

    return (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc)->config;
}

function g7b_border_view(array $config): array
{
    return (new PageViewBuilder(BlockRegistry::defaults()))->build($config, 1);
}

T::case('정제 — 테두리 칸은 주어질 때만 남음, 허용 값 밖은 기본값, 색은 #rrggbb 소문자', function (): void {
    $c = g7b_border_cfg([]);
    T::same(['background', 'padding', 'width', 'hide_mobile'], array_keys($c['sections'][0]['settings']), '안 주면 옛 칸 넷 그대로(저장 바이트 불변)');
    $c = g7b_border_cfg(['border_color' => '#AA00CC', 'border_width' => '4', 'border_style' => 'dashed', 'border_radius' => '16']);
    T::same(['#aa00cc', '4', 'dashed', '16'], [$c['sections'][0]['settings']['border_color'], $c['sections'][0]['settings']['border_width'], $c['sections'][0]['settings']['border_style'], $c['sections'][0]['settings']['border_radius']], '허용 값');
    $c = g7b_border_cfg(['border_color' => 'red', 'border_width' => '3', 'border_style' => 'double', 'border_radius' => '32']);
    T::same(['', '1', 'solid', '0'], [$c['sections'][0]['settings']['border_color'], $c['sections'][0]['settings']['border_width'], $c['sections'][0]['settings']['border_style'], $c['sections'][0]['settings']['border_radius']], '밖 값 → 기본값(저장 거부 아닌 정제)');
});

T::case('화면 — 색 없으면 테두리 없음(옛 출력과 같은 배열), 색 있으면 그 섹션 블록 카드만', function (): void {
    $plain = g7b_border_view(g7b_border_cfg([]));
    T::same($plain, g7b_border_view(g7b_border_cfg(['border_color' => '', 'border_width' => '4', 'border_style' => 'dotted', 'border_radius' => '8'])), '색 없음 = 칸이 없을 때와 같은 화면 데이터(굵기 등 값은 남아도)');
    $v = g7b_border_view(g7b_border_cfg(['border_color' => '#112233', 'border_width' => '2', 'border_style' => 'dotted', 'border_radius' => '8']));
    T::same(['cols' => '1', 'accent' => '', 'bc' => '#112233', 'bw' => '2px', 'br' => '8px'], $v['sections'][0]['vars'], '섹션 변수');
    foreach ($v['sections'][0]['cols'][0]['blocks'] as $i => $b) {
        T::same($plain['sections'][0]['cols'][0]['blocks'][$i]['wrap_class'].' '.SectionSettings::BORDER_BASE_CLASS.' gbuilder:border-dotted! '.SectionSettings::BORDER_RADIUS_CLASS, $b['wrap_class'], '블록 카드 '.$b['id'].' — 바깥 테두리 클래스만 덧붙임');
    }
    $none = g7b_border_view(g7b_border_cfg(['border_color' => '#112233', 'border_radius' => '0']));
    T::same(false, str_contains($none['sections'][0]['cols'][0]['blocks'][0]['wrap_class'], SectionSettings::BORDER_RADIUS_CLASS), '둥글기 없음 = 블록 제 모서리 그대로(덮지 않음)');
    T::same($plain['sections'][1], $v['sections'][1], '다른 섹션은 그대로');
    foreach (['var(--gbuilder-bw,0)', 'var(--gbuilder-bc,transparent)'] as $fallback) {
        T::true(str_contains(SectionSettings::BORDER_BASE_CLASS, $fallback), '봇(변수 없음)은 테두리 없음: '.$fallback);
    }
});

T::case('관리자 — 배경색 아래 「블록 테두리」 묶음, 색 없으면 굵기·선 종류·둥글기 흐림(값 유지)', function (): void {
    $l = g7b_ts_layout();
    $form = g7b_ts_node($l, 'gbuilder-admin-section-form')[0] ?? [];
    $ids = [];
    foreach ($form['children'] ?? [] as $child) {
        $json = (string) json_encode($child, JSON_UNESCAPED_UNICODE);
        $ids[] = preg_match('/gbuilder-admin-(f-section-[a-z_]+|section-border-group)/', $json, $m) === 1 ? $m[1] : '-';
    }
    T::same(['f-section-background', 'section-border-group', 'f-section-border_color', 'f-section-border_width', 'f-section-border_style', 'f-section-border_radius'], array_slice($ids, 0, 6), '차례');
    foreach (['border_width', 'border_style', 'border_radius'] as $name) {
        $sel = g7b_ts_node($l, 'gbuilder-admin-f-section-'.$name)[0] ?? [];
        T::true(str_contains((string) ($sel['props']['disabled'] ?? ''), '.settings?.border_color ?? \'\') === \'\''), $name.' — 색 없으면 흐림');
        T::same(false, str_contains((string) json_encode($sel['actions'] ?? []), 'border_color'), $name.' — 값은 지우지 않음');
    }
    T::same(null, g7b_ts_node($l, 'gbuilder-admin-f-section-padding')[0]['props']['disabled'] ?? null, '다른 칸은 그대로');
    T::true(str_contains((string) (g7b_ts_node($l, 'gbuilder-admin-section-border-group')[0]['props']['className'] ?? ''), 'gbuilder:col-span-full'), '묶음 제목은 한 줄 전체(배경색 아래)');
});
