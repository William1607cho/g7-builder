<?php

/*
 * The home overlay holds a wait box while the builder data source has not answered yet — the footer starts
 * below the first screen instead of being pushed down when the sections arrive. While the box is there the footer is
 * hidden (at most 3 s), so a home without published sections (or a failed request) does not move the footer either when
 * the box goes away. The page-show overlay (data comes with the page response) has no box.
 */

function g7b_wait_box_overlay(): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/home.json'), true);
}

T::case('home overlay: the wait box next to the builder root, shown only before the data source answers', function (): void {
    $components = g7b_wait_box_overlay()['injections'][0]['components'] ?? [];
    T::same(['gbuilder_root', 'gbuilder_wait'], array_column($components, 'id'), 'root first (page-show generator reads it), then the box');
    $box = $components[1] ?? [];
    T::same('{{gbuilder_page === undefined}}', $box['if'] ?? null, 'only while the data source has no value yet (an error gives the fallback)');
    T::same(['className' => 'gbuilder-wait', 'data-testid' => 'gbuilder-wait', 'aria-hidden' => 'true'], $box['props'] ?? null, 'box props');
    T::same(false, isset($box['children']) || isset($box['text']), 'empty box');
});

T::case('page-show overlay has no wait box', function (): void {
    $json = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/page-show.json');
    T::same(0, substr_count($json, 'gbuilder-wait') + substr_count($json, 'gbuilder_wait'), 'no box in page-show');
});

T::case('home wait box CSS: box height and footer hidden while it is there (at most 3 s)', function (): void {
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $f) {
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/'.$f);
        T::true(g7b_css_has($css, '.gbuilder-wait { min-height: 100vh'), $f.': box height');
        T::true((bool) preg_match('/body:has\(\.gbuilder-wait\) footer:not\(:is\(article, ?section, ?aside, ?nav\) footer\),/', $css), $f.': the page\'s own footer only, and only while the box is there');
        T::true(str_contains($css, 'gbuilder-wait-footer 3s'), $f.': at most 3 s');
    }
});

T::case('home wait box CSS: other home content after the builder (later siblings of the box) is hidden while the box is there', function (): void {
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $f) {
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/'.$f);
        $sel = strpos($css, '.gbuilder-wait ~ *');
        T::true($sel !== false, $f.': later siblings selector');
        $rule = $sel === false ? '' : substr($css, $sel, (int) strpos($css, '}', $sel) - $sel);
        T::true(str_contains($rule, 'gbuilder-wait-footer 3s'), $f.': the same at most 3 s animation as the footer');
    }
});

T::case('home wait box, bot evaluator: with the data the box is not drawn', function (): void {
    if (! class_exists(\App\Seo\ExpressionEvaluator::class)) {
        fwrite(STDOUT, "건너뜀 [홈 자리 잡기 상자 봇 식] 코어 평가기 없음\n");

        return;
    }
    $ev = new \App\Seo\ExpressionEvaluator;
    $got = $ev->evaluate('{{gbuilder_page === undefined}}', ['gbuilder_page' => ['data' => ['has_sections' => true]]]);
    T::true(in_array($got, ['false', '', '0'], true), 'bot (data in context): box condition false ('.var_export($got, true).')');
});
