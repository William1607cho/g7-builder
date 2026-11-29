<?php

use Plugins\G7\Builder\Embed\BodySplitter;

/*
 * A code paragraph may also hold whitespace and bare <br> elements around the code.
 * Whitespace = space, tab, LF, CR, U+00A0 and its references (&nbsp; &#160; &#xA0;).
 * Bare <br> = <br>, <br/>, <br /> in any letter case, any number, before or after the code.
 * Everything else keeps the paragraph as plain text.
 */

function g7b_br_brief(?array $segments): ?array
{
    return $segments === null ? null : array_map(static fn (array $s): string => $s['type'] === 'html' ? 'H:'.$s['html'] : 'B:'.$s['name'], $segments);
}

/** @return list<string> accepted bodies (one code paragraph each) */
function g7b_br_accepted(): array
{
    return [
        '<p><br>[빌더페이지내용:hello]</p>',
        '<p>[빌더페이지내용:hello]<br></p>',
        '<p><br/>[빌더페이지내용:hello]<br /></p>',
        '<p><BR>[빌더페이지내용:hello]<Br/></p>',
        '<p><br><br><br>[빌더페이지내용:hello]<br><br></p>',
        "<p>\n<br>\t[빌더페이지내용:hello]\r\n<br> </p>",
        '<p>&nbsp;<br>&#160;[빌더페이지내용:hello]&#xA0;<br></p>',
        "<p>\u{00A0}<br>[빌더페이지내용:hello]&#xa0;</p>",
        '<p><br>[g7-builder:hello]</p>',
        '<p>[g7-builder:hello]<br /></p>',
    ];
}

/** @return list<string> bodies that must stay plain text */
function g7b_br_rejected(): array
{
    return [
        // other text in the same paragraph
        '<p>note<br>[빌더페이지내용:hello]</p>',
        '<p>[빌더페이지내용:hello]<br>more</p>',
        // paragraph with attributes (alignment from the editor)
        '<p class="x"><br>[빌더페이지내용:hello]</p>',
        '<p '.'sty'.'le="text-align:center;"><br>[빌더페이지내용:hello]</p>',
        // formatting elements
        '<p><strong>[빌더페이지내용:hello]</strong><br></p>',
        '<p><br><em>[빌더페이지내용:hello]</em></p>',
        '<p><span>[빌더페이지내용:hello]</span></p>',
        // <br> with attributes or odd spacing
        '<p><br class="x">[빌더페이지내용:hello]</p>',
        '<p><br data-a="1"/>[빌더페이지내용:hello]</p>',
        '<p><br  />[빌더페이지내용:hello]</p>',
        '<p><br/ >[빌더페이지내용:hello]</p>',
        // <br> or invisible characters inside the code
        '<p>[빌더페이지내용:<br>hello]</p>',
        '<p>[빌더페이지내용:hel<br>lo]</p>',
        "<p>[빌더페이지내용:hel\u{200B}lo]</p>",
        "<p>[빌더페이지내용:\u{FEFF}hello]</p>",
        // U+200B / U+FEFF around the code are not whitespace
        "<p>\u{200B}[빌더페이지내용:hello]</p>",
        "<p>[빌더페이지내용:hello]\u{FEFF}</p>",
        "<p><br>\u{200B}[빌더페이지내용:hello]</p>",
        '<p>&#8203;[빌더페이지내용:hello]</p>',
        '<p>&#xFEFF;[빌더페이지내용:hello]<br></p>',
        // other entity spellings are not on the whitespace list
        '<p>&#0160;[빌더페이지내용:hello]</p>',
        '<p>&NBSP;[빌더페이지내용:hello]</p>',
        '<p>&#X0A0;[빌더페이지내용:hello]</p>',
        // full-width brackets / colon
        '<p><br>［빌더페이지내용:hello］</p>',
        '<p><br>[빌더페이지내용：hello]</p>',
        // inside tables and lists
        '<table><tbody><tr><td><p><br>[빌더페이지내용:hello]</p></td></tr></tbody></table>',
        '<ul><li><br>[빌더페이지내용:hello]</li></ul>',
        '<ul><li><p><br>[빌더페이지내용:hello]</p></li></ul>',
        // two codes in one paragraph
        '<p>[빌더페이지내용:hello]<br>[빌더페이지내용:hello]</p>',
        '<p><br>[빌더페이지내용:a]<br>[g7-builder:b]<br></p>',
        // comments are not whitespace
        '<p><!-- x -->[빌더페이지내용:hello]</p>',
        '<p><br><!-- -->[빌더페이지내용:hello]</p>',
        // only breaks, no code
        '<p><br><br></p>',
    ];
}

T::case('empty-break paragraph — accepted forms are recognised', function (): void {
    foreach (g7b_br_accepted() as $body) {
        T::same(['B:hello'], g7b_br_brief(BodySplitter::split($body)), 'accepted: '.json_encode($body, JSON_UNESCAPED_UNICODE));
    }
});

