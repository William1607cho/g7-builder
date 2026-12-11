<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;

/*
 * Spacer and divider block.
 */

T::case('spacer: the fields a new block gets (no height step), and values off the lists read as the defaults', function (): void {
    T::true(BlockRegistry::defaults()->has('spacer'), '등록부에 spacer');
    $b = g7b_one_block(['type' => 'spacer', 'props' => []]);
    // the height steps are optional now — a block without them does not get them (view() reads md / sm)
    T::same(['line' => 'none', 'thickness' => '1', 'tone' => 'gray', 'line_width' => 'full'], $b['props'], '기본값(높이 단계 칸은 선택 — 없으면 더하지 않음)');
    $bad = g7b_one_block(['type' => 'spacer', 'props' => ['height' => 'xxl', 'line' => 'double', 'thickness' => 3, 'tone' => 'red', 'line_width' => '75%']]);
    T::same(['md', 'none', '1', 'gray', 'full'], [$bad['props']['height'], $bad['props']['line'], $bad['props']['thickness'], $bad['props']['tone'], $bad['props']['line_width']], '목록 밖 값 → 기본값');
});

T::case('old spacer data: stored height steps are kept and drawn as before, a new block has none', function (): void {
    $blk = BlockRegistry::defaults()->get('spacer');
    // 0.7.x–0.9.x shape: steps only
    $old = ['height' => 'lg', 'height_mobile' => 'xs', 'line' => 'solid', 'thickness' => '1', 'tone' => 'gray', 'line_width' => 'full'];
    $kept = g7b_one_block(['type' => 'spacer', 'props' => $old]);
    T::same($old, $kept['props'], 'steps-only block: stored form kept');
    T::same($blk->view($old), $blk->view($kept['props']), 'steps-only block: same screen data');
    T::true(str_contains($blk->view($kept['props'])['space_class'], 'gbuilder:h-20'), 'desktop lg step class');
    // 0.10.x–0.11.0 shape: pixel height with the steps the admin form used to add
    $mixed = ['height_px' => 32, 'height' => 'md', 'height_mobile' => 'sm', 'line' => 'none', 'thickness' => '1', 'tone' => 'gray', 'line_width' => 'full'];
    $kept2 = g7b_one_block(['type' => 'spacer', 'props' => $mixed]);
    T::same($mixed, $kept2['props'], 'pixel + steps block: stored form kept');
    T::same('32px', $blk->view($kept2['props'])['sp'] ?? null, 'pixel height drawn');
    // a block made by the admin form from now on: pixels only
    $new = ['height_px' => 48, 'line' => 'none', 'thickness' => '1', 'tone' => 'gray', 'line_width' => 'full'];
    $saved = g7b_one_block(['type' => 'spacer', 'props' => $new]);
    T::same($new, $saved['props'], 'new block: no step fields added');
    $was = $blk->view($new + ['height' => 'md', 'height_mobile' => 'sm']);
    T::same($was, $blk->view($saved['props']), 'new block: the same screen data as a 0.11.0 new block (which also carried md / sm)');
    // the admin form's new spacer literal
    $layout = (string) file_get_contents(dirname(__DIR__, 2).'/resources/layouts/admin/builder_page.json');
    T::true(str_contains($layout, "type: 'spacer', props: {height_px: 48, line: \\\"none\\\""), 'admin new spacer: pixel height first, no step fields');
    T::same(0, substr_count($layout, 'height_mobile: \"sm\"'), 'admin new spacer: no height_mobile step');
});

T::case('4-5 간격·구분선 — 화면 데이터(높이 클래스·모바일·선 클래스)', function (): void {
    $blk = BlockRegistry::defaults()->get('spacer');
    $v = $blk->view(['height' => 'xl', 'height_mobile' => 'xs', 'line' => 'dashed', 'thickness' => '2', 'tone' => 'accent', 'line_width' => 'half']);
    T::true(str_contains($v['space_class'], 'gbuilder:h-32'), '데스크톱 아주 크게 h-32');
    T::true(str_contains($v['space_mobile_class'], 'gbuilder:h-2'), '모바일 아주 작게 h-2');
    T::same(true, $v['has_line'], '선 있음');
    foreach (['gbuilder:border-t-2', 'gbuilder:border-dashed', 'gbuilder:w-1/2', 'var(--color-primary-600'] as $c) {
        T::true(str_contains($v['line_class'], $c), '선 클래스 '.$c);
    }
    $none = $blk->view(['line' => 'none']);
    T::same(false, $none['has_line'], '선 없음');
    $solid = $blk->view(['line' => 'solid']);
    T::true(str_contains($solid['line_class'], 'gbuilder:border-t ') && str_contains($solid['line_class'], 'gbuilder:border-solid'), '실선 1px');
    T::true(str_contains($blk->view(['line' => 'solid'], Contrast::ON_DARK)['line_class'], 'gbuilder:border-white/50'), '어두운 배경 섹션 위 회색 선 → 흰 반투명');
    T::true(str_contains($blk->view(['line' => 'solid', 'tone' => 'accent'], Contrast::ON_DARK)['line_class'], 'var(--color-primary-600'), '강조 톤은 그대로');
    T::same(0, preg_match('/(?:^|\s)(?:sm|md|lg|xl|2xl):/', $v['space_class'].' '.$v['space_mobile_class'].' '.$v['line_class']), '폭 접두 0(반응형은 엔진 responsive)');
});
