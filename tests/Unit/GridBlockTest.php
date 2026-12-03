<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;

/*
 * 1d-1 명령서 4-5 — 기능 소개 격자.
 */

T::case('4-5 격자 — 스키마(항목 1~12, 제목 40자·설명 200자, 링크 검사기, 열 수 2~4 / 1~2, 카드·평면)', function (): void {
    T::true(BlockRegistry::defaults()->has('grid'), '등록부에 grid');
    $b = g7b_one_block(['type' => 'grid', 'props' => []]);
    T::same(3, count($b['props']['items']), '기본 항목 3개');
    T::same(['3', '1', 'card'], [$b['props']['cols'], $b['props']['cols_mobile'], $b['props']['style']], '기본 열 3·모바일 1·카드');
    T::same(1, count(g7b_one_block(['type' => 'grid', 'props' => ['items' => []]])['props']['items']), '빈 목록 → 하한 1');
    T::same(12, count(g7b_one_block(['type' => 'grid', 'props' => ['items' => array_fill(0, 20, ['title' => 't'])]])['props']['items']), '상한 12');
    $x = g7b_one_block(['type' => 'grid', 'props' => ['items' => [[
        'icon' => 'nope', 'title' => '<script>x</script>'.str_repeat('가', 50), 'body' => str_repeat('나', 250), 'href' => 'JaVaScRiPt:alert(1)',
    ]], 'cols' => '5', 'cols_mobile' => '3', 'style' => 'glass']]);
    $it = $x['props']['items'][0];
    T::same(['', 40, 200, ''], [$it['icon'], mb_strlen($it['title']), mb_strlen($it['body']), $it['href']], '아이콘 목록 밖·제목 40·설명 200·위험 링크 빈 값');
    T::same(false, str_contains($it['title'], '<script'), '태그 지움');
    T::same(['3', '1', 'card'], [$x['props']['cols'], $x['props']['cols_mobile'], $x['props']['style']], '목록 밖 값 → 기본');
});

T::case('4-5 격자 — 화면 데이터(빈 항목 뺌, 열 클래스, 링크는 제목에, 이중 검사, 톤)', function (): void {
    $blk = BlockRegistry::defaults()->get('grid');
    $v = $blk->view(['items' => [
        ['icon' => 'bolt', 'title' => '빠름', 'body' => "설명\n둘째 줄", 'href' => '/a'],
        ['icon' => '', 'title' => '', 'body' => ''],
        ['icon' => '', 'title' => '', 'body' => '설명만', 'href' => '/b'],
        ['icon' => '', 'title' => '위험', 'body' => '', 'href' => 'data:text/html,x'],
    ], 'cols' => '4', 'cols_mobile' => '2', 'style' => 'card']);
    T::same(3, count($v['items']), '제목·설명 모두 빈 항목 뺌');
    T::same([true, '/a', true], [$v['items'][0]['has_link'], $v['items'][0]['href'], $v['items'][0]['has_icon']], '링크·아이콘');
    T::same(false, $v['items'][1]['has_link'], '제목이 없으면 링크 안 그림');
    T::same(['', false], [$v['items'][2]['href'], $v['items'][2]['has_link']], '위험 링크는 출력 때도 뺌');
    T::true(str_contains($v['grid_class'], 'gbuilder:@3xl:grid-cols-4') && str_contains($v['grid_mobile_class'], 'gbuilder:grid-cols-2'), '열 수 데스크톱 4(블록 너비 768px 이상)·모바일 2');
    T::true(str_contains($v['card_class'], 'gbuilder:rounded-xl') && str_contains($v['card_class'], 'gbuilder:border'), '카드 모양');
    T::true(str_contains($v['icon_class'], 'var(--color-primary-600'), '아이콘 강조 톤');
    $flat = $blk->view(['items' => [['title' => 't']], 'style' => 'flat'], Contrast::ON_DARK);
    T::same(false, str_contains($flat['card_class'], 'gbuilder:border'), '평면 — 테두리 없음');
    T::true(str_contains($flat['title_class'], 'gbuilder:text-white') && str_contains($flat['icon_class'], 'gbuilder:text-white'), '평면 + 어두운 배경 섹션 → 흰 톤');
    $cardOnTone = $blk->view(['items' => [['title' => 't']], 'style' => 'card'], Contrast::ON_DARK);
    T::true(str_contains($cardOnTone['title_class'], 'gbuilder:text-gray-900'), '카드는 카드 배경이 있어 톤을 바꾸지 않음');
    T::same(false, $blk->view(['items' => [['title' => '', 'body' => '']]])['has_items'], '그릴 항목 없음');
    T::same(0, preg_match('/(?:^|\s)gbuilder:(?:sm|md|lg|xl|2xl):/', $v['grid_class'].' '.$v['grid_mobile_class']), '폭 접두 0');
});
