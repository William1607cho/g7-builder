<?php

use Plugins\G7\Builder\Schema\FieldSanitizer;
use Plugins\G7\Builder\Schema\LinkUrl;

/*
 * Link address checker (the single server implementation). Every refused value becomes empty; allowed values stay.
 */

T::case('4-4 링크 검사기 — 거부 목록(최소 시험 문자열 + 변형)은 모두 빈 값', function (): void {
    $reject = [
        'javascript:alert(1)',
        'JaVaScRiPt:alert(1)',
        ' javascript:alert(1)',
        'java&#x09;script:alert(1)',
        "java\tscript:alert(1)",
        'data:text/html;base64,PHNjcmlwdD4=',
        'vbscript:msgbox(1)',
        '//evil.example/',
        '\\\\evil.example',
        '/\\evil.example',
        // variants
        "java\nscript:alert(1)",
        "java\rscript:alert(1)",
        "\x01javascript:alert(1)",
        "javascript\x00:alert(1)",
        'javascript&colon;alert(1)',
        'jav&#97;script:alert(1)',
        '&#106;avascript:alert(1)',
        'java&Tab;script:alert(1)',
        'javascript:%61lert(1)',
        'JAVASCRIPT:alert(1)',
        'file:///etc/hosts',
        'ftp://example.com/',
        'blob:https://example.com/x',
        'about:blank',
        ' //evil.example',
        "\u{00A0}javascript:alert(1)",
        'https:/\\evil.example',
        'https:evil.example',
        'https://',
        'http:///x',
        'https://user@evil.example/',
        'mailto:',
        'mailto:javascript:alert(1)',
        'tel:javascript:alert(1)',
        'evil.example',
        'boards/free',
        '?a=1',
        '   ',
        '',
        str_repeat('a', 10),
    ];
    foreach ($reject as $url) {
        T::same('', LinkUrl::clean($url), '거부: '.json_encode($url, JSON_UNESCAPED_UNICODE));
    }
    T::same('', LinkUrl::clean('/'.str_repeat('a', 2048)), '2049자 주소 거부');
    T::same('', LinkUrl::clean(null), 'null 거부');
    T::same('', LinkUrl::clean(['https://example.com']), '배열 거부');
    T::same('', LinkUrl::clean(12), '숫자 거부');
});

T::case('4-4 링크 검사기 — 허용 목록은 그대로', function (): void {
    foreach (['https://example.com/a?b=1', '/boards/free', '#features', 'mailto:a@example.com', 'tel:+82-10-0000-0000', 'http://example.com', 'HTTPS://Example.com/Path', '/'] as $url) {
        T::same($url, LinkUrl::clean($url), '허용: '.$url);
    }
    T::same('/boards/free', LinkUrl::clean('  /boards/free  '), '앞뒤 공백만 정리');
    // the bytes of U+00A0 (C2 A0) also end Korean letters: trimming is by letters, never by bytes
    foreach (['/page/최신', 'https://example.com/지하철', '/노선', '#제목', '/page/요금', 'https://example.com/?q=부산'] as $url) {
        T::same($url, LinkUrl::clean($url), 'a Korean address as it is: '.$url);
        T::same($url, LinkUrl::clean(" \u{00A0}".$url."\u{00A0} "), 'blanks and U+00A0 around it are taken off: '.$url);
    }
    $broken = 0;
    foreach (range(0xAC00, 0xD7A3) as $code) {
        $url = '/'.mb_chr($code, 'UTF-8');
        $broken += LinkUrl::clean($url) === $url ? 0 : 1;
    }
    T::same(0, $broken, 'every Korean syllable may end an address');
    T::same(['', ''], [LinkUrl::clean("/a\xC2"), LinkUrl::clean("/a\n")], 'text that is not UTF-8, a line break at the end: refused');
    $ok2048 = '/'.str_repeat('a', 2047);
    T::same($ok2048, LinkUrl::clean($ok2048), '2048자 주소 허용');
    T::same(['/a  b', ''], [LinkUrl::clean('  /a  b  '), LinkUrl::clean(" \u{00A0} ")], 'blanks inside stay, blanks alone are nothing');
    $started = microtime(true);
    T::same('', LinkUrl::clean('/'.str_repeat(' ', 900000).'a'), 'far too long: refused');
    T::true(microtime(true) - $started < 1.0, 'and at once');
});

T::case('4-4 이미지 주소 — 사이트 경로와 https 만', function (): void {
    T::same('/storage/a.png', LinkUrl::clean('/storage/a.png', LinkUrl::IMAGE), '사이트 경로');
    T::same('https://example.com/a.png', LinkUrl::clean('https://example.com/a.png', LinkUrl::IMAGE), 'https');
    foreach (['http://example.com/a.png', '#x', 'mailto:a@example.com', 'data:image/png;base64,AAAA', 'data:image/svg+xml,<svg>', '//cdn.example/a.png', 'javascript:alert(1)'] as $url) {
        T::same('', LinkUrl::clean($url, LinkUrl::IMAGE), '이미지 거부: '.$url);
    }
});

T::case('4-4 칸 종류 link·image·list — 저장 때 빈 값, 거부 위치 안내', function (): void {
    T::same('', FieldSanitizer::sanitize(['kind' => 'link', 'default' => ''], 'javascript:alert(1)'), 'link 칸 거부 → 빈 값');
    T::same('/a', FieldSanitizer::sanitize(['kind' => 'link', 'default' => ''], '/a'), 'link 칸 허용');
    T::same('', FieldSanitizer::sanitize(['kind' => 'image', 'default' => ''], 'http://x.example/a.png'), 'image 칸 http 거부');
    $list = ['kind' => 'list', 'min' => 1, 'max' => 2, 'item' => ['label' => ['kind' => 'text', 'max' => 5, 'default' => ''], 'href' => ['kind' => 'link', 'default' => '']], 'default' => []];
    T::same([['label' => '', 'href' => '']], FieldSanitizer::sanitize($list, []), '하한 1 — 빈 목록이면 기본 항목 1개');
    T::same([['label' => 'abcde', 'href' => ''], ['label' => 'b', 'href' => '/b']],
        FieldSanitizer::sanitize($list, [['label' => 'abcdefg', 'href' => 'javascript:x'], ['label' => 'b', 'href' => '/b'], ['label' => 'c', 'href' => '/c']]),
        '항목마다 정제·상한 2로 자름');
    T::same([['label' => '', 'href' => '']], FieldSanitizer::sanitize($list, ['a' => 1]), '목록이 아니면 기본');
    T::same([['label' => 'x', 'href' => '']], FieldSanitizer::sanitize($list, ['bad', ['label' => 'x']]), '객체가 아닌 항목 버림');
    $fields = ['href' => ['kind' => 'link', 'default' => ''], 'src' => ['kind' => 'image', 'default' => ''], 'buttons' => $list];
    T::same(['href', 'src', 'buttons[1].href'], FieldSanitizer::rejectedLinks($fields, [
        'href' => 'javascript:alert(1)', 'src' => 'http://x/a.png',
        'buttons' => [['href' => '/ok'], ['href' => 'data:text/html,x'], ['href' => 'vbscript:x']],
    ]), '거부 위치(상한 밖 항목은 세지 않음)');
    T::same([], FieldSanitizer::rejectedLinks($fields, ['href' => '', 'src' => '  ']), '빈 값은 거부로 세지 않음');
});
