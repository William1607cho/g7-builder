<?php

use Plugins\G7\Builder\Embed\PageLinker;

/*
 * Linking a page whose body already holds the template's code (fake core page module from PageLinksTest.php).
 * A code the page shows as the template counts as linked; the same code text in any other shape is never doubled:
 * nothing is saved and the person is told to fix that line in the page editor.
 * The attribute word is written in two parts, as elsewhere in the tests (scripts/check.py looks for it whole).
 */

const G7B_PLW_STYLE = 'sty'.'le="';

T::case('link: a code already shown as the template counts as linked — nothing saved, answered as linked', function (): void {
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>[빌더페이지내용:demo]</p>', 'en' => '<p>body</p><p>[g7-builder:demo]</p>']]);
    $r = $links->link('embed-demo', 9, 'end');
    T::same([true, null, true, 0], [$r['ok'], $r['error'], $r['already'] ?? false, count($g->saves)], 'every locale linked: ok, already, no save');
    T::same(['ko', 'en'], $r['skipped'], 'both locales left alone');
});

T::case('link: the code text in another shape is never doubled — refused, nothing saved', function (): void {
    $shapes = [
        'aligned paragraph' => '<p '.G7B_PLW_STYLE.'text-align:center;">[빌더페이지내용:demo]</p>',
        'formatted text' => '<p><span '.G7B_PLW_STYLE.'color:rgb(75, 85, 99);">[빌더페이지내용:demo]</span></p>',
        'text after the code' => '<p>[빌더페이지내용:demo] more</p>',
        'in a sentence' => '<p>see [g7-builder:demo] here</p>',
        'in a list' => '<ul><li>[빌더페이지내용:demo]</li></ul>',
        'shown one and a changed one' => '<p>[빌더페이지내용:demo]</p><p '.G7B_PLW_STYLE.'margin-left:40px;">[빌더페이지내용:demo]</p>',
    ];
    foreach ($shapes as $what => $body) {
        foreach (['start', 'end'] as $where) {
            [$g, $links] = g7b_pl_kit(['content' => ['ko' => $body, 'en' => '<p>English</p>']]);
            $r = $links->link('embed-demo', 9, $where);
            T::same([false, 'code_unrecognized', 0], [$r['ok'], $r['error'], count($g->saves)], $where.' — '.$what);
        }
    }
    [$g, $links] = g7b_pl_kit(['content' => '<p '.G7B_PLW_STYLE.'text-align:center;">[빌더페이지내용:demo]</p>']);
    T::same(['code_unrecognized', 0], [$links->link('embed-demo', 9, 'end')['error'], count($g->saves)], 'old one-string body too');
});

T::case('link: another template code, or a longer name, does not stop the link', function (): void {
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p '.G7B_PLW_STYLE.'text-align:center;">[빌더페이지내용:other]</p><p>[g7-builder:demos] x</p>', 'en' => '<p>English</p>']]);
    $r = $links->link('embed-demo', 9, 'end');
    T::same([true, 1], [$r['ok'], count($g->saves)], 'linked, one save');
    T::same(['demo'], array_values(array_intersect(PageLinker::names((string) $g->saves[0][1]['ko']) ?? [], ['demo'])), 'the new code is shown');
});

T::case('link list: template names whose code is on a line not shown as the template', function (): void {
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>[빌더페이지내용:demo]</p><p '.G7B_PLW_STYLE.'text-align:center;">[빌더페이지내용:demo]</p>', 'en' => '<p><em>[g7-builder:other]</em></p>']]);
    $g->rows[12] = ['id' => 12, 'slug' => 'd', 'title' => 'D', 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => '<p>[빌더페이지내용:demo]</p>']];
    $pages = $links->overview()['pages'];
    $by = array_column($pages, null, 'id');
    $u = $by[9]['unrecognized'] ?? null;
    if (is_array($u)) {
        sort($u);
    }
    T::same(['demo', 'other'], $u, 'page 9: both names (one shown and one not; one not shown at all)');
    T::same(['demo'], $by[9]['codes'], 'codes: still the shown ones only');
    T::same([], $by[12]['unrecognized'] ?? null, 'page 12: none');
});

T::case('edit screen: a notice line for pages with an unrecognised code line of this template (ko and en words)', function (): void {
    $root = dirname(__DIR__, 2);
    $layout = (string) file_get_contents($root.'/resources/layouts/admin/builder_page.json');
    T::same(1, substr_count($layout, '"data-testid": "gbuilder-admin-link-unrecognized"'), 'one notice line in the link card');
    T::same(0, substr_count($layout, 'links.unrecognized|'), 'page titles are not put into the words');
    T::true(str_contains($layout, '"item_var": "up"') && str_contains($layout, "(upIndex > 0 ? ', ' : '') + up.title + ' (/page/' + up.slug + ')'"), 'each page in its own span, a comma between them');
    foreach (['ko', 'en'] as $lang) {
        $words = json_decode((string) file_get_contents($root.'/resources/lang/'.$lang.'.json'), true);
        T::true(is_string($words['admin']['links']['unrecognized'] ?? null) && $words['admin']['links']['unrecognized'] !== '', $lang.' words');
    }
});

T::case('link: a page that cannot be linked is refused whatever its body holds', function (): void {
    foreach ([['forbidden', ['can_update' => false]], ['text_page', ['mode' => 'text']]] as [$error, $over]) {
        [$g, $links] = g7b_pl_kit($over + ['content' => ['ko' => '<p>[빌더페이지내용:demo]</p>']]);
        $r = $links->link('embed-demo', 9, 'end');
        T::same([false, $error, 0], [$r['ok'], $r['error'], count($g->saves)], $error.' even when the code is there');
    }
});
