<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Blocks\ButtonItems;
use Plugins\G7\Builder\Schema\Contrast;

/*
 * Buttons block (a group of 1–3 buttons). The items are the same ButtonItems as the hero's.
 */

T::case('4-5 버튼 — 스키마(1~3개, 글자 40자·일반 텍스트, 링크 검사기, 모양·크기·아이콘)', function (): void {
    T::true(BlockRegistry::defaults()->has('button'), '등록부에 button');
    $b = g7b_one_block(['type' => 'button', 'props' => []]);
    T::same(1, count($b['props']['buttons']), '하한 1 — 기본 버튼 1개');
    T::same(['label' => '', 'href' => '', 'new_tab' => false, 'style' => 'fill', 'size' => 'md', 'icon' => '', 'icon_pos' => 'before'], $b['props']['buttons'][0], '항목 기본값');
    T::same(['left', true], [$b['props']['align'], $b['props']['stack_mobile']], '정렬 왼쪽·모바일 쌓기 기본');
    $four = array_fill(0, 4, ['label' => 'a', 'href' => '/a']);
    T::same(3, count(g7b_one_block(['type' => 'button', 'props' => ['buttons' => $four]])['props']['buttons']), '상한 3');
    $x = g7b_one_block(['type' => 'button', 'props' => ['buttons' => [[
        'label' => '<b>바로가기</b>'.str_repeat('가', 50), 'href' => 'javascript:alert(1)', 'style' => 'neon', 'size' => 'xl', 'icon' => 'no-such', 'icon_pos' => 'top', 'new_tab' => 'yes',
    ]]]]);
    $it = $x['props']['buttons'][0];
    T::same(40, mb_strlen($it['label']), '글자 40자로 자름');
    T::same(false, str_contains($it['label'], '<b>'), '태그 지움');
    T::same('', $it['href'], '위험 주소 → 빈 값');
    T::same(['fill', 'md', '', 'before', false], [$it['style'], $it['size'], $it['icon'], $it['icon_pos'], $it['new_tab']], '목록 밖 값 → 기본');
});

T::case('4-5 버튼 — 화면 데이터(빈 링크·빈 글자는 그리지 않음, 새 창 rel, 이중 검사)', function (): void {
    $blk = BlockRegistry::defaults()->get('button');
    $v = $blk->view(['buttons' => [
        ['label' => '가입', 'href' => '/join', 'new_tab' => false, 'style' => 'fill', 'size' => 'lg', 'icon' => 'user', 'icon_pos' => 'after'],
        ['label' => '외부', 'href' => 'https://example.com', 'new_tab' => true, 'style' => 'outline', 'size' => 'sm', 'icon' => '', 'icon_pos' => 'before'],
        ['label' => '빈 링크', 'href' => '', 'style' => 'fill'],
        ['label' => '', 'href' => '/x', 'style' => 'fill'],
        ['label' => '저장 뒤 바뀐 위험 값', 'href' => 'javascript:alert(1)', 'style' => 'fill'],
    ], 'align' => 'center', 'stack_mobile' => true]);
    T::same(['/join', 'https://example.com'], array_column($v['buttons'], 'href'), '그릴 버튼만(이중 검사로 위험 값도 뺌)');
    T::same(true, $v['has_buttons'], '그릴 버튼 있음');
    T::same(['_self', ''], [$v['buttons'][0]['target'], $v['buttons'][0]['rel']], '같은 창');
    T::same(['_blank', 'noopener noreferrer'], [$v['buttons'][1]['target'], $v['buttons'][1]['rel']], '새 창이면 rel="noopener noreferrer"');
    T::same([false, true], [$v['buttons'][0]['icon_before'], $v['buttons'][0]['icon_after']], '아이콘 뒤');
    T::same([false, false], [$v['buttons'][1]['icon_before'], $v['buttons'][1]['icon_after']], '아이콘 없음');
    T::true(str_contains($v['buttons'][0]['cls'], 'gbuilder:px-6') && str_contains($v['buttons'][0]['cls'], 'var(--color-primary-700'), '크게·채움(강조색)');
    T::true(str_contains($v['buttons'][1]['cls'], 'gbuilder:border-[color:var(--color-primary-700'), '외곽선');
    T::true(str_contains($v['group_class'], 'gbuilder:justify-center'), '가운데 정렬');
    T::true(str_contains($v['group_mobile_class'], 'gbuilder:flex-col'), '모바일 세로 쌓기');
    $row = $blk->view(['buttons' => [['label' => 'a', 'href' => '/a']], 'stack_mobile' => false]);
    T::same($row['group_class'], $row['group_mobile_class'], '쌓기 끄면 모바일도 가로');
    T::same(false, $blk->view(['buttons' => [['label' => 'a', 'href' => '']]])['has_buttons'], '그릴 버튼 없음 → 블록이 아무것도 그리지 않음');
});

T::case('4-5 버튼 — 배경 있는 섹션 위 톤(흰·검정), 폭 접두 0', function (): void {
    $dark = ButtonItems::view([['label' => 'a', 'href' => '/a', 'style' => 'fill'], ['label' => 'b', 'href' => '/b', 'style' => 'outline']], Contrast::ON_DARK);
    T::true(str_contains($dark[0]['cls'], 'gbuilder:bg-white') && str_contains($dark[0]['cls'], 'gbuilder:text-gray-900'), '어두운 배경: 흰 채움 + 검은 글자');
    T::true(str_contains($dark[1]['cls'], 'gbuilder:text-white'), '어두운 배경: 흰 외곽선');
    $light = ButtonItems::view([['label' => 'a', 'href' => '/a', 'style' => 'text']], Contrast::ON_LIGHT);
    T::true(str_contains($light[0]['cls'], 'gbuilder:text-black'), '밝은 배경: 검은 글자(1d-2 순수 검정)');
    $all = implode(' ', array_column(ButtonItems::view([['label' => 'a', 'href' => '/a', 'size' => 'lg']], null), 'cls'));
    T::same(0, preg_match('/(?:^|\s)gbuilder:(?:sm|md|lg|xl|2xl):/', $all), '폭 접두 0');
});
