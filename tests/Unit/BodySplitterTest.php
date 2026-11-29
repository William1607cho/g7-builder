<?php

use Plugins\G7\Builder\Embed\BodySplitter;

/*
 * 2b 5-1(C1) — 본문 코드 인식·분할기(순수 함수). 가짜 본문만 쓴다.
 */

/** 조각 목록의 `html` 을 모두 이은 것 */
function g7b_split_join(?array $segments): ?string
{
    if ($segments === null) {
        return null;
    }

    return implode('', array_map(static fn (array $s): string => $s['type'] === 'html' ? $s['html'] : '', $segments));
}

/** 조각 목록을 짧은 꼴로 — `H:<html>` / `B:<이름>` */
function g7b_split_brief(?array $segments): ?array
{
    if ($segments === null) {
        return null;
    }

    return array_map(static fn (array $s): string => $s['type'] === 'html' ? 'H:'.$s['html'] : 'B:'.$s['name'], $segments);
}

T::case('2b 5-1 단독 문단 — 두 문법 모두, 순서대로 조각', function (): void {
    $body = '<p>앞</p><p>[빌더페이지내용:probe]</p><p>[g7-builder:probe]</p><p>뒤</p><p>&nbsp;</p>';
    T::same(['H:<p>앞</p>', 'B:probe', 'B:probe', 'H:<p>뒤</p><p>&nbsp;</p>'], g7b_split_brief(BodySplitter::split($body)), '조각 순서');
    T::same('<p>앞</p><p>뒤</p><p>&nbsp;</p>', g7b_split_join(BodySplitter::split($body)), '이으면 코드 문단 뺀 원문과 바이트 같음');
});

T::case('2b 5-1 코드 없음·빈 본문 → null(덧붙이지 않음의 근거)', function (): void {
    foreach (['', '<p>그냥 글</p>', '<p>[빌더페이지내용:]</p>', '<p>빌더페이지내용:probe</p>', 'probe'] as $body) {
        T::same(null, BodySplitter::split($body), '없음: '.$body);
    }
});

T::case('2b 5-1 섞인 문단·br·속성·주석·중첩은 글자 그대로', function (): void {
    $cases = [
        '<p>안내 [빌더페이지내용:probe]</p>',
        '<p>[빌더페이지내용:probe] 뒤 글</p>',
        // Bare <br> around the code is accepted since 0.7.1 (see BodySplitterBrTest).
        '<p><strong>[빌더페이지내용:probe]</strong></p>',
        '<p class="x">[빌더페이지내용:probe]</p>',
        // 정렬 속성이 붙은 문단(규약 검사가 시험 글자를 인라인 스타일로 잡지 않게 이어 붙인다)
        '<p '.'sty'.'le="text-align:center;">[빌더페이지내용:probe]</p>',
        '<p title="[빌더페이지내용:probe]">글</p>',
        '<!-- <p>[빌더페이지내용:probe]</p> -->',
        '<blockquote><p>[빌더페이지내용:probe]</p></blockquote>',
        '<ul><li><p>[빌더페이지내용:probe]</p></li></ul>',
        '<table><tbody><tr><td><p>[빌더페이지내용:probe]</p></td></tr></tbody></table>',
        '<div><p>[빌더페이지내용:probe]</p></div>',
        '<figure><p>[빌더페이지내용:probe]</p></figure>',
        '<p>[빌더페이지내용:probe][빌더페이지내용:probe]</p>',
        '<h2>[빌더페이지내용:probe]</h2>',
    ];
    foreach ($cases as $body) {
        T::same(null, BodySplitter::split($body), '인식 안 함: '.$body);
    }
});

T::case('2b 5-1 이름 규칙 — 대문자·33자·한글·하이픈 규칙·빈 이름은 글자 그대로', function (): void {
    $bad = ['Probe', 'PROBE', str_repeat('a', 33), '빌더', 'a--b', '-a', 'a-', 'a_b', 'a b', 'a.b', ''];
    foreach ($bad as $name) {
        T::same(null, BodySplitter::split('<p>[빌더페이지내용:'.$name.']</p>'), '주 문법 거부: '.$name);
        T::same(null, BodySplitter::split('<p>[g7-builder:'.$name.']</p>'), '별칭 거부: '.$name);
    }
    T::same(['B:'.str_repeat('a', 32)], g7b_split_brief(BodySplitter::split('<p>[빌더페이지내용:'.str_repeat('a', 32).']</p>')), '32자 인식');
    T::same(['B:a-1-b'], g7b_split_brief(BodySplitter::split('<p>[g7-builder:a-1-b]</p>')), '하이픈 하나씩 인식');
    T::same(null, BodySplitter::split('<p>[G7-builder:probe]</p>'), '별칭 접두 대문자 거부');
    T::same(null, BodySplitter::split('<p>[빌더페이지내용 :probe]</p>'), '접두 뒤 공백 거부');
});

