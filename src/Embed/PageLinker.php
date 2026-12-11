<?php

namespace Plugins\G7\Builder\Embed;

use Plugins\G7\Builder\Support\PageKeys;

/**
 * Template code in a page body — pure functions (no DB, request or framework).
 *
 * - Insert: one paragraph `<p>[빌더페이지내용:name]</p>` (the main syntax, no attributes, the only form
 *   {@see BodySplitter} recognises) before or after the body. The body bytes are kept as they are (so media
 *   addresses cannot change). The result is split again: unless the code is recognised exactly where it was put
 *   and every code that was there before is still there, nothing is returned (the caller saves nothing).
 * - Remove: only the recognised code paragraphs of that name are cut out (byte positions from {@see BodySplitter}).
 *   When the code text is in the body but not recognised (someone changed its shape), nothing is removed — the
 *   caller tells the user to remove it in the page editor.
 */
final class PageLinker
{
    public const WHERE_START = 'start';

    public const WHERE_END = 'end';

    /** Recognised code names in body order ([] when none, null when the body structure cannot be read) */
    public static function names(string $html): ?array
    {
        $codes = BodySplitter::codeParagraphs($html);

        return $codes === null ? null : array_map(static fn (array $c): string => $c[2], $codes);
    }

    /** The code paragraph for a template name (main syntax) */
    public static function paragraph(string $name): string
    {
        return '<p>['.PageKeys::CODE_WORD.':'.$name.']</p>';
    }

    /**
     * Body with the code added, or null when it would not be recognised as intended (save nothing).
     */
    public static function insert(string $html, string $name, string $where): ?string
    {
        if (! PageKeys::isValidName($name) || ! in_array($where, [self::WHERE_START, self::WHERE_END], true)) {
            return null;
        }

        $before = self::names($html);
        if ($before === null || count($before) >= BodySplitter::MAX_CODES) {
            return null;
        }

        $code = self::paragraph($name);
        $out = $where === self::WHERE_START ? $code.$html : $html.$code;
        $after = self::names($out);
        $want = $where === self::WHERE_START ? [$name, ...$before] : [...$before, $name];

        return $after === $want ? $out : null;
    }

    /**
     * @return array{status: 'removed'|'not_linked'|'changed', html: string|null}
     *   removed: the new body (code paragraphs of that name cut out); changed: the code text is there but not
     *   recognised (shape changed) — nothing removed; not_linked: no such code at all.
     */
    public static function remove(string $html, string $name): array
    {
        $codes = PageKeys::isValidName($name) ? BodySplitter::codeParagraphs($html) : null;
        $raw = self::hasRawCode($html, $name);

        if ($codes === null) {
            return ['status' => $raw ? 'changed' : 'not_linked', 'html' => null];
        }

        $mine = array_values(array_filter($codes, static fn (array $c): bool => $c[2] === $name));
        if ($mine === []) {
            return ['status' => $raw ? 'changed' : 'not_linked', 'html' => null];
        }

        $out = '';
        $cursor = 0;
        foreach ($mine as [$start, $end]) {
            $out .= substr($html, $cursor, $start - $cursor);
            $cursor = $end;
        }
        $out .= substr($html, $cursor);

        // the other codes stay, in order; no recognised or visible code of that name is left
        $others = array_values(array_filter(array_map(static fn (array $c): string => $c[2], $codes), static fn (string $n): bool => $n !== $name));
        if (self::names($out) !== $others || self::hasRawCode($out, $name)) {
            return ['status' => 'changed', 'html' => null];
        }

        return ['status' => 'removed', 'html' => $out];
    }

    /** The code text of that name anywhere in the body (either syntax), recognised or not */
    public static function hasRawCode(string $html, string $name): bool
    {
        if (! PageKeys::isValidName($name)) {
            return false;
        }

        return preg_match('/\['.PageKeys::CODE_WORDS.':'.preg_quote($name, '/').'\]/u', $html) === 1;
    }
}
