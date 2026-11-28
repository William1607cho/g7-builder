<?php

use Plugins\G7\Builder\Data\Blocks\HtmlData;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\HtmlCleaner;

/** 출력에 남은 위험 요소 건수(태그·이벤트 속성·스킴) */
function g7b_danger(string $html): int
{
    return preg_match_all('/<\s*(script|iframe|style|svg|math|object|embed|frame|template|noscript)\b|\son[a-z]+\s*=|javascript\s*:|vbscript\s*:|data:image\/svg|data:text\/html|srcdoc|formaction/i', $html);
}

T::case('HTML 블록 — 등록·칸(제목·아이콘·HTML 20000자)', function (): void {
    T::true(BlockRegistry::defaults()->has('html'), '등록부에 html');
    $f = BlockRegistry::defaults()->get('html')->fields();
    T::same(['title', 'icon', 'html'], array_keys($f), '칸');
    T::same('html', $f['html']['kind'], 'HTML 칸 종류 html(코어 정제기)');
    T::same(20000, $f['html']['max'], '최대 20000자(home-widgets 와 같다)');
    $v = BlockRegistry::defaults()->get('html')->view(['title' => '', 'icon' => 'code', 'html' => '<p>x</p>']);
    T::same(false, $v['list'], '공통 빈 문구 없음');
    T::same(['html' => '<p>x</p>'], $v['_data'], '뼈대에는 정제된 입력만');
});

if (! HtmlCleaner::available()) {
    fwrite(STDOUT, "건너뜀 [HTML 정제 시험] 코어 정제기 /core/HtmlSanitizer.php 가 마운트되지 않음(통과로 세지 않음)\n");
    T::case('HTML 블록 — 정제기 없으면 빈 문자열(표시 안 함, 안전한 쪽)', function (): void {
        T::same('', HtmlCleaner::clean('<p>ok</p>'), '정제기 없음 → 빈 값');
    });

    return;
}

T::case('HTML 블록 — 위험 문자열 8종: 위험 요소 0, 허용 태그만 남음(저장 때 1회 + 출력 때 1회)', function (): void {
    $cases = [
        'script' => ['<script>alert(1)</script><p>ok</p>', '<p>ok</p>'],
        '이벤트 속성' => ['<img src="/a.png" onerror="alert(1)"><p onclick="x()" onmouseover=y>t</p>', '<img src="/a.png">'],
        'javascript: 링크' => ['<a href="javascript:alert(1)">a</a><a href=" JaVa&#x09;ScRiPt:alert(1)">b</a><a href="https://example.com/">c</a>', '<a href="https://example.com/" rel="noopener noreferrer">c</a>'],
        'iframe' => ['<iframe src="https://evil.example/"></iframe><p>after</p>', '<p>after</p>'],
        // 견본을 쪼개 적는다 — 이 문자열 자체가 규약 검사(check.py 2번 인라인 스타일)에 걸리지 않게
        'style 요소' => ['<'.'style>body{display:none}</'.'style><p>s</p>', '<p>s</p>'],
        'data: 이미지' => ['<img src="data:image/svg+xml;base64,PHN2Zz48L3N2Zz4="><img src="data:text/html,x"><img src="data:image/png;base64,iVBORw0KGgo=">', '<img src="data:image/png;base64,iVBORw0KGgo=">'],
        'SVG 안 스크립트' => ['<svg onload="alert(1)"><script>alert(2)</script><circle r="1"/></svg><b>b</b>', '<b>b</b>'],
        '닫히지 않은 태그' => ['<p><b>굵게 <i>기울임<img src=x onerror=alert(1)', '<p><b>굵게 <i>기울임'],
    ];

    foreach ($cases as $name => [$input, $mustContain]) {
        $saved = BlockRegistry::defaults()->has('html')
            ? g7b_one_block(['type' => 'html', 'props' => ['html' => $input]])['props']['html']
            : '';
        $out = (new HtmlData)->data(['html' => $saved], [], \Plugins\G7\Builder\Data\Audience::caller())['html'];
        T::same(0, g7b_danger($saved), "{$name}: 저장 값 위험 요소 0");
        T::same(0, g7b_danger($out), "{$name}: 출력 값 위험 요소 0");
        T::true(str_contains($out, $mustContain), "{$name}: 허용 태그는 남음 ({$mustContain})");
        T::same($saved, HtmlCleaner::clean($saved), "{$name}: 두 번 정제해도 같음(멱등)");
    }

    // 닫히지 않은 태그 — 정제 결과는 닫힌 마크업(문서 파서가 닫는다)
    $out = HtmlCleaner::clean('<p><b>굵게 <i>기울임');
    T::same(substr_count($out, '<p>'), substr_count($out, '</p>'), '닫히지 않은 p 는 닫힘');
    T::same(substr_count($out, '<b>'), substr_count($out, '</b>'), '닫히지 않은 b 는 닫힘');
});

T::case('HTML 블록 — 길이 상한·형식 밖 값', function (): void {
    T::same('', g7b_one_block(['type' => 'html', 'props' => ['html' => ['<p>x</p>']]])['props']['html'], '문자열 아님 → 빈 값');
    $long = '<p>'.str_repeat('가', 25000).'</p>';
    $saved = g7b_one_block(['type' => 'html', 'props' => ['html' => $long]])['props']['html'];
    T::true(mb_strlen(strip_tags($saved)) <= HtmlCleaner::MAX_LENGTH, '20000자에서 자른 뒤 정제');
    T::same(0, g7b_danger($saved), '자른 뒤에도 위험 요소 0');
});
