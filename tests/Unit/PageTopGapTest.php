<?php

/*
 * 1.0.3 linked page top gap: when the title is hidden and a general page's first piece is a template with drawn
 * sections, the page card and the body column around it lose their top padding (the site template's), so the first
 * section starts under the top bar as on the home page. The card keeps the wider top padding when the admin edit
 * button is there. A page that starts with text, or whose title shows, is not matched.
 * The pixel results in a browser are in tests/notes/page-top-gap.md.
 */

/**
 * @return array<string, string> selector => declarations (flattened). Rules inside @media / @layer blocks are read by
 *                               their bare selector too; a selector met twice fails the test (one would hide the other).
 */
function g7b_tg_rules(string $file): array
{
    $flat = (string) preg_replace('/\s+/', ' ', (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__, 2).'/'.$file)));
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $flat, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as $r) {
        $sel = trim($r[1]);
        $decls = array_filter(array_map('trim', explode(';', $r[2])), static fn (string $d): bool => $d !== '');
        $body = implode(' ', array_map(static fn (string $d): string => preg_replace('/^([-a-z]+)\s*:\s*/', '$1: ', $d).';', $decls));
        if (isset($out[$sel]) && str_contains($sel, 'gbuilder-embed-bundle')) {
            T::same(null, $sel, $file.' — selector met twice');
        }
        $out[$sel] = $body;
    }

    return $out;
}

const G7B_TG_CARD = '[class~="rounded-lg"][class~="shadow"]';
const G7B_TG_HIDDEN = '[data-testid="gbuilder-embed-bundle"] .gbuilder-ht';
const G7B_TG_FIRST = '[data-testid="gbuilder-embed-bundle"]:not([data-testid^="gbuilder-embed-"] ~ *) [data-testid^="gbuilder-sec-"]';
const G7B_TG_BUTTON = ':has(> div:not([data-testid]) a[href*="/admin/pages/"])';

T::case('CSS — title hidden and the first piece a template with sections: card top padding 0 (not with the edit button), body column top padding 0', function (): void {
    $card = G7B_TG_CARD.':has('.G7B_TG_HIDDEN.'):has(> '.G7B_TG_FIRST.'):not('.G7B_TG_BUTTON.')';
    $column = 'div:has(> div > '.G7B_TG_CARD.' '.G7B_TG_HIDDEN.'):has(> div > '.G7B_TG_CARD.' > '.G7B_TG_FIRST.')';
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $file) {
        $rules = g7b_tg_rules($file);
        T::same('padding-top: 0 !important;', $rules[$card] ?? null, $file.' — card');
        T::same('padding-top: 0 !important;', $rules[$column] ?? null, $file.' — body column');
        // the edit button rule is still there and unchanged
        T::same('padding-top: 3rem !important;', $rules[G7B_TG_CARD.':has('.G7B_TG_HIDDEN.')'.G7B_TG_BUTTON] ?? null, $file.' — edit button rule');
        // no other rule sets a top padding on the card or around it
        $n = 0;
        foreach ($rules as $sel => $body) {
            if (str_contains($body, 'padding-top') && str_contains($sel, G7B_TG_CARD)) {
                $n++;
            }
        }
        T::same(3, $n, $file.' — three top padding rules on the card or around it');
    }
});

T::case('CSS — every zero top padding rule needs the hidden title, the first-piece template with sections, and (card) no edit button', function (): void {
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $file) {
        $zero = 0;
        foreach (g7b_tg_rules($file) as $sel => $body) {
            if (preg_match('/(^|\s)padding-top: 0( !important)?;/', $body) !== 1) {
                continue;
            }
            $zero++;
            T::true(str_contains($sel, G7B_TG_HIDDEN), $file.' — hidden title needed: '.$sel);
            // an earlier piece (text first) leaves the template piece out
            T::true(str_contains($sel, G7B_TG_FIRST), $file.' — first piece with sections needed: '.$sel);
            if (str_starts_with($sel, G7B_TG_CARD)) {
                T::true(str_contains($sel, ':not('.G7B_TG_BUTTON.')'), $file.' — card rule leaves the edit button case out');
            }
        }
        T::same(2, $zero, $file.' — two zero top padding rules');
    }
});
