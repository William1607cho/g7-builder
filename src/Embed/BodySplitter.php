<?php

namespace Plugins\G7\Builder\Embed;

use Plugins\G7\Builder\Support\PageKeys;

/**
 * Finds the template codes in a general page body and splits it there — pure functions (no DB, request or framework).
 *
 * Takes the body HTML and gives a list of pieces, in order: `['type' => 'html', 'html' => <the original bytes>]` or
 * `['type' => 'bundle', 'name' => <name>]`.
 *
 * What counts as a code (the safe side — only what is certain; the rest stays as plain text):
 * - One code alone in a `<p>` without attributes that is a **top-level** element of the body. The spelling is
 *   `[빌더페이지내용:name]` (main) or `[g7-builder:name]` (alias); the name follows {@see PageKeys::isValidName()}.
 * - Around the code: whitespace (space, tab, CR, LF, U+00A0, `&nbsp;`, `&#160;`, `&#xA0;`) and bare `<br>` / `<br/>` / `<br />`
 *   (any case, any number) are allowed. The editor stores an empty line before the code as `<br>`.
 * - Other text or elements (formatting tags, `<br>` with attributes), comments, invisible characters (U+200B, U+FEFF),
 *   nesting (tables, lists, quotes), or attribute values keep the paragraph as plain text.
 * - When the structure cannot be read with certainty to the end (a tag or comment left open, closing tags that do not
 *   pair up), no code is taken at all.
 * - At most {@see MAX_CODES} codes per body (the same name may repeat). Codes past that stay as plain text.
 *
 * The body is cut at **byte positions** of the original — no HTML piece is changed or written out again. So all `html`
 * pieces joined are, byte for byte, the original without its code paragraphs. Empty `html` pieces are left out.
 */
final class BodySplitter
{
    public const MAX_CODES = 20;

    /** Shape of a code — the name's letters only; the hyphen rule is checked after it ({@see PageKeys::isValidName()}) */
    private const CODE_RULE = '/^\['.PageKeys::CODE_WORDS.':([a-z0-9-]{1,32})\]$/D';

    /** Bare line break allowed around the code: <br>, <br/>, <br /> (any letter case, no attributes) */
    private const BARE_BREAK = '/\G<br(?:\/| \/)?>/Ai';

    /** One whitespace unit allowed around the code (U+200B / U+FEFF are deliberately not included) */
    private const SPACE = '[ \t\r\n]|\x{00A0}|&nbsp;|&#160;|&#x[aA]0;';

