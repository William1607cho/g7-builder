<?php

use Plugins\G7\Builder\Data\Blocks\RecentData;
use Plugins\G7\Builder\Data\BoardScope;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\FieldSanitizer;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\PageViewBuilder;

T::case('최근 게시물 — 스키마 정제(제목 60자·아이콘·게시판·개수)', function (): void {
    T::true(BlockRegistry::defaults()->has('recent'), '등록부에 recent');

    $b = g7b_one_block(['id' => 'r1', 'type' => 'recent', 'props' => [
        'title' => str_repeat('가', 70).'<b>x</b>',
        'icon' => 'no-such-icon',
        'boards' => ['mode' => 'weird', 'ids' => ['3', 3, -1, 'x', 0, 5, '07', 9.5]],
        'limit' => 0,
        'extra' => 'drop',
    ]]);
    T::same(60, mb_strlen($b['props']['title']), '제목 60자로 자름');
    T::same(false, str_contains($b['props']['title'], '<'), '제목 태그 모양 지움');
    T::same('clock', $b['props']['icon'], '목록 밖 아이콘 → 기본 clock');
    T::same(['mode' => 'all', 'ids' => [3, 5]], $b['props']['boards'], '방식 밖 → all, id 는 양의 정수만·중복 없이(앞 0·실수·음수 버림)');
    T::same(10, $b['props']['limit'], '개수 범위 밖(0) → 기본 10');
    T::same(['title', 'icon', 'boards', 'limit'], array_keys($b['props']), '모르는 칸 버림');

    T::same(20, g7b_one_block(['type' => 'recent', 'props' => ['limit' => 20]])['props']['limit'], '개수 상한 20 허용');
    T::same(10, g7b_one_block(['type' => 'recent', 'props' => ['limit' => 21]])['props']['limit'], '개수 21 → 기본');
    T::same(7, g7b_one_block(['type' => 'recent', 'props' => ['limit' => '7']])['props']['limit'], '숫자 문자열 7 → 7');
    T::same('trophy', g7b_one_block(['type' => 'recent', 'props' => ['icon' => 'trophy']])['props']['icon'], '목록 안 아이콘 유지');
    T::same(['mode' => 'all', 'ids' => []], g7b_one_block(['type' => 'recent'])['props']['boards'], '게시판 기본 = 전체');
});

T::case('최근 게시물 — 게시판 id 목록 최대 500', function (): void {
    $many = range(1, 700);
    $b = FieldSanitizer::boards(['mode' => 'only', 'ids' => $many], ['mode' => 'all', 'ids' => []]);
    T::same(500, count($b['ids']), '500개로 자름');
    T::same(500, $b['ids'][499], '입력 순서대로 앞 500개');
    T::same('only', FieldSanitizer::boards(['mode' => 'only'], ['mode' => 'all'])['mode'], '방식 only');
    T::same('exclude', FieldSanitizer::boards(['mode' => 'exclude', 'ids' => 'x'], ['mode' => 'all'])['mode'], '방식 exclude, ids 형식 밖이면 빈 목록');
    T::same([], FieldSanitizer::boards(['mode' => 'exclude', 'ids' => 'x'], ['mode' => 'all'])['ids'], 'ids 문자열 → 빈 목록');
    T::same(['mode' => 'all', 'ids' => []], FieldSanitizer::boards([1, 2], ['mode' => 'all']), '목록(객체 아님) → 기본');
});

