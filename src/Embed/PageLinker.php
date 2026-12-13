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
 * - State: whether a body holds a template's code, and in which shape ({@see state()}) — the link uses it so that a
 *   code that is already there is never put in a second time.
 */
final class PageLinker
{
    public const WHERE_START = 'start';

    public const WHERE_END = 'end';

    /** No code text of that name in the body */
    public const STATE_NONE = 'none';

    /** The code text of that name is there, and every one of them is shown as the template */
    public const STATE_LINKED = 'linked';

    /** The code text of that name is there in a shape that is not shown as the template (formatting, other text …) */
    public const STATE_UNRECOGNIZED = 'unrecognized';

    /**
     * How the body holds the code of a template: none, linked (every code text of that name is a recognised code
     * paragraph) or unrecognized (at least one code text of that name is not — it would show as plain text).
     *
     * @return self::STATE_*
     */
    public static function state(string $html, string $name): string
    {
        $raw = self::textCounts($html)[$name] ?? 0;
        if ($raw === 0) {
            return self::STATE_NONE;
        }
        $shown = count(array_filter(self::names($html) ?? [], static fn (string $n): bool => $n === $name));

        return $shown >= $raw ? self::STATE_LINKED : self::STATE_UNRECOGNIZED;
    }

    /**
     * Template names whose code text is in the body but not all of it is shown as the template.
     *
     * @return list<string>
     */
    public static function unrecognizedNames(string $html): array
    {
        $out = [];
        foreach (array_keys(self::textCounts($html)) as $name) {
            if (self::state($html, (string) $name) === self::STATE_UNRECOGNIZED) {
                $out[] = (string) $name;
            }
        }

        return $out;
    }

    /**
     * How many times the code of each valid name stands in the body's text as a reader sees it (either syntax),
     * recognised or not: comments and tags taken out (a code inside them is not seen; one split by tags is), character
     * references decoded. Read by bytes, so a byte that is not UTF-8 does not make the search fail.
     *
     * @return array<string, int>
     */
    public static function textCounts(string $html): array
    {
        $text = (string) preg_replace('/<!--.*?(?:-->|\z)/s', '', $html);
        $text = (string) preg_replace('/<[A-Za-z\/!?][^>]*(?:>|\z)/', '', $text);
        for ($pass = 0; $pass < 3; $pass++) {
            // numeric references without their semicolon (which browsers still read) get one, so they decode too
            $closed = (string) preg_replace('/&#([xX][0-9a-fA-F]{1,6})(?![0-9a-fA-F;])/', '&#$1;', $text);
            $closed = (string) preg_replace('/&#([0-9]{1,7})(?![0-9;])/', '&#$1;', $closed);
            $next = html_entity_decode($closed, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($next === $text) {
                break;
            }
            $text = $next;
        }
        if (preg_match_all('/\['.PageKeys::CODE_WORDS.':([a-z0-9-]{1,32})\]/', $text, $m) === false) {
            return [];
        }
        $counts = [];
        foreach ($m[1] as $name) {
            if (PageKeys::isValidName($name)) {
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }

        return $counts;
    }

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
