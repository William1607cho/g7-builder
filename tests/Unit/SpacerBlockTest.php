<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;

/*
 * 1d-1 명령서 4-5 — 간격·구분선 블록.
 */

T::case('4-5 간격·구분선 — 스키마(높이 5단계 데스크톱·모바일, 선 없음·실선·점선, 굵기 1~2, 톤, 폭)', function (): void {
    T::true(BlockRegistry::defaults()->has('spacer'), '등록부에 spacer');
    $b = g7b_one_block(['type' => 'spacer', 'props' => []]);
    T::same(['height' => 'md', 'height_mobile' => 'sm', 'line' => 'none', 'thickness' => '1', 'tone' => 'gray', 'line_width' => 'full'], $b['props'], '기본값');
    $bad = g7b_one_block(['type' => 'spacer', 'props' => ['height' => 'xxl', 'line' => 'double', 'thickness' => 3, 'tone' => 'red', 'line_width' => '75%']]);
    T::same(['md', 'none', '1', 'gray', 'full'], [$bad['props']['height'], $bad['props']['line'], $bad['props']['thickness'], $bad['props']['tone'], $bad['props']['line_width']], '목록 밖 값 → 기본값');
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
