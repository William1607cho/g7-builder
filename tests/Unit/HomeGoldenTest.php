<?php

/*
 * Home golden: whether today's code gives the same bytes as `tests/golden/home.json`. Its `_about` entry says which code
 * it was taken from and how; that entry is left out, the rest is compared byte for byte. On a difference the differing
 * top-level keys are named. The fixed data is never edited by hand — when an intended change moves it, it is taken
 * again with the same function and every difference is checked against the CHANGELOG first.
 */

require_once dirname(__DIR__).'/golden/HomeGolden.php';

/** The fixed data without `_about`, encoded as g7b_home_golden_json() encodes, and the `_about` entry */
function g7b_home_golden_fixed(): array
{
    $doc = json_decode((string) file_get_contents(dirname(__DIR__).'/golden/home.json'), true, 512, JSON_THROW_ON_ERROR);
    $about = $doc['_about'] ?? null;
    unset($doc['_about']);

    return [json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", $about];
}

T::case('home golden: public and admin service results and cache keys give the same bytes as the fixed data', function (): void {
    [$want, $about] = g7b_home_golden_fixed();
    T::true(is_array($about) && is_string($about['taken_from'] ?? null) && is_string($about['how'] ?? null), 'the fixed data says what it was taken from and how');
    $now = g7b_home_golden_json();
    T::same(hash('sha256', $want), hash('sha256', $now), 'home golden sha256');

    if ($want !== $now) {
        $w = json_decode($want, true) ?? [];
        $g = json_decode($now, true) ?? [];
        $diff = [];
        foreach (array_unique([...array_keys($w), ...array_keys($g)]) as $k) {
            if (($w[$k] ?? null) !== ($g[$k] ?? null)) {
                $diff[] = $k;
            }
        }
        T::same([], $diff, 'differing top-level keys');
    }
});