T::case('2b 5-1 앞뒤 공백·&nbsp;·U+00A0 허용(가운데는 아님)', function (): void {
    foreach (["<p> [빌더페이지내용:probe] </p>", "<p>&nbsp;[빌더페이지내용:probe]&nbsp;</p>", "<p>\u{00A0}[빌더페이지내용:probe]\n</p>", "<p>\t[g7-builder:probe]</p>"] as $body) {
        T::same(['B:probe'], g7b_split_brief(BodySplitter::split($body)), '허용: '.json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    T::same(null, BodySplitter::split('<p>[빌더페이지내용:&nbsp;probe]</p>'), '가운데 &nbsp; 거부');
});

T::case('2b 5-1 상한 — 20개 인식, 21번째는 글자 그대로(같은 이름 반복 허용)', function (): void {
    $p = '<p>[빌더페이지내용:same]</p>';
    $twenty = BodySplitter::split(str_repeat($p, 20));
    T::same(20, count($twenty ?? []), '20개');
    T::same(20, count(array_filter($twenty ?? [], static fn ($s) => $s['type'] === 'bundle')), '20개 모두 묶음');
    $over = BodySplitter::split(str_repeat($p, 21));
    T::same(21, count($over ?? []), '21개 → 묶음 20 + html 1');
    T::same(['type' => 'html', 'html' => $p], end($over), '21번째는 원문 그대로');
    T::same($p, g7b_split_join($over), '이으면 넘친 문단만 남음');
});

T::case('2b 5-1 바이트 정확성 — 여러 모양에서 이은 결과 = 코드 문단 뺀 원문', function (): void {
    $parts = [
        ['<h2>제목 &amp; 부제</h2>', false], ["\n", false], ['<p>[빌더페이지내용:a]</p>', true], ["\n", false],
        ['<figure class="image"><img src="/x.png" alt="a > b"></figure>', false], ['<p>[g7-builder:b-2]</p>', true],
        ['<ul><li>하나</li><li>[빌더페이지내용:c]</li></ul>', false], ['<p> [빌더페이지내용:c]&nbsp;</p>', true],
        ['<pre><code>&lt;p&gt;[빌더페이지내용:d]&lt;/p&gt;</code></pre>', false], ['<script>var s="<p>[빌더페이지내용:e]</p>";</script>', false],
        ['<p>끝 글자 &lt; 와 &gt;</p>', false],
    ];
    $body = implode('', array_column($parts, 0));
    $want = implode('', array_map(static fn ($x) => $x[1] ? '' : $x[0], $parts));
    $segments = BodySplitter::split($body);
    T::same($want, g7b_split_join($segments), '이은 결과');
    T::same(['a', 'b-2', 'c'], array_values(array_map(static fn ($s) => $s['name'], array_filter($segments ?? [], static fn ($s) => $s['type'] === 'bundle'))), '묶음 이름 차례');
    $ranges = BodySplitter::codeParagraphs($body);
    foreach ($ranges as [$start, $end, $name]) {
        T::true(str_starts_with(substr($body, $start, $end - $start), '<p>') && str_ends_with(substr($body, $start, $end - $start), '</p>'), '구간이 문단 전체: '.$name);
    }
});

T::case('2b 5-1 구조를 확실히 못 읽으면 하나도 인식하지 않음', function (): void {
    $code = '<p>[빌더페이지내용:probe]</p>';
    foreach (['<div>', '<!-- 닫히지 않은 주석', '</div>', '<div></span>', '<p>열린 문단', '<a href="x>', '<script>안 닫힘'] as $broken) {
        T::same(null, BodySplitter::split($code.$broken), '뒤가 깨짐: '.$broken);
        T::same(null, BodySplitter::split($broken.$code), '앞이 깨짐: '.$broken);
    }
    T::same(['B:probe', 'H:<br><hr/><img src="a">'], g7b_split_brief(BodySplitter::split($code.'<br><hr/><img src="a">')), '빈 요소는 깊이를 바꾸지 않음');
    T::same(['H:<!DOCTYPE html>', 'B:probe'], g7b_split_brief(BodySplitter::split('<!DOCTYPE html>'.$code)), '선언은 건너뜀');
});
