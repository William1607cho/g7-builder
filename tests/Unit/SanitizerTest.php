<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SchemaMigrator;

function g7b_sanitizer(): PageSanitizer
{
    return new PageSanitizer(BlockRegistry::defaults());
}

function g7b_text(string $title = '제목', string $body = '본문', array $extra = []): array
{
    return ['id' => null, 'type' => 'text', 'props' => ['title' => $title, 'body' => $body] + $extra];
}

function g7b_doc(array $sections): array
{
    return ['_meta' => ['version' => 1], 'sections' => $sections];
}

T::case('정제 — 정상 구성은 그대로(기본값 채움)', function (): void {
    $r = g7b_sanitizer()->sanitize(g7b_doc([
        ['id' => 'hero', 'settings' => ['padding' => 'lg'], 'columns' => [
            ['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => '안녕', 'size' => 'lg', 'align' => 'center']]]],
        ]],
    ]));

    T::true($r->ok, '성공');
    T::same(['version' => 2], $r->config['_meta'], '판 1 → 지금 판 2');
    $s = $r->config['sections'][0];
    T::same('hero', $s['id'], '섹션 id 유지');
    T::same(['background' => '', 'padding' => 'lg', 'width' => 'content', 'hide_mobile' => false], $s['settings'], '설정 기본값 채움');
    T::same(['id' => 'c1', 'width' => 1, 'blocks' => [
        ['id' => 'b1', 'type' => 'text', 'props' => ['title' => '안녕', 'body' => '', 'size' => 'lg', 'align' => 'center']],
    ]], $s['columns'][0], '열·블록 정제');
    T::same([], $r->notes, '경고 없음');
    T::same(1, $r->blockCount(), '블록 수');
});

T::case('정제 — 모르는 키는 버린다', function (): void {
    $r = g7b_sanitizer()->sanitize([
        '_meta' => ['version' => 1, 'author' => 'x'],
        'sections' => [[
            'id' => 's', 'onclick' => 'x', 'settings' => ['padding' => 'sm', 'script' => 'x'],
            'columns' => [['id' => 'c', 'style' => 'x', 'blocks' => [['id' => 'b', 'type' => 'text', 'html' => '<b>', 'props' => ['title' => 't', 'raw_html' => '<i>']]]]],
        ]],
        'extra' => true,
    ]);

    T::true($r->ok, '성공');
    T::same(['version' => 2], $r->config['_meta'], '_meta 는 판만');
    T::same(['_meta', 'sections'], array_keys($r->config), '최상위 키 둘');
    T::same(['id', 'settings', 'columns'], array_keys($r->config['sections'][0]), '섹션 키 셋');
    T::same(['background', 'padding', 'width', 'hide_mobile'], array_keys($r->config['sections'][0]['settings']), '설정 키 넷');
    T::same(['id', 'width', 'blocks'], array_keys($r->config['sections'][0]['columns'][0]), '열 키 셋');
    $b = $r->config['sections'][0]['columns'][0]['blocks'][0];
    T::same(['id', 'type', 'props'], array_keys($b), '블록 키 셋');
    T::same(['title', 'body', 'size', 'align'], array_keys($b['props']), 'props 키 넷');
    T::same(6, count($r->notes), '버린 키마다 경고 1건(최상위 1·섹션 1·설정 1·열 1·블록 1·props 1)');
});

T::case('정제 — 허용 목록 밖 값은 기본값', function (): void {
    $r = g7b_sanitizer()->sanitize(g7b_doc([[
        'settings' => ['background' => 'red', 'padding' => 'huge', 'width' => 99, 'hide_mobile' => 'yes'],
        'columns' => [['width' => 9, 'blocks' => [g7b_text('t', 'b', ['size' => 'xl', 'align' => 'justify'])]]],
    ]]));

    T::true($r->ok, '성공');
    $s = $r->config['sections'][0];
    T::same(['background' => '', 'padding' => 'md', 'width' => 'content', 'hide_mobile' => false], $s['settings'], '설정 기본값');
    T::same(1, $s['columns'][0]['width'], '열 폭 기본값');
    T::same('md', $s['columns'][0]['blocks'][0]['props']['size'], '크기 기본값');
    T::same('left', $s['columns'][0]['blocks'][0]['props']['align'], '정렬 기본값');

    $c = g7b_sanitizer()->sanitize(g7b_doc([['settings' => ['background' => '#CF5730'], 'columns' => [['blocks' => []]]]]));
    T::same('#cf5730', $c->config['sections'][0]['settings']['background'], '색은 소문자로');
});

T::case('정제 — HTML 이 섞인 문자열은 일반 텍스트로', function (): void {
    $r = g7b_sanitizer()->sanitize(g7b_doc([['columns' => [['blocks' => [
        g7b_text('<script>alert(1)</script>제목', "<p>첫 줄</p>\n<b>둘째</b> 줄"),
    ]]]]]));

    T::true($r->ok, '성공');
    $p = $r->config['sections'][0]['columns'][0]['blocks'][0]['props'];
    T::same('alert(1)제목', $p['title'], '제목 태그 제거');
    T::same("첫 줄\n둘째 줄", $p['body'], '본문 태그 제거·줄바꿈 유지');
});

T::case('정제 — 모르는 블록 종류·객체 아닌 항목은 버린다', function (): void {
    $r = g7b_sanitizer()->sanitize(g7b_doc([
        ['columns' => [['blocks' => [
            ['type' => 'video', 'props' => ['src' => 'x']],
            ['type' => 'text', 'props' => ['title' => '남음']],
            '문자열 블록',
            ['props' => []],
        ]]]],
        '문자열 섹션',
    ]));

    T::true($r->ok, '성공');
    T::same(1, count($r->config['sections']), '객체 아닌 섹션 버림');
    T::same(1, $r->blockCount(), '블록 1개만 남음');
    T::same('남음', $r->config['sections'][0]['columns'][0]['blocks'][0]['props']['title'], '남은 블록');
    T::same(4, count($r->notes), '버린 항목마다 경고');
});

T::case('정제 — id 형식·중복은 자리 기반 id 로', function (): void {
    $r = g7b_sanitizer()->sanitize(g7b_doc([
        ['id' => 'same', 'columns' => [['id' => 'same', 'blocks' => [['id' => 'Bad Id!', 'type' => 'text']]]]],
        ['id' => 's2', 'columns' => [['blocks' => [['id' => 's2', 'type' => 'text']]]]],
    ]));

    T::true($r->ok, '성공');
    $ids = [];
    foreach ($r->config['sections'] as $s) {
        $ids[] = $s['id'];
        foreach ($s['columns'] as $c) {
            $ids[] = $c['id'];
            foreach ($c['blocks'] as $b) {
                $ids[] = $b['id'];
            }
        }
    }
    T::same(['same', 's1-c1', 's1-c1-b1', 's2', 's2-c1', 's2-c1-b1'], $ids, 'id 목록');
    T::same(count($ids), count(array_unique($ids)), 'id 중복 0');
});

T::case('상한 — 섹션 50·블록 200·열 1~4', function (): void {
    $one = ['columns' => [['blocks' => []]]];
    T::true(g7b_sanitizer()->sanitize(g7b_doc(array_fill(0, 50, $one)))->ok, '섹션 50개 통과');
    $over = g7b_sanitizer()->sanitize(g7b_doc(array_fill(0, 51, $one)));
    T::same(false, $over->ok, '섹션 51개 거부');
    T::same(null, $over->config, '거부면 구성 없음');

    $blocks = static fn (int $n): array => ['columns' => [['blocks' => array_fill(0, $n, g7b_text())]]];
    T::true(g7b_sanitizer()->sanitize(g7b_doc([$blocks(100), $blocks(100)]))->ok, '블록 200개 통과');
    T::same(false, g7b_sanitizer()->sanitize(g7b_doc([$blocks(100), $blocks(101)]))->ok, '블록 201개 거부');

    $cols = static fn (int $n): array => ['columns' => array_fill(0, $n, ['blocks' => []])];
    T::same(false, g7b_sanitizer()->sanitize(g7b_doc([$cols(0)]))->ok, '열 0개 거부');
    T::true(g7b_sanitizer()->sanitize(g7b_doc([$cols(1)]))->ok, '열 1개 통과');
    T::true(g7b_sanitizer()->sanitize(g7b_doc([$cols(4)]))->ok, '열 4개 통과');
    T::same(false, g7b_sanitizer()->sanitize(g7b_doc([$cols(5)]))->ok, '열 5개 거부');
});

T::case('구조 오류 — 거부', function (): void {
    T::same(false, g7b_sanitizer()->sanitize('문자열')->ok, '문자열 거부');
    T::same(false, g7b_sanitizer()->sanitize([1, 2])->ok, '목록 거부');
    T::same(false, g7b_sanitizer()->sanitize(['_meta' => ['version' => 1], 'sections' => 'x'])->ok, 'sections 문자열 거부');
    T::same(false, g7b_sanitizer()->sanitize(['_meta' => ['version' => 1], 'sections' => ['a' => []]])->ok, 'sections 객체 거부');
    T::same(false, g7b_sanitizer()->sanitize(g7b_doc([['columns' => 'x']]))->ok, 'columns 문자열 거부');
    T::true(g7b_sanitizer()->sanitize(g7b_doc([]))->ok, '빈 섹션 목록은 통과');
});

T::case('판 변환 — 판 1·2 통과, 그 밖 거부, 변환 단계 자리', function (): void {
    $m = new SchemaMigrator;
    T::same(true, $m->migrate(['_meta' => ['version' => 1]])['ok'], '판 1 통과(2 로 변환)');
    T::same(true, $m->migrate(['_meta' => ['version' => '1']])['ok'], '판 "1" 통과');
    T::same(true, $m->migrate(['_meta' => ['version' => 2]])['ok'], '판 2 통과');
    T::same(false, $m->migrate([])['ok'], '판 없음 거부');
    T::same(false, $m->migrate(['_meta' => ['version' => 0]])['ok'], '판 0 거부');
    T::same(false, $m->migrate(['_meta' => ['version' => 3]])['ok'], '새 판 거부');
    T::same(false, $m->migrate(['_meta' => ['version' => 1.5]])['ok'], '실수 판 거부');

    // 변환 단계 자리: 판 1 → 2 단계를 주입하면 차례로 적용된다(지금 판을 2로 가정).
    $m2 = new SchemaMigrator([1 => static fn (array $d): array => $d + ['moved' => true]], 2);
    $out = $m2->migrate(['_meta' => ['version' => 1]]);
    T::same(true, $out['ok'], '1→2 변환 성공');
    T::same(['version' => 2], $out['doc']['_meta'], '판 2로 올림');
    T::same(true, $out['doc']['moved'] ?? null, '단계 적용됨');
    T::same(false, (new SchemaMigrator([], 3))->migrate(['_meta' => ['version' => 1]])['ok'], '단계가 빠지면 거부');
});
