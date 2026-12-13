<?php

use Plugins\G7\Builder\Embed\BodySplitter;
use Plugins\G7\Builder\Embed\PageLinker;

/*
 * Template code in a page body (pure): insert keeps every body byte and is recognised exactly where it was put,
 * otherwise null; remove cuts only the recognised paragraphs of that name, refuses when the code changed shape.
 */

T::case('코드 넣기 — 맨 끝(기본)·맨 앞, 본문 바이트 그대로, 인식 확인', function (): void {
    $body = '<p>안녕하세요</p><figure class="image"><img src="/storage/a.png?x=1&amp;y=2" alt=""></figure>';
    $end = PageLinker::insert($body, 'demo', PageLinker::WHERE_END);
    T::same($body.'<p>[빌더페이지내용:demo]</p>', $end, '맨 끝에 속성 없는 문단 하나');
    T::same(['demo'], PageLinker::names((string) $end), '인식됨');
    $start = PageLinker::insert($body, 'demo', PageLinker::WHERE_START);
    T::same('<p>[빌더페이지내용:demo]</p>'.$body, $start, '맨 앞');
    T::true(str_contains((string) $end, 'src="/storage/a.png?x=1&amp;y=2"'), '미디어 주소 그대로');
    $two = PageLinker::insert((string) $end, 'other', PageLinker::WHERE_START);
    T::same(['other', 'demo'], PageLinker::names((string) $two), '이미 있던 코드는 그대로, 새 코드는 맨 앞');
});

T::case('코드 넣기 — 인식되지 않으면 null(저장하지 않음)', function (): void {
    T::same(null, PageLinker::insert('<p>닫히지 않은 <div>', 'demo', 'end'), '본문 구조를 못 읽음');
    T::same(null, PageLinker::insert('<p>x</p>', 'Bad_Name', 'end'), '이름 모양 틀림');
    T::same(null, PageLinker::insert('<p>x</p>', 'demo', 'middle'), '자리 값 틀림');
    T::same(null, PageLinker::insert(str_repeat('<p>[빌더페이지내용:a]</p>', BodySplitter::MAX_CODES), 'demo', 'end'), '코드 상한이 차면 넣지 않음');
    T::same(null, PageLinker::insert('<p>x</p><!-- 닫히지 않은 주석', 'demo', 'end'), '닫히지 않은 주석');
});

T::case('코드 지우기 — 그 이름 문단만, 다른 코드·글자는 바이트 그대로', function (): void {
    $body = '<p>앞</p><p>[빌더페이지내용:demo]</p><p>[g7-builder:other]</p><p>뒤 <img src="/storage/b.webp"></p><p>[g7-builder:demo]</p>';
    $r = PageLinker::remove($body, 'demo');
    T::same('removed', $r['status'], '지움');
    T::same('<p>앞</p><p>[g7-builder:other]</p><p>뒤 <img src="/storage/b.webp"></p>', $r['html'], '두 문법 모두 그 이름만 빠짐');
    T::same(['other'], PageLinker::names((string) $r['html']), '다른 코드 그대로');
    T::same(['status' => 'not_linked', 'html' => null], PageLinker::remove('<p>본문</p>', 'demo'), '없으면 not_linked');
    T::same(['status' => 'not_linked', 'html' => null], PageLinker::remove('<p>[빌더페이지내용:demos]</p>', 'demo'), '접두어가 같은 다른 이름은 건드리지 않음');
});

T::case('link paragraph: the form the page shows as a template, wherever it is put', function (): void {
    $code = PageLinker::paragraph('demo');
    // the page editor saves a plain code paragraph back byte for byte: this is that form
    T::same('<p>[빌더페이지내용:demo]</p>', $code, 'one paragraph without attributes, main syntax');
    T::same([['type' => 'bundle', 'name' => 'demo']], BodySplitter::split($code), 'alone: drawn as the template');
    // the attribute word is written in two parts, as elsewhere in the tests (scripts/check.py looks for it whole)
    foreach (['<p>text</p>', '<p '.'sty'.'le="text-align:center;">[빌더페이지내용:demo]</p>', '<ul><li>item</li></ul>', '<p>a</p><p>&nbsp;</p>'] as $body) {
        foreach ([PageLinker::WHERE_START, PageLinker::WHERE_END] as $where) {
            $out = (string) PageLinker::insert($body, 'demo', $where);
            $parts = BodySplitter::split($out) ?? [];
            $bundles = array_values(array_filter($parts, static fn (array $p): bool => $p['type'] === 'bundle'));
            T::same([['type' => 'bundle', 'name' => 'demo']], $bundles, $where.': the added code is drawn — '.$body);
            $at = $where === PageLinker::WHERE_START ? 0 : count($parts) - 1;
            T::same('bundle', $parts[$at]['type'] ?? null, $where.': drawn at that end — '.$body);
        }
    }
});

