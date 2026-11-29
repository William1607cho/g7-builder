<?php

use Plugins\G7\Builder\Embed\BodySplitter;
use Plugins\G7\Builder\Schema\HtmlCleaner;

/*
 * `page/show` overlay 구조와 정제 우회 시험. ckeditor 판정 식의 봇 평가기 평가는 PageShowCkGuardTest, 사람 화면 평가기는 저장소 밖 검사 묶음.
 */

/** @return array<string, mixed> */
function g7b_page_show(): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/page-show.json'), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * 조건에 맞는 노드를 모두 모은다.
 *
 * @return list<array<string, mixed>>
 */
function g7b_nodes(mixed $v, Closure $pred): array
{
    $out = [];
    if (is_array($v)) {
        if ($pred($v)) {
            $out[] = $v;
        }
        foreach ($v as $child) {
            $out = array_merge($out, g7b_nodes($child, $pred));
        }
    }

    return $out;
}

T::case('2b 5-3 overlay — page/show 의 page_html_content 를 replace(원래 모양 노드 + 조각 반복), priority 90', function (): void {
    $o = g7b_page_show();
    T::same('page/show', $o['target_layout'], '대상 레이아웃');
    T::same(90, $o['priority'], 'priority(홈 overlay 와 같음)');
    T::same(1, count($o['injections']), '주입 1개');
    $inj = $o['injections'][0];
    T::same(['page_html_content', 'replace', 2], [$inj['target_id'], $inj['position'], count($inj['components'])], '대상·위치·노드 수');
    $host = $inj['components'][0];
    $props = ['content' => "{{page?.data?.content ?? ''}}", 'isHtml' => "{{(page?.data?.content_mode ?? 'html') === 'html'}}", 'className' => 'text-gray-700 dark:text-gray-300'];
    T::same(['page_html_content', 'extension_point', 'html_content', $props], [$host['id'], $host['type'], $host['name'], $host['props']], '원래 확장점 노드와 같은 id·종류·이름·props');
    T::same([['type' => 'composite', 'name' => 'HtmlContent', 'props' => $props]], $host['default'], '기본값도 같음');
    T::same(false, array_key_exists('data_sources', $o), '데이터 소스를 더하지 않음(페이지 응답 하나로 그림)');
});

T::case('2b 5-3 정제 경로 — seg.html 은 HtmlContent(isHtml 참)의 content 로만 간다', function (): void {
    $uses = g7b_nodes(g7b_page_show(), static fn (array $n): bool => str_contains((string) json_encode($n['props'] ?? null), 'seg.html'));
    T::same(2, count($uses), 'seg.html 쓰는 노드 2개(ckeditor 켜짐·꺼짐)');
    foreach ($uses as $n) {
        T::same(['HtmlContent', true, "{{seg.html ?? ''}}"], [$n['name'], $n['props']['isHtml'], $n['props']['content']], '같은 컴포넌트·같은 칸');
        T::same(['content', 'isHtml', 'className'], array_keys($n['props']), '정제 설정을 바꾸는 칸 없음(purifyConfig 등)');
    }
    $raw = g7b_nodes(g7b_page_show(), static fn (array $n): bool => isset($n['props']) && is_array($n['props']) && (array_key_exists('dangerouslySetInnerHTML', $n['props']) || array_key_exists('purifyConfig', $n['props']) && ($n['name'] ?? '') !== 'HtmlContent'));
    T::same([], $raw, '정제를 건너뛰는 칸 0');
});

if (! HtmlCleaner::available()) {
    fwrite(STDOUT, "건너뜀 [2b 정제 우회 시험] 코어 정제기 /core/HtmlSanitizer.php 가 마운트되지 않음(통과로 세지 않음)\n");

    return;
}

T::case('2b 5-6 정제 우회 — 본문 조각의 script·on*·javascript: 는 코어 정제기를 지나면 0', function (): void {
    $body = '<p>앞 <a href="javascript:alert(1)">x</a></p><script>alert(1)</script>'
        .'<p>[빌더페이지내용:probe]</p><img src="/a.png" onerror="alert(2)">'
        .'<p onclick="alert(3)">[빌더페이지내용:probe]</p><p>[g7-builder:probe]</p><iframe src="https://evil.example/"></iframe><p>뒤</p>';
    $segments = BodySplitter::split($body);
    T::same(['html', 'bundle', 'html', 'bundle', 'html'], array_column($segments ?? [], 'type'), '속성 있는 코드 문단은 html 조각에 남음');
    foreach ($segments as $i => $s) {
        if ($s['type'] !== 'html') {
            continue;
        }
        T::true(g7b_danger($s['html']) > 0, "조각 {$i}: 정제 전에는 위험 요소가 있음(시험 자료 확인)");
        T::same(0, g7b_danger(HtmlCleaner::clean($s['html'])), "조각 {$i}: 정제 뒤 위험 요소 0");
    }
    $joined = implode('', array_map(static fn ($s) => $s['type'] === 'html' ? HtmlCleaner::clean($s['html']) : '', $segments));
    T::true(str_contains($joined, '앞') && str_contains($joined, '뒤'), '글자는 남음');
});
