<?php

namespace Plugins\G7\Builder\Embed;

use Plugins\G7\Builder\Support\PageKeys;

/**
 * Who may add a template code to a page body — pure functions (no DB, request or framework).
 *
 * A template code (`[빌더페이지내용:<name>]` or `[g7-builder:<name>]`) that is new in a page body, or that the page draws
 * after the save and did not before ({@see drawn()}), may be saved only by someone with the builder permission. Codes the
 * body already had are kept as they are, so a page editor without the builder permission can still change the rest of a
 * page that holds codes (and may take codes out).
 *
 * The scan ({@see names()}) is a plain text search over every locale (a string, a JSON string of locales or an array —
 * any depth), on the safe side: a code the splitter would not take still counts, a real one is never missed. Each string
 * is also read the way HTML reads it (markup out, references decoded), so the result does not depend on how the body is
 * serialised later. The page cache listener asks the same question with it ("does this body hold a code?").
 */
final class CodeGuard
{
    /**
     * The letters of a name only, as the splitter takes them: with anything wider an unfinished code would take in the
     * code after it. Read by bytes (no `u`): a byte that is not UTF-8 anywhere in the body would make the whole search
     * fail.
     */
    private const CODE = '/\['.PageKeys::CODE_WORDS.':([a-z0-9-]{1,32})\]/';

    /**
     * Template names (valid names only) whose code is in the body, sorted.
     *
     * @return list<string>
     */
    public static function names(mixed $content): array
    {
        $found = [];
        self::collect($content, $found);
        $names = array_keys($found);
        sort($names);

        return $names;
    }

    /**
     * Names the page draws from its body ({@see BodySplitter}, every locale), sorted. A body whose mode is not html draws
     * nothing.
     *
     * @return list<string>
     */
    public static function drawn(mixed $content, ?string $mode = 'html'): array
    {
        $found = [];
        if (($mode ?? 'html') === 'html') {
            self::collectDrawn($content, $found);
        }
        $names = array_keys($found);
        sort($names);

        return $names;
    }