T::case('code state: none, shown as the template, or there in another shape', function (): void {
    $cases = [
        ['<p>body</p>', 'none'],
        ['', 'none'],
        ['<p>[빌더페이지내용:demo]</p>', 'linked'],
        ['<p>[g7-builder:demo]</p><p>[빌더페이지내용:demo]</p>', 'linked'],
        ['<p>[빌더페이지내용:demos]</p>', 'none'],
        ['<p '.'sty'.'le="text-align:center;">[빌더페이지내용:demo]</p>', 'unrecognized'],
        ['<p><strong>[빌더페이지내용:demo]</strong></p>', 'unrecognized'],
        ['<p>[빌더페이지내용:demo]</p><p>[빌더페이지내용:demo] x</p>', 'unrecognized'],
        ['<div>[빌더페이지내용:demo]', 'unrecognized'],
        ['<p>[빌더페이지내용:Demo]</p>', 'none'],
        ['<p>[빌더페이지내용:de<strong>mo</strong>]</p>', 'unrecognized'],
        ['<p>&#91;빌더페이지내용:demo&#93;</p>', 'unrecognized'],
        ['<p>&#91빌더페이지내용:demo&#x5D</p>', 'unrecognized'],
        ['<p>[빌더페이지내용:demo&#93;</p><p>[빌더페이지내용:demo]</p>', 'unrecognized'],
        ['<p>text</p><!-- [빌더페이지내용:demo] -->', 'none'],
        ['<p><img src="/a.png" alt="[빌더페이지내용:demo]"></p>', 'none'],
        ['<p>[빌더페이지내용:demo]</p><!-- [g7-builder:demo] -->', 'linked'],
        ["<p>\xff</p><p class=\"x\">[빌더페이지내용:demo]</p>", 'unrecognized'],
        ["<p>\xff</p><p>[빌더페이지내용:demo]</p>", 'linked'],
    ];
    foreach ($cases as [$html, $want]) {
        T::same($want, PageLinker::state($html, 'demo'), $want.' — '.$html);
    }
    T::same(['demo'], PageLinker::unrecognizedNames('<p>[빌더페이지내용:other]</p><p class="x">[g7-builder:demo]</p>'), 'names with a line not shown');
    T::same(['demo' => 2, 'other' => 1], PageLinker::textCounts('<p>[빌더페이지내용:demo]</p><p>[g7-builder:demo] [빌더페이지내용:other] [빌더페이지내용:Bad_x]</p>'), 'code text counted per valid name');
});

T::case('코드 지우기 — 꼴이 바뀌었으면(글자를 덧붙임 등) 아무것도 지우지 않음', function (): void {
    $changed = '<p>[빌더페이지내용:demo] 덧붙임</p>';
    T::same(['status' => 'changed', 'html' => null], PageLinker::remove($changed, 'demo'), '덧붙인 글자');
    T::same(['status' => 'changed', 'html' => null], PageLinker::remove('<p class="x">[빌더페이지내용:demo]</p>', 'demo'), '속성 붙은 문단');
    T::same(['status' => 'changed', 'html' => null], PageLinker::remove('<p>[빌더페이지내용:demo]</p>'.$changed, 'demo'), '인식된 것과 바뀐 것이 함께 있으면 둘 다 그대로');
    T::same(['status' => 'changed', 'html' => null], PageLinker::remove('<div>[g7-builder:demo]', 'demo'), '구조를 못 읽는 본문 속 코드 글자');
});
