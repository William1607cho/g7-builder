<?php

/*
 * 0.9.0: on a general page that holds builder template code, the page's text card (the template's white card around
 * the title and body) loses its background, border, shadow and rounded corners — builder sections leave the body column
 * and would otherwise sit on a narrow white strip. The card keeps its padding, so the title and paragraphs keep their
 * side inset. Detection is pure CSS: the card is an element with the template classes `rounded-lg` and `shadow` that
 * contains a builder template segment (`data-testid="gbuilder-embed-bundle"`, rendered only when the page body holds
 * builder code) with at least one section in it. Pages without builder code, and empty segments (unknown or unpublished
 * template), keep the card.
 */

/** @return string the builder CSS rule body for the page card, or '' */
function g7b_pc_rule(string $file): string
{
    $flat = preg_replace('/\s+/', ' ', (string) file_get_contents(dirname(__DIR__, 2).'/'.$file));
    // a section node inside a template segment — an empty segment (unknown name, nothing published) keeps the card
    $sel = '[class~="rounded-lg"][class~="shadow"]:has([data-testid="gbuilder-embed-bundle"] [data-testid^="gbuilder-sec-"])';
    // the build has no space before `{`
    $at = strpos($flat, $sel.' {');
    $at = $at === false ? strpos($flat, $sel.'{') : $at;
    if ($at === false) {
        return '';
    }
    $open = strpos($flat, '{', $at + strlen($sel)) + 1;

    return trim(substr($flat, $open, strpos($flat, '}', $open) - $open));
}

T::case('글 카드 — 빌더 코드가 든 페이지만: 배경·테두리·그림자·둥근 모서리 없앰(원본·빌드)', function (): void {
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $file) {
        $rule = g7b_pc_rule($file);
        T::true($rule !== '', $file.' — 카드 규칙 있음');
        foreach (['background: transparent !important', 'box-shadow: none !important', 'border-color: transparent !important', 'border-radius: 0 !important'] as $decl) {
            T::true(g7b_css_has($rule, $decl), $file.' — '.$decl);
        }
        T::same(false, str_contains($rule, 'padding'), $file.' — 안쪽 여백은 그대로(제목·문단 옆 여백 유지)');
        T::same(false, str_contains($rule, 'width') && ! str_contains($rule, 'border-width'), $file.' — 폭은 바꾸지 않음');
    }
});

T::case('글 카드 — 규칙은 층 밖(템플릿 유틸리티보다 앞섬), 판정 표식은 빌더 템플릿 조각에만 붙음', function (): void {
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    $at = strpos($css, '[class~="rounded-lg"][class~="shadow"]:has([data-testid="gbuilder-embed-bundle"] [data-testid^="gbuilder-sec-"])');
    $before = substr($css, 0, (int) $at);
    T::true($at !== false, '빌드 CSS 에 있음');
    T::same(0, substr_count($before, '{') - substr_count($before, '}'), '중괄호 깊이 0');
    $ext = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/page-show.json');
    T::true(str_contains($ext, '"if": "{{(page?.data?.gbuilder_embed?.segments?.length ?? 0) > 0}}"'), '조각 노드는 빌더 코드가 있을 때만');
    T::true(str_contains($ext, '"data-testid": "{{\'gbuilder-embed-\' + seg.type}}"'), '조각 표식 = gbuilder-embed-<종류>(bundle 은 템플릿 조각)');
});