    /**
     * Names that are new in the new body: their code was not in the old one, or the page draws them now and did not
     * before. `$oldMode` / `$newMode` are the body modes before and after the save; `$stored` is the new body as it will
     * be stored (both forms count).
     *
     * @return list<string>
     */
    public static function added(mixed $old, mixed $new, ?string $oldMode = 'html', ?string $newMode = 'html', mixed $stored = null): array
    {
        $drawn = self::drawn($new, $newMode);
        if ($stored !== null) {
            $drawn = array_merge($drawn, self::drawn($stored, $newMode));
        }
        $names = array_merge(
            array_diff(self::names($new), self::names($old)),
            array_diff($drawn, self::drawn($old, $oldMode)),
        );
        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * Names that may not be saved: the added ones, when the person saving is known not to hold the builder permission.
     * `$builder` null means no signed-in person (a console command or a job) — nothing is refused then.
     *
     * @return list<string>
     */
    public static function refused(mixed $old, mixed $new, ?bool $builder, ?string $oldMode = 'html', ?string $newMode = 'html', mixed $stored = null): array
    {
        return $builder === false ? self::added($old, $new, $oldMode, $newMode, $stored) : [];
    }

    /**
     * Every locale string as the page reads it — a string, a JSON string of locales or an array, any depth.
     *
     * @param  array<string, true>  $found
     */
    private static function collectDrawn(mixed $content, array &$found): void
    {
        if (is_array($content)) {
            foreach ($content as $value) {
                self::collectDrawn($value, $found);
            }

            return;
        }
        if (! is_string($content) || $content === '') {
            return;
        }
        foreach (BodySplitter::codeParagraphs($content) ?? [] as $code) {
            $found[$code[2]] = true;
        }
        $trimmed = ltrim($content);
        $first = $trimmed[0] ?? '';
        if ($first === '{' || $first === '[') {
            $doc = json_decode($trimmed, true, 512, JSON_INVALID_UTF8_IGNORE);
            if (is_array($doc)) {
                self::collectDrawn($doc, $found);
            }
        }
    }

    /**
     * @param  array<string, true>  $found
     */
    private static function collect(mixed $content, array &$found): void
    {
        if (is_array($content)) {
            foreach ($content as $value) {
                self::collect($value, $found);
            }

            return;
        }
        if (! is_string($content) || $content === '') {
            return;
        }
        self::match($content, $found);
        // the same body as HTML reads it: comments and tags out, character references decoded (repeated while it
        // changes, at most 3 times) — a code spelled through references or split by markup still counts. Tags are taken
        // out in two ways, up to the next `>` and as HTML ends them; a code seen either way counts
        foreach ([false, true] as $asHtml) {
            $text = $content;
            for ($pass = 0; $pass < 3; $pass++) {
                $next = html_entity_decode(self::closeRefs(self::withoutMarkup($text, $asHtml)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($next === $text) {
                    break;
                }
                $text = $next;
                self::match($text, $found);
            }
        }
        // a JSON string of locales may carry its letters escaped (`\uXXXX`); leading blanks are allowed
        $trimmed = ltrim($content);
        $first = $trimmed[0] ?? '';
        if ($first === '{' || $first === '[') {
            $doc = json_decode($trimmed, true, 512, JSON_INVALID_UTF8_IGNORE);
            if (is_array($doc)) {
                self::collect($doc, $found);
            }
        }
    }

    /**
     * The text without comments and tags (a tag: from `<` to the next `>`, or as HTML reads it — {@see tagEnd()}). One
     * pass over the bytes, so neither the size of the body nor a byte that is not UTF-8 makes it fail.
     */
    private static function withoutMarkup(string $html, bool $asHtml): string
    {
        $text = '';
        $at = 0;
        while (($open = strpos($html, '<', $at)) !== false) {
            $text .= substr($html, $at, $open - $at);
            if (substr_compare($html, '<!--', $open, 4) === 0) {
                $at = self::commentEnd($html, $open + 4);

                continue;
            }
            if ($asHtml && preg_match('/\G<\/?[a-z]/i', $html, $m, 0, $open) === 1) {
                $at = self::tagEnd($html, $open);

                continue;
            }
            if ($asHtml && preg_match('/\G<[\/!?]/', $html, $m, 0, $open) !== 1) {
                // a `<` that starts no tag is a letter
                $text .= '<';
                $at = $open + 1;

                continue;
            }
            $close = strpos($html, '>', $open);
            if ($close === false) {
                // nothing closes any more: the rest is text, up to a comment left open
                $comment = strpos($html, '<!--', $open);

                return $text.substr($html, $open, $comment === false ? null : $comment - $open);
            }
            $at = $close + 1;
        }

        return $text.substr($html, $at);
    }

    /**
     * The place right after the tag at `$open` as HTML ends it: a `>` inside a quoted attribute value does not count. For
     * the opening tag of an element whose content is read apart (`script` and the like), the place of its closing tag. A
     * tag or such an element left open takes the rest of the body.
     */
    private static function tagEnd(string $html, int $open): int
    {
        $len = strlen($html);
        $at = $open + 1;
        while (true) {
            $at += strcspn($html, '>"\'', $at);
            if ($at >= $len) {
                return $len;
            }
            if ($html[$at] === '>') {
                break;
            }
            // a quote opens a value only right after `=` (blanks between them are allowed)
            $before = $at - 1;
            while (ctype_space($html[$before])) {
                $before--;
            }
            if ($html[$before] === '=') {
                $at = strpos($html, $html[$at], $at + 1);
                if ($at === false) {
                    return $len;
                }
            }
            $at++;
        }

        if (preg_match('/\G<([a-z]+)[\s\/>]/i', $html, $m, 0, $open) !== 1 || ! in_array(strtolower($m[1]), BodySplitter::RAW_TEXT, true)) {
            return $at + 1;
        }

        return preg_match('/<\/'.$m[1].'[\s\/>]/i', $html, $c, PREG_OFFSET_CAPTURE, $at + 1) === 1 ? $c[0][1] : $len;
    }

    /**
     * The place right after a comment whose text starts at `$from`, as HTML ends it: `-->`, `--!>`, the short forms
     * `<!-->` and `<!--->`, or the end of the body.
     */
    private static function commentEnd(string $html, int $from): int
    {
        if (preg_match('/\G-?>/', $html, $m, 0, $from) === 1) {
            return $from + strlen($m[0]);
        }
        if (preg_match('/--!?>/', $html, $m, PREG_OFFSET_CAPTURE, $from) === 1) {
            return $m[0][1] + strlen($m[0][0]);
        }

        return strlen($html);
    }

    /** Numeric references without their semicolon (which HTML still reads) get one, so they decode too */
    private static function closeRefs(string $text): string
    {
        $text = (string) preg_replace('/&#([xX][0-9a-fA-F]{1,6})(?![0-9a-fA-F;])/', '&#$1;', $text);

        return (string) preg_replace('/&#([0-9]{1,7})(?![0-9;])/', '&#$1;', $text);
    }

    /**
     * @param  array<string, true>  $found
     */
    private static function match(string $text, array &$found): void
    {
        if (preg_match_all(self::CODE, $text, $m) > 0) {
            foreach ($m[1] as $name) {
                if (PageKeys::isValidName($name)) {
                    $found[$name] = true;
                }
            }
        }
    }
}