    /** Elements whose content is read apart (a `<` inside is not a tag) */
    public const RAW_TEXT = ['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'plaintext'];

    /** Elements without a closing tag */
    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr', 'param', 'keygen'];

    /**
     * @return list<array{type: string, html?: string, name?: string}>|null null: no code at all, or the structure cannot be read with certainty
     */
    public static function split(string $html): ?array
    {
        $codes = self::codeParagraphs($html);

        if ($codes === null || $codes === []) {
            return null;
        }

        $segments = [];
        $cursor = 0;

        foreach ($codes as [$start, $end, $name]) {
            if ($start > $cursor) {
                $segments[] = ['type' => 'html', 'html' => substr($html, $cursor, $start - $cursor)];
            }
            $segments[] = ['type' => 'bundle', 'name' => $name];
            $cursor = $end;
        }

        if ($cursor < strlen($html)) {
            $segments[] = ['type' => 'html', 'html' => substr($html, $cursor)];
        }

        return $segments;
    }

    /**
     * Byte ranges of the top-level code paragraphs — a list of `[start, end (exclusive), name]`; null when the structure
     * cannot be read with certainty.
     *
     * @return list<array{0: int, 1: int, 2: string}>|null
     */
    public static function codeParagraphs(string $html): ?array
    {
        $len = strlen($html);
        $stack = [];
        $found = [];
        $i = 0;

        while ($i < $len) {
            $lt = strpos($html, '<', $i);
            if ($lt === false) {
                break;
            }
            $i = $lt;

            $skip = self::markupEnd($html, $i);
            if ($skip === false) {
                return null;
            }
            if ($skip !== null) {
                $i = $skip;

                continue;
            }

            if (preg_match('/\G<\/([A-Za-z][A-Za-z0-9-]*)\s*>/A', $html, $m, 0, $i) === 1) {
                $name = strtolower($m[1]);
                if ($stack === [] || array_pop($stack) !== $name) {
                    return null;
                }
                $i += strlen($m[0]);

                continue;
            }

            if (preg_match('/\G<([A-Za-z][A-Za-z0-9-]*)/A', $html, $m, 0, $i) === 1) {
                $next = self::openTag($html, $i, strtolower($m[1]), strlen($m[0]), $stack, $found);
                if ($next === null) {
                    return null;
                }
                $i = $next;

                continue;
            }

            // a `<` that is no tag (a letter)
            $i++;
        }

        return $stack === [] ? $found : null;
    }

    /**
     * The place right after a comment (`<!-- … -->`) or a declaration (`<!…>`, `<?…>`). null: it is neither; false: left
     * open.
     */
    private static function markupEnd(string $html, int $at): int|false|null
    {
        if (substr_compare($html, '<!--', $at, 4) === 0) {
            $close = strpos($html, '-->', $at + 4);

            return $close === false ? false : $close + 3;
        }

        $next = $html[$at + 1] ?? '';
        if ($next !== '!' && $next !== '?') {
            return null;
        }
        $close = strpos($html, '>', $at);

        return $close === false ? false : $close + 1;
    }

    /**
     * Reads one opening tag — a top-level code paragraph adds its range, anything else its depth. Gives the place to read
     * on from (null when the structure cannot be read).
     *
     * @param  list<string>  $stack  names of the open elements
     * @param  list<array{0: int, 1: int, 2: string}>  $found  code paragraphs found so far
     */
    private static function openTag(string $html, int $at, string $name, int $nameLen, array &$stack, array &$found): ?int
    {
        $tagEnd = self::tagEnd($html, $at + $nameLen);
        if ($tagEnd === null) {
            return null;
        }

        if ($stack === [] && $name === 'p' && $tagEnd === $at + 3 && count($found) < self::MAX_CODES) {
            $code = self::codeAt($html, $tagEnd);
            if ($code !== null) {
                $found[] = [$at, $code[0], $code[1]];

                return $code[0];
            }
        }

        if (in_array($name, self::RAW_TEXT, true)) {
            // skip the content and stop before the closing tag (the outer loop pairs it up)
            $close = stripos($html, '</'.$name, $tagEnd);
            if ($close === false) {
                return null;
            }
            $stack[] = $name;

            return $close;
        }

        if ($html[$tagEnd - 2] !== '/' && ! in_array($name, self::VOID, true)) {
            $stack[] = $name;
        }

        return $tagEnd;
    }

    /**
     * The place right after the opening tag's `>` — a `>` inside quotes does not count. null: left open.
     */
    private static function tagEnd(string $html, int $from): ?int
    {
        $len = strlen($html);
        $quote = null;

        for ($j = $from; $j < $len; $j++) {
            $ch = $html[$j];
            if ($quote !== null) {
                if ($ch === $quote) {
                    $quote = null;
                }

                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;

                continue;
            }
            if ($ch === '>') {
                return $j + 1;
            }
        }

        return null;
    }

    /**
     * Right after a `<p>`: is this a code paragraph? [the place after `</p>`, the name], or null.
     *
     * @return array{0: int, 1: string}|null
     */
    private static function codeAt(string $html, int $from): ?array
    {
        $inner = '';
        $pos = $from;

        while (true) {
            $lt = strpos($html, '<', $pos);
            if ($lt === false) {
                return null;
            }
            $inner .= substr($html, $pos, $lt - $pos);

            if (substr_compare($html, '</p>', $lt, 4) === 0) {
                break;
            }

            // Only a bare <br> may sit next to the code. It counts as a separator, so a break
            // inside the code text still keeps the paragraph from matching.
            if (preg_match(self::BARE_BREAK, $html, $m, 0, $lt) !== 1) {
                return null;
            }
            $inner .= "\n";
            $pos = $lt + strlen($m[0]);
        }

        $inner = self::trimSpace($inner);
        if (preg_match(self::CODE_RULE, $inner, $m) !== 1 || ! PageKeys::isValidName($m[1])) {
            return null;
        }

        return [$lt + 4, $m[1]];
    }

    /** Strip leading/trailing whitespace: space, tab, CR, LF, U+00A0, &nbsp;, &#160;, &#xA0; (the middle is left alone) */
    private static function trimSpace(string $text): string
    {
        return (string) preg_replace('/^(?:'.self::SPACE.')+|(?:'.self::SPACE.')+$/u', '', $text);
    }
}