T::case('empty-break paragraph — the v3 byte form is recognised (both spellings)', function (): void {
    T::same('3c703e3c62723e', bin2hex(substr('<p><br>[빌더페이지내용:hello]</p>', 0, 7)), 'v3 head bytes');
    T::same(['B:hello'], g7b_br_brief(BodySplitter::split('<p><br>[빌더페이지내용:hello]</p>')), 'v3 main');
    T::same(['B:hello'], g7b_br_brief(BodySplitter::split('<p><br>[g7-builder:hello]</p>')), 'v3 alias');
});

T::case('empty-break paragraph — narrowed cases stay plain text', function (): void {
    foreach (g7b_br_rejected() as $body) {
        T::same(null, BodySplitter::split($body), 'rejected: '.json_encode($body, JSON_UNESCAPED_UNICODE));
    }
});

T::case('empty-break paragraph — the whole paragraph is replaced, its breaks are not re-emitted', function (): void {
    $body = '<p>before</p><p><br>[빌더페이지내용:hello]<br/></p><p>after<br></p>';
    $parts = BodySplitter::split($body);
    T::same(['H:<p>before</p>', 'B:hello', 'H:<p>after<br></p>'], g7b_br_brief($parts), 'segments');
    $joined = implode('', array_map(static fn (array $s): string => $s['type'] === 'html' ? $s['html'] : '', $parts ?? []));
    T::same('<p>before</p><p>after<br></p>', $joined, 'joined html = original minus the code paragraph');
    T::same(1, substr_count($joined, '<br'), 'only the unrelated break remains');

    $ranges = BodySplitter::codeParagraphs($body);
    T::same([[strlen('<p>before</p>'), strlen('<p>before</p><p><br>[빌더페이지내용:hello]<br/></p>'), 'hello']], $ranges, 'byte range covers the whole paragraph');
});

T::case('empty-break paragraph — input string is not modified', function (): void {
    $body = '<p><br>[빌더페이지내용:hello]</p>';
    $copy = $body;
    BodySplitter::split($body);
    T::same($copy, $body, 'same bytes after split');
});

/** @return list<string> mismatches of a splitter class against the accepted / rejected lists */
function g7b_br_mismatches(string $class): array
{
    $bad = [];
    foreach (g7b_br_accepted() as $body) {
        if (g7b_br_brief($class::split($body)) !== ['B:hello']) {
            $bad[] = 'missed: '.$body;
        }
    }
    foreach (g7b_br_rejected() as $body) {
        if ($class::split($body) !== null) {
            $bad[] = 'accepted: '.$body;
        }
    }

    return $bad;
}

T::case('empty-break paragraph — the real splitter has no mismatches', function (): void {
    T::same([], g7b_br_mismatches(BodySplitter::class), 'no mismatches');
});

T::case('empty-break paragraph — in-memory mutants of the source are caught', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Embed/BodySplitter.php');
    $mutants = [
        // any tag counts as a break
        'G7bBrMutAnyTag' => ["'/\\G<br(?:\\/| \\/)?>/Ai'", "'/\\G<[a-z]+[^>]*>/Ai'"],
        // breaks with attributes are allowed
        'G7bBrMutAttr' => ["'/\\G<br(?:\\/| \\/)?>/Ai'", "'/\\G<br[^>]*>/Ai'"],
        // break is dropped instead of acting as a separator
        'G7bBrMutJoin' => ["\$inner .= \"\\n\";", "\$inner .= '';"],
        // zero-width space treated as whitespace
        'G7bBrMutZwsp' => ["&#x[aA]0;';", "&#x[aA]0;|\\x{200B}|\\x{FEFF}';"],
        // numeric reference dropped from the whitespace list
        'G7bBrMutNo160' => ['|&#160;|', '|'],
        // no breaks at all (the old rule)
        'G7bBrMutOld' => ["if (preg_match(self::BARE_BREAK, \$html, \$m, 0, \$lt) !== 1) {", "if (true) {"],
    ];
    foreach ($mutants as $ns => [$from, $to]) {
        $code = str_replace('namespace Plugins\\G7\\Builder\\Embed;', "namespace {$ns};", $src, $nsCount);
        $code = str_replace($from, $to, $code, $count);
        T::same([1, 1], [$nsCount, $count], "{$ns}: namespace and mutation point found");
        eval('?>'.$code);
        T::true(g7b_br_mismatches($ns.'\\BodySplitter') !== [], "mutant {$ns} caught");
    }
});

T::case('empty-break paragraph — mutation copies of the rule are caught', function (): void {
    // A rule that ignored any tag inside the paragraph would accept these; the real one must not.
    foreach (['<p><span></span>[빌더페이지내용:hello]</p>', '<p><img src="a">[빌더페이지내용:hello]</p>', '<p><wbr>[빌더페이지내용:hello]</p>', '<p><bR x>[빌더페이지내용:hello]</p>'] as $body) {
        T::same(null, BodySplitter::split($body), 'not a bare break: '.$body);
    }
    // A rule that dropped breaks instead of treating them as a separator would join split codes.
    T::same(null, BodySplitter::split('<p>[빌더페이지내용:hel<br>lo]</p>'), 'break inside code is a separator');
    // A rule that trimmed every Unicode space would accept U+2003.
    T::same(null, BodySplitter::split("<p>\u{2003}[빌더페이지내용:hello]</p>"), 'em space is not on the list');
});
