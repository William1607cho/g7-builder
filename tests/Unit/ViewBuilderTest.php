<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\PageViewBuilder;

T::case('데이터 조립 — 빈 구성', function (): void {
    T::same(['has_sections' => false, 'revision' => 0, 'sections' => []], PageViewBuilder::empty(), '빈 화면 데이터');
    $v = (new PageViewBuilder(BlockRegistry::defaults()))->build(['_meta' => ['version' => 1], 'sections' => []], 3);
    T::same(false, $v['has_sections'], '섹션 없음');
    T::same(3, $v['revision'], '판 번호 전달');
});

T::case('데이터 조립 — 시험 구성(섹션 2개, 1열·3열)', function (): void {
    $doc = ['_meta' => ['version' => 1], 'sections' => [
        ['id' => 'hero', 'columns' => [['id' => 'h1', 'blocks' => [
            ['id' => 'h1t', 'type' => 'text', 'props' => ['title' => '큰 제목', 'body' => "줄1\n줄2", 'size' => 'lg', 'align' => 'center']],
        ]]]],
        ['id' => 'three', 'settings' => ['background' => '#cf5730', 'hide_mobile' => true, 'width' => 'full', 'padding' => 'sm'], 'columns' => [
            ['id' => 'a', 'blocks' => [['id' => 'at', 'type' => 'text', 'props' => ['title' => 'A']]]],
            ['id' => 'b', 'blocks' => [['id' => 'bt', 'type' => 'text', 'props' => ['body' => 'B']]]],
            ['id' => 'c', 'blocks' => [['id' => 'ct', 'type' => 'text', 'props' => ['title' => 'C', 'size' => 'sm', 'align' => 'right']]]],
        ]],
    ]];
    $clean = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::true($clean->ok, '정제 성공');

    $v = (new PageViewBuilder(BlockRegistry::defaults()))->build($clean->config, 7);
    T::same(true, $v['has_sections'], '섹션 있음');
    T::same(['hero', 'three'], array_column($v['sections'], 'id'), '섹션 순서 유지');

    $hero = $v['sections'][0];
    T::same(['cols' => '1', 'accent' => ''], $hero['vars'], '1열·배경 없음');
    T::same('gbuilder-sec-hero', $hero['testid'], '시험 표식');
    T::same('gbuilder-w gbuilder-w-content gbuilder:py-8', $hero['row_class'], '기본 여백 md(폭 없음 = 본문 폭, 맥락 없는 판 1)');
    T::same($hero['row_class'], $hero['row_mobile_class'], '숨김 아니면 모바일도 같은 클래스');
    $t = $hero['cols'][0]['blocks'][0];
    T::same('text', $t['type'], '블록 종류');
    T::same('큰 제목', $t['title'], '제목');
    T::same("줄1\n줄2", $t['body'], '본문 줄바꿈 유지');
    T::true(str_contains($t['title_class'], 'gbuilder:text-4xl'), 'lg 제목 클래스');
    T::true(str_contains($t['wrap_class'], 'gbuilder:text-center'), 'center 정렬 클래스');

    $three = $v['sections'][1];
    T::same(['cols' => '3', 'accent' => '#cf5730'], $three['vars'], '3열·배경색 변수');
    T::same('gbuilder:hidden', $three['row_mobile_class'], '모바일 숨김');
    T::same('gbuilder-w gbuilder-w-full gbuilder:py-4', $three['row_class'], 'full 폭 — 창 너비(0.9.0)');
    T::same('gbuilder-w gbuilder-w-desk gbuilder-w-full gbuilder:py-4', $three['row_desktop_class'], 'full 폭 데스크톱');
    T::same('gbuilder-w gbuilder-w-desk gbuilder-w-content gbuilder:py-8', $hero['row_desktop_class'], 'content 폭 데스크톱');
    T::true(str_contains($three['grid_class'], 'gbuilder:py-4') && ! str_contains($three['grid_class'], 'gbuilder-in') && ! str_contains($three['grid_class'], 'rounded'), '배경 있는 전체 폭 섹션 — 창 끝까지 띠, 블록도 끝까지(안쪽 여백 없음)');
    T::same(false, str_contains($hero['grid_class'], 'gbuilder:p-4'), '배경 없는 섹션은 안쪽 여백 없음(블록 경계 = home-widgets 칸 경계)');
    T::true(str_contains($hero['grid_mobile_class'], 'gbuilder:grid-cols-1'), '모바일 1열');
    T::same(false, isset($hero['inner_class']), '옛 안쪽 감싸개 클래스 없음(격자 한 단으로 합침)');
    T::same(['a', 'b', 'c'], array_column($three['cols'], 'id'), '열 순서 유지');
    T::same(false, $three['cols'][1]['blocks'][0]['has_title'], '제목 없는 블록');
    T::same(true, $three['cols'][1]['blocks'][0]['has_body'], '본문 있는 블록');
    T::true(str_contains($three['cols'][2]['blocks'][0]['title_class'], 'gbuilder:text-lg'), 'sm 제목 클래스');
});

