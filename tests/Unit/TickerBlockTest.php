<?php

use Plugins\G7\Builder\Data\Blocks\TickerData;
use Plugins\G7\Builder\Schema\BlockRegistry;

T::case('뉴스 티커 — 스키마 정제(게시판 선택·개수 1~20·기본 5)', function (): void {
    T::true(BlockRegistry::defaults()->has('ticker'), '등록부에 ticker');
    $b = g7b_one_block(['type' => 'ticker', 'props' => ['boards' => ['mode' => 'only', 'ids' => [7]], 'limit' => -3]]);
    T::same(['mode' => 'only', 'ids' => [7]], $b['props']['boards'], '게시판 1개 고름(only)');
    T::same(5, $b['props']['limit'], '개수 범위 밖 → 기본 5');
    T::same('bullhorn', $b['props']['icon'], '기본 아이콘 bullhorn');
    $v = BlockRegistry::defaults()->get('ticker')->view($b['props']);
    T::same(false, $v['card'], '카드 머리 없음(띠 안 이름표)');
    T::same(false, $v['list'], '목록이 비면 아무것도 그리지 않음(공통 빈 문구 없음)');
});

T::case('4-3 뉴스 티커 기본값 — 게시판 1개(slug notice), 원본 home-widgets 0.5.0 과 같게', function (): void {
    $f = BlockRegistry::defaults()->get('ticker')->fields()['boards'];
    T::same(['mode' => 'only', 'ids' => [], 'slug' => 'notice'], $f['default'], '서버 기본값 = 포함 + slug notice 표식');
    T::same('notice', $f['default_slug'], '칸 선언의 기본 slug');
    T::same(['mode' => 'all', 'ids' => []], BlockRegistry::defaults()->get('recent')->fields()['boards']['default'], '다른 목록 블록은 그대로 전체');
    $b = g7b_one_block(['type' => 'ticker', 'props' => []]);
    T::same(['mode' => 'only', 'ids' => [], 'slug' => 'notice'], $b['props']['boards'], '칸이 없으면 기본값');
    $kept = g7b_one_block(['type' => 'ticker', 'props' => ['boards' => ['mode' => 'only', 'ids' => [], 'slug' => 'notice']]]);
    T::same('notice', $kept['props']['boards']['slug'] ?? null, '같은 slug 표식은 남김');
    $other = g7b_one_block(['type' => 'ticker', 'props' => ['boards' => ['mode' => 'only', 'ids' => [], 'slug' => 'free']]]);
    // a well-formed slug marker stays in any board field (presets refer to boards without numeric ids); old data unchanged
    T::same(['mode' => 'only', 'ids' => [], 'slug' => 'free'], $other['props']['boards'], '다른 slug 표식도 남김(1d-2 하위 호환 확장)');
    $picked = g7b_one_block(['type' => 'ticker', 'props' => ['boards' => ['mode' => 'only', 'ids' => [9], 'slug' => 'notice']]]);
    T::same(['mode' => 'only', 'ids' => [9]], $picked['props']['boards'], '고른 게시판이 있으면 표식 버림(저장된 선택 그대로)');
    $rec = g7b_one_block(['type' => 'recent', 'props' => ['boards' => ['mode' => 'only', 'ids' => [], 'slug' => 'notice']]]);
    T::same(['mode' => 'only', 'ids' => [], 'slug' => 'notice'], $rec['props']['boards'], '기본 slug 가 없는 종류도 표식 남김(1d-2)');
});

T::case('4-3 뉴스 티커 기본값 — 표시 때 idBySlug 해석(없으면 빈 선택)', function (): void {
    $scope = new \Plugins\G7\Builder\Data\BoardScope([
        ['id' => 4, 'slug' => 'free', 'name' => '자유'], ['id' => 7, 'slug' => 'notice', 'name' => '공지'],
    ]);
    T::same(7, $scope->idBySlug('notice'), 'idBySlug — 열람 가능 게시판에서 찾음');
    T::same(null, $scope->idBySlug('none'), 'idBySlug — 없으면 null');
    T::same([7], array_column($scope->resolve(['mode' => 'only', 'ids' => [], 'slug' => 'notice']), 'id'), 'slug 표식 → notice 하나');
    T::same([4], array_column($scope->resolve(['mode' => 'only', 'ids' => [4], 'slug' => 'notice']), 'id'), '고른 id 가 있으면 표식 무시');
    $noNotice = new \Plugins\G7\Builder\Data\BoardScope([['id' => 4, 'slug' => 'free', 'name' => '자유']]);
    T::same([], $noNotice->resolve(['mode' => 'only', 'ids' => [], 'slug' => 'notice']), 'notice 가 없으면(볼 수 없으면) 빈 선택 — 원본과 같다');
    T::same([], $scope->resolve(['mode' => 'only', 'ids' => []]), '표식 없는 「포함 + 빈 목록」은 그대로 빈 선택');
    $out = TickerData::assemble([], 5);
    T::same([], $out['items'], '빈 선택 → 항목 0(티커를 그리지 않음)');
});

T::case('뉴스 티커 — 비밀글 뺌·최신순·줄 수', function (): void {
    $per = [
        ['board' => ['id' => 7, 'slug' => 'notice', 'name' => '공지'], 'items' => [
            ['id' => 3, 'title' => 'a', 'created_at' => '2026-11-20', 'is_secret' => false],
            ['id' => 4, 'title' => 's', 'created_at' => '2026-11-21', 'is_secret' => true],
            ['id' => 2, 'title' => 'b', 'created_at' => '2026-11-19', 'is_secret' => false],
        ]],
    ];
    $out = TickerData::assemble($per, 5);
    T::same([3, 2], array_column($out['items'], 'id'), '비밀글 뺌, 최신순');
    T::same('2', $out['rows'], '줄 수(화면 CSS 변수)');
    T::same(TickerData::ITEM_KEYS, array_keys($out['items'][0]), '티커 칸만(게시판 이름 없음 — home-widgets 와 같다)');
    T::same('1', TickerData::assemble([], 5)['rows'], '빈 목록이어도 줄 수 1(나눗셈·steps 0 방지)');
    T::same([3], array_column(TickerData::assemble($per, 1)['items'], 'id'), '개수로 자름');
});

T::case('뉴스 티커 — CSS 움직임(인라인 style 문자열 없이)', function (): void {
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/main.css');
    T::true(str_contains($css, '@keyframes gbuilder-ticker-roll'), '키프레임');
    T::true(str_contains($css, 'steps(var(--gbuilder-rows, 1))'), '줄 수만큼 계단');
    T::true(str_contains($css, 'animation-play-state: paused'), '올리면·포커스면 멈춤');
    T::true(str_contains($css, 'prefers-reduced-motion: reduce'), '움직임 줄이기 설정 존중');
});