T::case('최근 게시물 — 게시판 선택 방식(BoardScope, 권한은 넓히지 않는다)', function (): void {
    $scope = new BoardScope([
        ['id' => 1, 'slug' => 'free', 'name' => '자유'],
        ['id' => 2, 'slug' => 'free-x', 'name' => '자유X'],
        ['id' => 3, 'slug' => 'notice', 'name' => '공지'],
    ]);
    T::same([1, 2, 3], array_column($scope->resolve(['mode' => 'all', 'ids' => [9]]), 'id'), 'all = 열람 가능 전체');
    T::same([1, 3], array_column($scope->resolve(['mode' => 'only', 'ids' => [3, 1, 99]]), 'id'), 'only = 고른 것 ∩ 열람 가능(코어 순서, 99 는 안 나옴)');
    T::same([2], array_column($scope->resolve(['mode' => 'exclude', 'ids' => [1, 3, 99]]), 'id'), 'exclude = 열람 가능 − 고른 것');
    T::same([], $scope->resolve(['mode' => 'only', 'ids' => []]), 'only + 빈 목록 = 없음');
});

T::case('최근 게시물 — 합치기·자르기·비밀글(제목 공개)·위키 분류', function (): void {
    $per = [
        ['board' => ['id' => 1, 'slug' => 'free', 'name' => '자유'], 'items' => [
            ['id' => 10, 'title' => 'a', 'created_at' => '2026-11-20 10:00:00', 'is_secret' => false, 'category' => '잡담', 'secret_extra' => 'x'],
            ['id' => 12, 'title' => 's', 'created_at' => '2026-11-22 10:00:00', 'is_secret' => true, 'category' => null],
        ]],
        ['board' => ['id' => 2, 'slug' => 'wiki', 'name' => '위키'], 'items' => [
            ['id' => 11, 'title' => 'w', 'created_at' => '2026-11-22 10:00:00', 'is_secret' => false, 'category' => '문서'],
        ]],
    ];
    $items = RecentData::assemble($per, 2, ['wiki']);
    T::same([12, 11], array_column($items, 'id'), '작성 시각 내림차순, 같으면 id 내림차순, 2개로 자름');
    T::same(true, $items[0]['is_secret'], '비밀글은 빼지 않고 표시만(제목 공개 정책)');
    T::same(null, $items[1]['category'], '위키 게시판 글은 분류 뺌');
    T::same(RecentData::ITEM_KEYS, array_keys($items[0]), '응답 칸 고정(그 밖 키 없음)');
    T::same('자유', $items[0]['board_name'], '게시판 이름 붙임');
    T::same('잡담', RecentData::assemble($per, 5, [])[2]['category'], '일반 게시판 분류 유지');
});

T::case('최근 게시물 — 뼈대에는 입력(_data)만, 응답 전에 지운다', function (): void {
    $doc = ['_meta' => ['version' => 1], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => [
        ['id' => 'r1', 'type' => 'recent', 'props' => ['title' => '', 'boards' => ['mode' => 'only', 'ids' => [3]], 'limit' => 5]],
    ]]]]]];
    $clean = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    $view = (new PageViewBuilder(BlockRegistry::defaults()))->build($clean->config, 4);
    $blk = $view['sections'][0]['cols'][0]['blocks'][0];
    T::same('recent', $blk['type'], '종류');
    T::same(['boards' => ['mode' => 'only', 'ids' => [3]], 'limit' => 5], $blk['_data'], '뼈대에 정제된 입력');
    T::same('clock', $blk['icon'], '기본 아이콘');
    T::same(true, $blk['card'] && $blk['list'], '카드 머리·공통 빈 문구');
    T::true(str_contains($blk['wrap_class'], 'gbuilder:rounded-xl'), '카드 감싸개');

    $stripped = BlockDataService::strip($view);
    T::same(false, array_key_exists('_data', $stripped['sections'][0]['cols'][0]['blocks'][0]), 'strip 뒤 _data 없음');
    T::same(0, substr_count((string) json_encode($stripped), '_data'), '응답 JSON 에 _data 0');
});

T::case('웹진 대체 판정(애드온 없음 → 최근 게시물)', function (): void {
    T::same('recent', BlockDataService::effectiveType('webzine', false), '애드온 없음');
    T::same('webzine', BlockDataService::effectiveType('webzine', true), '애드온 있음');
    T::same('gallery', BlockDataService::effectiveType('gallery', false), '다른 종류는 그대로');
});
