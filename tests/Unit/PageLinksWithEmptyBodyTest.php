<?php

/*
 * Linking a page whose body is empty (fake core page module from PageLinksTest.php): the page's locales are the
 * ones with a title (`locales`); each of them with an empty body gets the code paragraph alone.
 */

T::case('link an empty page: the code paragraph alone in every locale with a title', function (): void {
    $code = '<p>[빌더페이지내용:demo]</p>';
    foreach (['end', 'start'] as $where) {
        // a new page: no body at all (the module keeps null; the gateway gives an empty string)
        [$g, $links] = g7b_pl_kit(['content' => '', 'locales' => ['ko']]);
        $r = $links->link('embed-demo', 9, $where);
        T::same([true, null, 1], [$r['ok'], $r['error'], count($g->saves)], $where.': linked, one save');
        T::same(['ko' => $code], $g->saves[0][1], $where.': ko only, the code alone');

        [$g, $links] = g7b_pl_kit(['content' => '', 'locales' => ['ko', 'en']]);
        T::true($links->link('embed-demo', 9, $where)['ok'], $where.': two locales');
        T::same(['ko' => $code, 'en' => $code], $g->saves[0][1], $where.': both locales with a title');
    }
});

T::case('link: a page with text in some locale leaves its empty locales as they are', function (): void {
    $code = '<p>[빌더페이지내용:demo]</p>';
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>text</p>', 'en' => null, 'ja' => ''], 'locales' => ['ko', 'en']]);
    $r = $links->link('embed-demo', 9, 'end');
    T::same([true, 1], [$r['ok'], count($g->saves)], 'linked');
    T::same(['ko' => '<p>text</p>'.$code, 'en' => null, 'ja' => ''], $g->saves[0][1], 'ko at the end, en (title, no body) and ja as they were');
    T::same(['en', 'ja'], $r['skipped'], 'en and ja left alone');
    $again = $links->link('embed-demo', 9, 'end');
    T::same([true, true, 1], [$again['ok'], $again['already'] ?? false, count($g->saves)], 'again: already linked, no save');

    // a locale with a title missing from the body object altogether is not added
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>text</p>'], 'locales' => ['ko', 'en']]);
    $r = $links->link('embed-demo', 9, 'start');
    T::same([true, []], [$r['ok'], $r['skipped']], 'linked, no locale to leave');
    T::same(['ko' => $code.'<p>text</p>'], $g->saves[0][1], 'no en added');

    // every locale empty (null, missing, blank): each locale with a title gets the code alone
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => null, 'ja' => '  '], 'locales' => ['ko', 'en']]);
    T::true($links->link('embed-demo', 9, 'end')['ok'], 'linked');
    T::same(['ko' => $code, 'ja' => '  ', 'en' => $code], $g->saves[0][1], 'ko and en the code alone, ja (no title) as it was');
});

T::case('link an empty page: refusals stay (edit right, text page), and no locale at all is still "no body"', function (): void {
    foreach ([['forbidden', ['can_update' => false]], ['text_page', ['mode' => 'text']]] as [$error, $over]) {
        [$g, $links] = g7b_pl_kit($over + ['content' => '', 'locales' => ['ko']]);
        T::same([$error, 0], [$links->link('embed-demo', 9, 'end')['error'], count($g->saves)], $error.' — nothing saved');
    }
    [$g, $links] = g7b_pl_kit(['content' => '', 'locales' => []]);
    T::same(['no_body', 0], [$links->link('embed-demo', 9, 'end')['error'], count($g->saves)], 'no title locale, no body: no_body');
});

T::case('link: the added code is a new code of the page', function (): void {
    $bodies = [
        'empty page' => [['content' => '', 'locales' => ['ko', 'en']], ''],
        'locale without body' => [['content' => ['ko' => '<p>text</p>', 'en' => null], 'locales' => ['ko', 'en']], ['ko' => '<p>text</p>', 'en' => null]],
        'page with text' => [['content' => ['ko' => '<p>text</p>'], 'locales' => ['ko']], ['ko' => '<p>text</p>']],
    ];
    foreach ($bodies as $what => [$over, $old]) {
        [$g, $links] = g7b_pl_kit($over);
        T::true($links->link('embed-demo', 9, 'end')['ok'], $what.': linked');
        $new = $g->saves[0][1];
        T::same(['demo'], \Plugins\G7\Builder\Embed\CodeGuard::refused($old, $new, false), $what.': counted as added (1)');
        T::same([], \Plugins\G7\Builder\Embed\CodeGuard::refused($old, $new, true), $what.': counted as added (2)');
    }
});

T::case('link saves through the page module', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Support/PageLinks.php');
    T::same(1, substr_count($src, '$this->pages->saveContent('), 'one save call, through the page gateway');
    T::same(0, preg_match('/DB::|->update\(|->save\(\)|Page::query/', $src), 'no other write');
});
