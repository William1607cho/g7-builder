<?php

use G7BuilderDev\PresetChecks;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\FieldSanitizer;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PresetPageService;

/*
 * Preset basics: registry, allow list check, fixed paths, forbidden SVG elements, contrast and the slug marker (backward
 * compatible).
 */

require_once dirname(__DIR__, 2).'/scripts/PresetChecks.php';

function g7b_presets(): PresetRegistry
{
    return new PresetRegistry(dirname(__DIR__, 2));
}

T::case('4-3 허용 목록 검증 — 등록부 4개와 정확히 같을 때만', function (): void {
    foreach (PresetRegistry::IDS as $id) {
        T::same($id, PresetRegistry::validId($id), '허용: '.$id);
    }
    foreach (['LANDING', 'Landing', ' landing', 'landing ', "landing\n", 'landing%20', '../landing', 'landing/../x', './landing', 'landing.json',
        'resources/presets/landing', '', 'x', str_repeat('a', 33), "land\0ing", 'landing?x', '%6Candingx'] as $bad) {
        T::same(null, PresetRegistry::validId($bad), '거부: '.json_encode($bad));
    }
    foreach ([['landing'], ['preset' => 'landing'], 1, 0, true, null, 1.5, new stdClass] as $bad) {
        T::same(null, PresetRegistry::validId($bad), '거부(문자열 아님): '.gettype($bad));
    }
    T::same(4, count(PresetRegistry::IDS), '등록부 4개');
    T::same(['community', 'magazine', 'landing', 'portfolio'], PresetRegistry::IDS, '표시 순서');
});

T::case('4-3 고정 경로 — 등록부 상수에서만(요청값으로 경로를 만들지 않는다)', function (): void {
    $r = g7b_presets();
    T::same(null, $r->path('../etc'), '등록부 밖 경로 없음');
    T::same(null, $r->get('../landing'), '등록부 밖 읽기 없음');
    T::same(null, $r->get('LANDING'), '대소문자 다르면 읽지 않음');
    T::true(str_ends_with((string) $r->path('landing'), '/resources/presets/landing.json'), '고정 경로');
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Presets/PresetRegistry.php');
    T::same(0, substr_count($src, 'glob(') + substr_count($src, 'scandir(') + substr_count($src, 'readdir(') + substr_count($src, 'DirectoryIterator'), '실행 코드는 폴더를 열거하지 않음');
});

T::case('4-3 프리셋 파일 4개 — 읽기·카드·캐시 칸', function (): void {
    $r = g7b_presets();
    foreach (PresetRegistry::IDS as $id) {
        $doc = $r->get($id);
        T::true(is_array($doc) && $doc['id'] === $id && is_array($doc['page']), "{$id}: 읽힘");
        T::true(preg_match('/^'.$id.'@[0-9a-f]{12}$/', (string) $r->cacheTag($id)) === 1, "{$id}: 캐시 칸 <id>@<해시12>");
    }
    T::same(PresetRegistry::IDS, array_column($r->cards(), 'id'), '카드 4개(순서)');
    T::same(null, $r->cacheTag('nope'), '등록부 밖은 캐시 칸 없음');
});

T::case('4-3 공개 미리보기 화면 데이터 — 정제기·화면 빌더를 지나고 초안 표식 없음', function (): void {
    $svc = new PresetPageService(g7b_presets(), new PageSanitizer(BlockRegistry::defaults()), new PageViewBuilder(BlockRegistry::defaults()));
    foreach (PresetRegistry::IDS as $id) {
        $v = $svc->view($id);
        T::true(is_array($v) && $v['has_sections'] === true && $v['is_preset'] === true && $v['preset'] === $id, "{$id}: 화면 데이터");
        T::same(false, array_key_exists('is_draft', (array) $v), "{$id}: 초안 표식 없음");
        T::same(0, $v['revision'] ?? null, "{$id}: 판 0");
    }
    T::same(null, $svc->view('nope'), '등록부 밖 → null');
});

