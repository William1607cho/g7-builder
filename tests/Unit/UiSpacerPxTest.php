<?php

use Plugins\G7\Builder\Schema\Blocks\SpacerBlock;
use Plugins\G7\Builder\Schema\FieldSanitizer;

/*
 * Spacer: pixel height 0–240 (CSS variable, desktop and mobile alike) and line none/solid/dotted/dashed. The pixel
 * field is optional: blocks saved with height steps keep their exact screen data; the admin shows the step as pixels
 * (xs 8 · sm 24 · md 48 · lg 80 · xl 128 — the same heights as the step classes h-2·h-6·h-12·h-20·h-32).
 */

function g7b_sp_view(array $props): array
{
    $b = new SpacerBlock;

    return $b->view(FieldSanitizer::sanitizeAll($b->fields(), $props));
}

T::case('높이 px — 선택 칸(옛 블록 그대로), 0~240 정수만, 밖 값은 기본값', function (): void {
    $b = new SpacerBlock;
    T::same(false, array_key_exists('height_px', FieldSanitizer::sanitizeAll($b->fields(), ['height' => 'lg'])), '안 주면 칸 없음');
    foreach ([0 => 0, 240 => 240, '120' => 120, 241 => 48, -1 => 48, '12.5' => 48, 'abc' => 48] as $in => $out) {
        T::same($out, FieldSanitizer::sanitizeAll($b->fields(), ['height_px' => $in])['height_px'], '입력 '.var_export($in, true));
    }
});

T::case('화면 — px 없으면 옛 단계 클래스 그대로(바이트), 있으면 변수 한 높이(모바일도)', function (): void {
    foreach (SpacerBlock::HEIGHTS as $h) {
        $old = g7b_sp_view(['height' => $h, 'height_mobile' => 'xs', 'line' => 'solid']);
        T::same(false, array_key_exists('sp', $old), $h.' — 변수 없음');
        T::same(json_encode((new SpacerBlock)->view(['height' => $h, 'height_mobile' => 'xs', 'line' => 'solid'])), json_encode($old), $h.' — 정제 전후 같은 바이트');
    }
    $v = g7b_sp_view(['height' => 'xl', 'height_px' => 36]);
    T::same(['36px', true], [$v['sp'], $v['space_class'] === $v['space_mobile_class']], '변수·모바일 같은 높이');
    T::true(str_contains($v['space_class'], 'var(--gbuilder-sp,3rem)'), '봇(변수 없음)은 3rem');
    T::same('0px', g7b_sp_view(['height_px' => 0])['sp'], '0px 허용');
    T::same(false, array_key_exists('sp', (new SpacerBlock)->view(['height_px' => 500])), '출력 때도 범위 밖은 무시');
});

T::case('단계 → px 대응(관리자 숫자 칸이 보여 주는 값) = 단계 클래스 높이', function (): void {
    T::same(['xs' => 8, 'sm' => 24, 'md' => 48, 'lg' => 80, 'xl' => 128], SpacerBlock::HEIGHT_PX, '대응 표');
    T::true(str_contains((string) ((new SpacerBlock)->fields()['height_px']['fallback'] ?? ''), '{xs: 8, sm: 24, md: 48, lg: 80, xl: 128}'), '관리자 대체 식이 같은 표');
});

T::case('선 종류 — 없음·실선·점선·파선(점선 새로), 색·굵기는 기존 칸', function (): void {
    T::same(['none', 'solid', 'dotted', 'dashed'], SpacerBlock::LINES, '선택지');
    $map = ['solid' => 'gbuilder:border-solid', 'dotted' => 'gbuilder:border-dotted', 'dashed' => 'gbuilder:border-dashed'];
    foreach ($map as $line => $class) {
        T::true(str_contains(g7b_sp_view(['line' => $line])['line_class'], $class), $line.' → '.$class);
    }
    T::same(false, g7b_sp_view(['line' => 'none'])['has_line'], '없음');
    T::same(false, g7b_sp_view(['line' => 'double'])['has_line'], '밖 값 → 없음');
});

T::case('관리자 — 숫자 칸만(옛 단계 선택 숨김), 비면 단계를 px 로, 입력은 0~240 정수로 맞춤', function (): void {
    $l = g7b_ts_layout();
    $px = g7b_ts_node($l, 'gbuilder-admin-f-spacer-height_px')[0] ?? [];
    T::same(['number', 0, 240, 1], [$px['props']['type'] ?? null, $px['props']['min'] ?? null, $px['props']['max'] ?? null, $px['props']['step'] ?? null], '숫자 0~240');
    T::true(str_contains((string) ($px['props']['value'] ?? ''), "[blk.props?.height ?? 'md']"), '저장 전에는 단계를 px 로');
    T::true(str_contains((string) json_encode($px['actions'] ?? []), 'Math.max(0, Math.min(240, Math.round('), '0~240 정수로 맞춤');
    T::true(str_contains((string) json_encode($px['actions'] ?? [], JSON_UNESCAPED_SLASHES), "(\$event.target.value === '' ? blk.props?.height_px :"), '칸을 비우는 동안은 값 그대로(0 으로 저장하지 않음)');
    T::same([[], []], [g7b_ts_node($l, 'gbuilder-admin-f-spacer-height'), g7b_ts_node($l, 'gbuilder-admin-f-spacer-height_mobile')], '옛 단계 선택 없음');
});
