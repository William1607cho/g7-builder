<?php

use G7BuilderDev\AdminLayoutChecks;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Support\LayoutSketch;

/*
 * Layout sketch: sections → bands, columns → spans on 12, blocks → rows with one of six shapes (+ empty column);
 * capped (`more`); nothing but structure. Admin layout: one flat iteration, CSS variables only in `style`,
 * dashed frame while empty, used on template boxes and preset cards.
 */

T::case('약식 그림 — 섹션 띠·열 폭(12칸)·블록 줄·모양 6가지', function (): void {
    $k = LayoutSketch::KINDS;
    $s = LayoutSketch::of(['sections' => [
        ['columns' => [['width' => 2, 'blocks' => [['type' => 'recent'], ['type' => 'button']]], ['width' => 1, 'blocks' => [['type' => 'image']]]]],
        ['columns' => [['width' => 1, 'blocks' => []]]],
        ['columns' => [['width' => 1, 'blocks' => [['type' => 'gallery']]], ['width' => 1, 'blocks' => [['type' => 'html']]], ['width' => 1, 'blocks' => [['type' => 'spacer']]], ['width' => 1, 'blocks' => [['type' => 'nope']]]]],
    ]]);
    T::same(4, $s['rows'], '줄 = 2 + 1 + 1');
    T::same([
        ['r' => 1, 'c' => 1, 's' => 8, 'k' => $k['list']], ['r' => 2, 'c' => 1, 's' => 8, 'k' => $k['button']], ['r' => 1, 'c' => 9, 's' => 4, 'k' => $k['picture']],
        ['r' => 3, 'c' => 1, 's' => 12, 'k' => $k['empty']],
        ['r' => 4, 'c' => 1, 's' => 3, 'k' => $k['cards']], ['r' => 4, 'c' => 4, 's' => 3, 'k' => $k['text']], ['r' => 4, 'c' => 7, 's' => 3, 'k' => $k['space']], ['r' => 4, 'c' => 10, 's' => 3, 'k' => $k['text']],
    ], $s['cells'], '칸 목록(모르는 종류 = 글)');
    T::same(false, $s['more'], '자르지 않음');
});

T::case('약식 그림 — 폭 합 12·마지막 열 1칸 이상, 상한(섹션 6·열마다 3줄), 깨진 입력, 빈 구성', function (): void {
    foreach ([[1], [1, 1], [1, 1, 1], [4, 4, 4, 1], [1, 4, 4, 4], [3, 1], [1, 2, 3, 4]] as $w) {
        $spans = LayoutSketch::spans($w);
        T::true(array_sum($spans) === 12 && min($spans) >= 1, '폭 '.json_encode($w).' → '.json_encode($spans));
    }
    $many = ['sections' => array_fill(0, 9, ['columns' => [['width' => 1, 'blocks' => array_fill(0, 5, ['type' => 'text'])]]])];
    $s = LayoutSketch::of($many);
    T::same([18, 18, true], [$s['rows'], count($s['cells']), $s['more']], '6 섹션 × 3 줄, 자름 표시');
    foreach ([null, 'x', ['sections' => 'x'], ['sections' => [['columns' => 'x'], 'x', ['columns' => [['blocks' => 'x']]]]]] as $bad) {
        T::true(is_array(LayoutSketch::of($bad)['cells']), '깨진 입력도 그림: '.json_encode($bad));
    }
    T::same(['rows' => 1, 'cells' => [], 'more' => false], LayoutSketch::of(['sections' => []]), '빈 구성 = 칸 없음(점선 빈 틀)');
    foreach (PresetRegistry::IDS as $id) {
        T::true(LayoutSketch::of((new PresetRegistry(dirname(__DIR__, 2)))->get($id)['page'] ?? null)['cells'] !== [], '기본 프리셋 그림: '.$id);
    }
});

T::case('관리자 화면 — 템플릿 박스·프리셋 카드에 같은 그림, 한 번 반복, style 은 CSS 변수만', function (): void {
    $l = g7b_ts_layout();
    foreach (['gbuilder-admin-box-thumb-{{b.key}}' => 'b.sketch', 'gbuilder-admin-preset-sketch-{{pc.slot}}' => 'pc.sketch'] as $id => $var) {
        $frame = g7b_ts_node($l, $id)[0] ?? [];
        $grid = $frame['children'][0] ?? [];
        $cell = $grid['children'][0] ?? [];
        T::true(str_contains((string) ($frame['props']['className'] ?? ''), 'gbuilder:border-dashed'), $id.' 빈 틀은 점선');
        T::same('{{(('.$var.'?.cells?.length ?? 0) > 0)}}', $grid['if'] ?? null, $id.' 칸이 있을 때만 격자');
        T::same(['source' => '{{'.$var.'?.cells ?? []}}', 'item_var' => 'sk'], $cell['iteration'] ?? null, $id.' 평평한 반복 한 번');
        T::same(['--gbuilder-sk-r' => '{{sk.r}}', '--gbuilder-sk-c' => '{{sk.c}}', '--gbuilder-sk-s' => '{{sk.s}}'], $cell['props']['style'] ?? null, $id.' 칸 style = 변수 셋');
        T::true(AdminLayoutChecks::cssVarsOnly($grid['props']['style'] ?? null) && AdminLayoutChecks::cssVarsOnly($cell['props']['style'] ?? null), $id.' CSS 변수만');
        foreach (LayoutSketch::KINDS as $kind => $code) {
            T::true(str_contains((string) ($cell['props']['className'] ?? ''), 'sk.k === '.$code.' ?'), $id.' 모양 '.$kind);
        }
    }
    // every style object in the admin layout is a sketch variable set (nothing else carries style)
    $styles = [];
    $walk = static function (mixed $n) use (&$walk, &$styles): void {
        if (is_array($n)) {
            if (isset($n['props']['style'])) {
                $styles[] = $n['props']['style'];
            }
            foreach ($n as $v) {
                $walk($v);
            }
        }
    };
    $walk($l);
    T::same(4, count($styles), 'style 은 약식 그림 둘(격자·칸) × 두 곳뿐');
    foreach ($styles as $st) {
        T::true(AdminLayoutChecks::cssVarsOnly($st), 'style = 약식 그림 변수만: '.json_encode($st));
    }
    foreach ([['color' => 'red'], ['--gbuilder-x' => 'red'], ['--other' => '{{a}}'], [], ['--gbuilder-x' => '{{a}}'], ['--gbuilder-sk-r' => "{{'url(x)'}}"], ['--gbuilder-sk-r' => '{{a}}', 'top' => '{{b}}']] as $bad) {
        T::same(false, AdminLayoutChecks::cssVarsOnly($bad), '거부: '.json_encode($bad));
    }
});