T::case('데이터 조립 — 배경 대비 글자 톤', function (): void {
    T::same(null, Contrast::toneFor(''), '배경 없음');
    T::same(null, Contrast::toneFor('red'), '형식 밖');
    T::same(Contrast::ON_DARK, Contrast::toneFor('#000000'), '검정 배경 → 흰 글자');
    T::same(Contrast::ON_LIGHT, Contrast::toneFor('#ffffff'), '흰 배경 → 검은 글자');
    T::same(Contrast::ON_DARK, Contrast::toneFor('#1e3a8a'), '짙은 파랑 → 흰 글자');
    T::same(Contrast::ON_LIGHT, Contrast::toneFor('#cf5730'), '#cf5730 → 검은 글자(대비 5.1 > 4.2)');

    $doc = ['_meta' => ['version' => 1], 'sections' => [
        ['settings' => ['background' => '#1e3a8a'], 'columns' => [['blocks' => [['type' => 'text', 'props' => ['title' => 'x', 'body' => 'y']]]]]],
        ['columns' => [['blocks' => [['type' => 'text', 'props' => ['title' => 'x', 'body' => 'y']]]]]],
    ]];
    $clean = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    $v = (new PageViewBuilder(BlockRegistry::defaults()))->build($clean->config, 1);
    $onBg = $v['sections'][0]['cols'][0]['blocks'][0];
    $plain = $v['sections'][1]['cols'][0]['blocks'][0];
    T::true(str_contains($onBg['title_class'], 'gbuilder:text-white'), '배경 위 제목 흰색');
    T::same(false, str_contains($onBg['title_class'], 'primary'), '배경 위 제목은 강조색 아님');
    T::same(false, str_contains($onBg['title_class'], 'dark:'), '배경 위는 다크 변형 없음');
    T::true(str_contains($plain['title_class'], 'var(--color-primary-700'), '배경 없으면 템플릿 강조색 700(바탕 대비 4.5 이상, 1b-2 F)');
    T::true(str_contains($plain['body_class'], 'gbuilder:dark:text-gray-300'), '배경 없으면 다크 변형');
});

T::case('데이터 조립 — 클래스에 폭 접두·인라인 style 없음', function (): void {
    $doc = ['_meta' => ['version' => 1], 'sections' => [['columns' => [['blocks' => [['type' => 'text', 'props' => ['title' => 'x', 'body' => 'y']]]]]]]];
    $clean = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    $json = json_encode((new PageViewBuilder(BlockRegistry::defaults()))->build($clean->config, 1), JSON_UNESCAPED_UNICODE);
    T::same(0, preg_match_all('/(?<![a-z-])(sm|md|lg|xl|2xl):/', $json), '폭 접두 0');
    T::same(0, substr_count($json, 'style='), 'style= 0');
    T::same(0, substr_count($json, '.dark'), '.dark 0');
});
