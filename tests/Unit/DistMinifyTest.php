<?php

/*
 * The public CSS and JS (`dist/`) are made smaller — comments out (a short notice kept), indentation and blank
 * lines out. The JS keeps its line breaks (no reliance on automatic semicolons changes). Same input, same bytes.
 * The JS pass is `scripts/JsMinify.php` (used by build-icons.php); the CSS pass is in build-css.mjs.
 */

require_once dirname(__DIR__, 2).'/scripts/JsMinify.php';

T::case('JS pass: comments out, strings / regular expressions / template literals kept', function (): void {
    $src = implode("\n", [
        '/*',
        ' * header',
        ' */',
        '(function () {',
        "    'use strict';",
        '    // a line comment',
        "    var a = 'x // not a comment /* nor this */';",
        '    var b = "y /* z */";',
        '    var re = /^\/api\/[a-z]{2}$/; /* after */',
        '    var c = a.length / 2 / 1; // division',
        '    var t = `tpl // ${a + `in ${b}`} /* kept */`;',
        '',
        '    if (re.test(a)) { return c; } // end',
        '    var d = x => /a\/b/.test(x);',
        '    return typeof /x/ === "object";',
        '})();',
    ]);
    $want = implode("\n", [
        '(function () {',
        "'use strict';",
        "var a = 'x // not a comment /* nor this */';",
        'var b = "y /* z */";',
        'var re = /^\/api\/[a-z]{2}$/;',
        'var c = a.length / 2 / 1;',
        'var t = `tpl // ${a + `in ${b}`} /* kept */`;',
        'if (re.test(a)) { return c; }',
        'var d = x => /a\/b/.test(x);',
        'return typeof /x/ === "object";',
        '})();',
    ]);
    T::same($want, \G7BuilderDev\JsMinify::strip($src), 'stripped');
    T::same(\G7BuilderDev\JsMinify::strip($src), \G7BuilderDev\JsMinify::strip(\G7BuilderDev\JsMinify::strip($src)), 'a second pass changes nothing');
    T::same("var s = '\\'' + \"\\\"\"; var u = 1;", \G7BuilderDev\JsMinify::strip("var s = '\\'' + \"\\\"\"; /* c */ var u = 1;"), 'escaped quotes, a block comment between statements');
});

T::case('dist JS: notice first, no comments, no indentation, no blank lines', function (): void {
    $js = (string) file_get_contents(dirname(__DIR__, 2).'/dist/js/plugin.iife.js');
    T::true(str_starts_with($js, '/*! g7-builder'), 'short notice first');
    T::true(str_contains(strtok($js, "\n"), 'Font Awesome Free 6.4.0') && str_contains(strtok($js, "\n"), 'CC BY 4.0'), 'icon licence named in the notice');
    $lines = array_slice(explode("\n", rtrim($js, "\n")), 1);
    T::same(0, count(array_filter($lines, static fn (string $l): bool => $l === '' || $l[0] === ' ' || str_starts_with($l, '//') || str_starts_with($l, '/*') || str_starts_with($l, '*'))), 'no blank, indented or comment lines');
    T::true(strlen($js) < 70000, 'smaller than before (93,831 bytes in 0.11.0 + slider)');
});

T::case('dist CSS: licence notice kept, no other comments, no indentation', function (): void {
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    T::true(str_starts_with($css, '/*! tailwindcss'), 'tailwind notice kept');
    T::same(1, substr_count($css, '/*'), 'one comment (the notice)');
    T::same(0, substr_count($css, "\n "), 'no indentation');
    T::same(0, substr_count($css, ' {') + substr_count($css, ";\n"), 'no space before blocks, no declaration per line');
    T::true(str_contains($css, 'calc(') && ! str_contains($css, 'calc(100%-'), 'calc keeps its spaces');
    T::true(strlen($css) < 80000, 'smaller than before (89,138 bytes)');
});
