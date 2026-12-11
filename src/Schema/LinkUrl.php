<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Link address checker — pure functions, the builder's only implementation.
 *
 * Buttons, image links, hero buttons, grid item links and image addresses all use this class. Values pass it twice: on
 * save (field kinds `link`, `image`) and on output (block `view()`). A refused address becomes empty (and the screen
 * then draws no link, button or image for it).
 *
 * Allowed (`LINK`): site paths starting with `/` (not `//`), `#` anchors, `https://` and `http://` (with a host),
 * `mailto:`, `tel:`
 * Allowed (`IMAGE`): site paths and `https://` only
 * Refused: every other scheme and relative address, any control character (tab and line break included), any
 *          backslash, HTML entities (a value that changes when decoded), empty after trimming, over 2048 characters
 *
 * The scheme is judged after normalising: entities decoded (repeatedly), all spaces and control characters removed,
 * lower-cased (wider than what browsers strip and decode in an address). A normalised value that is not an allowed
 * form is refused.
 */
final class LinkUrl
{
    public const MAX_LENGTH = 2048;

    /** Allowed link (href) forms — `/` site path, `#` anchor, four schemes */
    public const LINK = ['/', '#', 'https', 'http', 'mailto', 'tel'];

    /** Allowed image address (src) forms — site paths and https only */
    public const IMAGE = ['/', 'https'];

    /** Social links: https and mailto only (no site paths, http, tel or anchors) */
    public const SOCIAL = ['https', 'mailto'];

    /**
     * @param  list<string>  $schemes  allowed forms ({@see LINK}, {@see IMAGE})
     * @return string the original value trimmed when allowed, an empty string when refused
     */
    public static function clean(mixed $value, array $schemes = self::LINK): string
    {
        if (! is_string($value)) {
            return '';
        }

        // by whole letters: PHP's trim() takes its list byte by byte, and the bytes of U+00A0 also end Korean letters.
        // (text that is not UTF-8 makes the pattern fail: an empty string, refused; a run of blanks is looked at once)
        $url = (string) preg_replace('/^[ \x{00A0}]++|(?<![ \x{00A0}])[ \x{00A0}]++$/uD', '', $value);

        if ($url === '' || mb_strlen($url, 'UTF-8') > self::MAX_LENGTH) {
            return '';
        }

        // control characters (C0, DEL, C1) and backslashes are refused anywhere (`java\tscript:`, `\\evil`, `/\evil`)
        if (preg_match('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\\\\]/u', $url) === 1) {
            return '';
        }

        // a value with HTML entities is refused (`java&#x09;script:` and the like) — this field never needs one
        if (self::decode($url) !== $url) {
            return '';
        }

        return self::allowed(self::normalize($url), $schemes) ? $url : '';
    }

    /**
     * Whether a non-empty input became empty in the checker (for the admin notice).
     */
    public static function rejected(mixed $value, array $schemes = self::LINK): bool
    {
        return is_string($value) && trim($value) !== '' && self::clean($value, $schemes) === '';
    }

    /**
     * Normalising for the check — entities decoded repeatedly, spaces and control characters removed, lower-cased.
     */
    public static function normalize(string $url): string
    {
        $text = self::decode($url);
        $text = (string) preg_replace('/[\s\x{0000}-\x{001F}\x{007F}-\x{009F}\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', '', $text);

        return strtolower($text);
    }

    /**
     * @param  list<string>  $schemes
     */
    private static function allowed(string $n, array $schemes): bool
    {
        if ($n === '' || str_contains($n, '\\')) {
            return false;
        }

        if ($n[0] === '/') {
            return in_array('/', $schemes, true) && ! str_starts_with($n, '//');
        }

        if ($n[0] === '#') {
            return in_array('#', $schemes, true);
        }

        if (preg_match('/^([a-z][a-z0-9+.\-]*):(.*)$/s', $n, $m) !== 1 || ! in_array($m[1], $schemes, true)) {
            return false;
        }

        return match ($m[1]) {
            // the host part (after `//` up to the first `/`, `?` or `#`) must not be empty and must hold no user info (`@`)
            'http', 'https' => preg_match('#^//([^/?\#]+)#', $m[2], $h) === 1 && ! str_contains($h[1], '@'),
            'mailto' => preg_match('/^[^\s@]+@[^\s@]+$/', $m[2]) === 1,
            'tel' => preg_match('/^\+?[0-9][0-9\-().]{0,30}$/', $m[2]) === 1,
            default => false,
        };
    }

    private static function decode(string $text): string
    {
        for ($i = 0; $i < 4; $i++) {
            $next = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($next === $text) {
                break;
            }
            $text = $next;
        }

        return $text;
    }
}