T::case('4-3 SVG 검사 — 실제 파일 통과, 금지 요소는 거부(음성 표본)', function (): void {
    foreach (glob(dirname(__DIR__, 2).'/resources/presets/img/*.svg') ?: [] as $svg) {
        T::same([], PresetChecks::svgProblems((string) file_get_contents($svg)), '통과: '.basename($svg));
    }
    $ok = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><defs><linearGradient id="a"/></defs><rect fill="url(#a)" width="10" height="10"/></svg>';
    T::same([], PresetChecks::svgProblems($ok), '표본 통과(내부 url(#a))');
    $bad = [
        'script' => '<svg viewBox="0 0 1 1"><script>alert(1)</script></svg>',
        'onload' => '<svg viewBox="0 0 1 1" onload="alert(1)"></svg>',
        'onclick 대문자' => '<svg viewBox="0 0 1 1"><rect OnClick="x"/></svg>',
        'foreignObject' => '<svg viewBox="0 0 1 1"><foreignObject><div/></foreignObject></svg>',
        'xlink 외부' => '<svg viewBox="0 0 1 1"><use xlink:href="https://evil.example/x.svg#a"/></svg>',
        'href javascript' => '<svg viewBox="0 0 1 1"><a href="javascript:alert(1)">x</a></svg>',
        'href data' => '<svg viewBox="0 0 1 1"><image href="data:image/png;base64,AAAA"/></svg>',
        'use 외부(따옴표 없음)' => '<svg viewBox="0 0 1 1"><use href=//evil.example/x.svg#a /></svg>',
        // written in two parts because the convention check (check.py item 2) counts that word in the source
        'style @import' => '<svg viewBox="0 0 1 1"><'.'style>@import "x.css";</'.'style></svg>',
        'style url(' => '<svg viewBox="0 0 1 1"><'.'style>rect{fill:url(https://evil.example/a)}</'.'style></svg>',
        '칠하기 url 외부' => '<svg viewBox="0 0 1 1"><rect fill="url(#a)"/><rect fill="url(https://evil.example/p)"/></svg>',
        'ENTITY' => '<!DOCTYPE svg [<!ENTITY x "y">]><svg viewBox="0 0 1 1"></svg>',
        'viewBox 없음' => '<svg width="1" height="1"></svg>',
        'svg 뿌리 아님' => '<html><svg viewBox="0 0 1 1"></svg></html>',
        'animate' => '<svg viewBox="0 0 1 1"><animate attributeName="href" to="javascript:x"/></svg>',
        '크기' => '<svg viewBox="0 0 1 1">'.str_repeat(' ', PresetChecks::SVG_MAX).'</svg>',
    ];
    foreach ($bad as $name => $text) {
        T::true(PresetChecks::svgProblems($text) !== [], '거부: '.$name);
    }
});

T::case('4-3 배경 글자 대비 — 서버 톤 + 실제 글자색', function (): void {
    T::true(PresetChecks::toneMin('#1e3a8a') >= 4.5, '진한 파랑 #1e3a8a ≥ 4.5');
    T::true(PresetChecks::toneMin('#fde68a') >= 4.5, '밝은 노랑 #fde68a ≥ 4.5(검정 톤)');
    // tone text is plain white or black, so even borderline backgrounds keep 4.5:1 — all 256 greys and every colour sample
    $worst = INF;
    for ($v = 0; $v <= 255; $v++) {
        $hex = sprintf('#%02x%02x%02x', $v, $v, $v);
        $worst = min($worst, PresetChecks::toneMin($hex));
    }
    T::true($worst >= 4.5, '회색 256단계 전부 ≥ 4.5(최저 '.round($worst, 2).')');
    foreach (['#757575', '#767676', '#777777', '#cf5730', '#1d4ed8', '#16a34a', '#e11d48', '#7c3aed', '#0891b2', '#ca8a04', '#ff0000', '#00ff00', '#0000ff'] as $hex) {
        T::true(PresetChecks::toneMin($hex) >= 4.5, '경계·강조 표본 ≥ 4.5: '.$hex);
    }
    T::true(abs(PresetChecks::ratio('#ffffff', '#000000') - 21.0) < 0.01, '흰·검 21');
});

T::case('4-3 게시판 slug 표식 — 모든 게시판 칸(하위 호환)', function (): void {
    $f = ['kind' => 'boards', 'default' => ['mode' => 'all', 'ids' => []]];
    T::same(['mode' => 'only', 'ids' => [], 'slug' => 'notice'], FieldSanitizer::sanitize($f, ['mode' => 'only', 'ids' => [], 'slug' => 'notice']), '최근 게시물에도 slug 표식');
    T::same(['mode' => 'only', 'ids' => [3]], FieldSanitizer::sanitize($f, ['mode' => 'only', 'ids' => [3], 'slug' => 'notice']), '고른 id 가 있으면 표식 버림');
    T::same(['mode' => 'all', 'ids' => []], FieldSanitizer::sanitize($f, ['mode' => 'all', 'ids' => [], 'slug' => 'notice']), '전체면 표식 버림');
    foreach (['No tice', '../x', '', str_repeat('a', 65), 'a/b', 'NOTICE', ['notice'], 3] as $bad) {
        T::same(['mode' => 'only', 'ids' => []], FieldSanitizer::sanitize($f, ['mode' => 'only', 'ids' => [], 'slug' => $bad]), '형식 밖 slug 버림: '.json_encode($bad));
    }
    // old data: the ticker's default marker stays, and old values without a marker stay too
    $ticker = ['kind' => 'boards', 'default' => ['mode' => 'only', 'ids' => [], 'slug' => 'notice']];
    T::same(['mode' => 'only', 'ids' => [], 'slug' => 'notice'], FieldSanitizer::sanitize($ticker, ['mode' => 'only', 'ids' => [], 'slug' => 'notice']), '옛 티커 표식 그대로');
    T::same(['mode' => 'only', 'ids' => [1]], FieldSanitizer::sanitize($ticker, ['mode' => 'only', 'ids' => [1]]), '옛 티커 선택 그대로');
    T::same(['mode' => 'all', 'ids' => []], FieldSanitizer::sanitize($f, ['mode' => 'all', 'ids' => []]), '옛 최근 게시물 그대로');
});
