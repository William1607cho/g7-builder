<?php

use Plugins\G7\Builder\Data\Blocks\PopularData;
use Plugins\G7\Builder\Data\PostLists;
use Plugins\G7\Builder\Schema\BlockRegistry;

T::case('인기글 — 스키마 정제(기간·개수·게시판)', function (): void {
    T::true(BlockRegistry::defaults()->has('popular'), '등록부에 popular');
    $b = g7b_one_block(['type' => 'popular', 'props' => ['period' => 'decade', 'limit' => 99, 'icon' => 'fire']]);
    T::same('week', $b['props']['period'], '기간 밖 → 기본 week');
    T::same(10, $b['props']['limit'], '개수 범위 밖 → 기본 10');
    T::same('fire', $b['props']['icon'], '기본 아이콘 fire');
    T::same(['title', 'icon', 'boards', 'limit', 'period'], array_keys($b['props']), '칸 순서');
    T::same('year', g7b_one_block(['type' => 'popular', 'props' => ['period' => 'year']])['props']['period'], '기간 year 유지');
});

T::case('인기글 — 고른 게시판 글만·부족 허용·기간 탭 3개', function (): void {
    $pool = [
        ['id' => 1, 'board_slug' => 'free', 'board_name' => '', 'title' => 'a'],
        ['id' => 2, 'board_slug' => 'notice', 'board_name' => '공지', 'title' => 'b'],
        ['id' => 3, 'board_slug' => 'free', 'board_name' => '자유', 'title' => 'c', 'author' => 'x'],
        ['id' => 4, 'board_slug' => 'wiki', 'board_name' => '위키', 'title' => 'd'],
    ];
    $week = PostLists::keepBoards($pool, ['free', 'wiki'], 10);
    T::same([1, 3, 4], array_column($week, 'id'), '고른 게시판만(원래 순서), 개수보다 적어도 그대로');
    T::same([1], array_column(PostLists::keepBoards($pool, ['free'], 1), 'id'), '개수로 자름');

    $out = PopularData::assemble(['week' => $week, 'month' => [], 'year' => []], 'month', [1 => '잡담', 4 => '문서'], ['free' => '자유'], ['wiki'],
        static fn (string $p): string => 'L-'.$p);
    T::same('month', $out['period'], '처음 탭');
    T::same(['week', 'month', 'year'], array_column($out['periods'], 'key'), '탭 3개 순서');
    T::same([false, true, false], array_column($out['periods'], 'active'), '처음 탭 표시');
    T::same('L-week', $out['periods'][0]['label'], '탭 이름(번역)');
    $items = $out['periods'][0]['items'];
    T::same('자유', $items[0]['board_name'], '빈 게시판 이름을 열람 가능 목록에서 채움');
    T::same('잡담', $items[0]['category'], '분류 붙임');
    T::same(null, $items[2]['category'], '위키 게시판은 분류 뺌');
    T::same(PopularData::ITEM_KEYS, array_keys($items[1]), '작성자 등 그 밖 칸 없음');
    T::same([], $out['periods'][1]['items'], '빈 기간');
});
