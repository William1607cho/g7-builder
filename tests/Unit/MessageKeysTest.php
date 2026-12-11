<?php

/*
 * Every server message key written out in the plugin code (`'messages.<key>'`) is in both server
 * message files — an API answer never carries an untranslated key. Keys built at run time ('messages.'.$x) are covered
 * by their own tests.
 */

T::case('written-out server message keys exist in lang/ko and lang/en', function (): void {
    $root = dirname(__DIR__, 2);
    $ko = require $root.'/lang/ko/messages.php';
    $en = require $root.'/lang/en/messages.php';
    $used = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src')) as $f) {
        if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
            preg_match_all("/'messages\\.([a-z0-9_]+)'/", (string) file_get_contents($f->getPathname()), $m);
            foreach ($m[1] as $key) {
                // a prefix completed at run time ('messages.link_'.$error) is not a key
                if (! str_ends_with($key, '_')) {
                    $used[$key] = true;
                }
            }
        }
    }
    ksort($used);
    T::true(count($used) >= 20, 'keys found ('.count($used).')');
    T::same([], array_values(array_filter(array_keys($used), static fn (string $k): bool => ! isset($ko[$k]))), 'missing in ko');
    T::same([], array_values(array_filter(array_keys($used), static fn (string $k): bool => ! isset($en[$k]))), 'missing in en');
    T::true(isset($ko['slot_saved'], $ko['slot_reset'], $ko['slot_empty']), 'preset slot answers');
});
