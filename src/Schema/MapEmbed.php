<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Reads the Google Maps "embed a map" code — pure functions on the string, nothing is fetched.
 *
 * Taken: the address `https://www.google.com/maps/embed?pb=…`, typed on its own or as the `src` of the one iframe
 * Google hands out (every other attribute is dropped). What is kept is put together again from the checked `pb`
 * value: {@see PREFIX} + pb. The pasted text itself is never stored and never reaches a page.
 *
 * The iframe is read by a small reader of its own that takes exactly one `<iframe …>` (with an optional `</iframe>`)
 * and nothing around or inside it. Refused: any other element or text, two iframes, no `src` or two, `srcdoc`, any
 * `on…` attribute, an unfinished tag or quote. Then the address: plain printable ASCII only, no entities left after
 * the one decoding an attribute gets, no `%25`, `https`, no user information or port, host exactly `www.google.com`,
 * path exactly `/maps/embed`, no fragment, and the query exactly one `pb` of the letters Google uses.
 *
 * Addresses that cannot be embedded get a reason of their own so the form can say what to paste instead
 * ({@see isHint()}): share links, map page addresses, and the kind that needs an API key.
 */
final class MapEmbed
{
    public const MAX_INPUT = 4096;

    public const PREFIX = 'https://www.google.com/maps/embed?pb=';

    /** Longest `pb` value taken */
    public const MAX_PB = 1800;

    private const PB = '/^(?:[A-Za-z0-9!._~:+\-]|%[0-9A-Fa-f]{2})+$/D';

    private const HINTS = ['hint_short', 'hint_place', 'hint_key'];

    /**
     * @return array{ok: bool, reason: string|null, src: string}
     *         reason: empty · markup · encoding · scheme · authority · host · path · fragment · query ·
     *         hint_short · hint_place · hint_key
     */
    public static function parse(mixed $raw): array
    {
        $text = is_string($raw) ? trim($raw) : '';
        if ($text === '' || strlen($text) > self::MAX_INPUT) {
            return self::fail('empty');
        }
        if ($text[0] === '<') {
            $text = self::iframeSrc($text);
            if ($text === null) {
                return self::fail('markup');
            }
            $text = trim($text);
        }

        // one address from here on. An attribute value was decoded once: entities or %25 still in it are a second layer
        if (preg_match('/[^\x21-\x7E]|\\\\/', $text) === 1 || html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $text || stripos($text, '%25') !== false) {
            return self::fail('encoding');
        }
        if (preg_match('~^https://([^/?#]*)([^?#]*)(\?[^#]*)?(#.*)?$~iD', $text, $m) !== 1) {
            return self::fail('scheme');
        }
        if (str_contains($m[1], '@') || str_contains($m[1], ':')) {
            return self::fail('authority');
        }
        $host = strtolower($m[1]);
        $path = $m[2];
        if ($host === 'maps.app.goo.gl' || $host === 'goo.gl') {
            return self::fail('hint_short');
        }
        if ($host !== 'www.google.com') {
            return self::fail('host');
        }
        if (str_starts_with($path, '/maps/embed/v1')) {
            return self::fail('hint_key');
        }
        if (str_starts_with($path, '/maps/place') || str_starts_with($path, '/maps/@') || str_starts_with($path, '/maps/dir')) {
            return self::fail('hint_place');
        }
        if ($path !== '/maps/embed') {
            return self::fail('path');
        }
        if (($m[4] ?? '') !== '') {
            return self::fail('fragment');
        }
        $query = $m[3] ?? '';
        if (! str_starts_with($query, '?pb=') || strlen($query) - 4 > self::MAX_PB || preg_match(self::PB, substr($query, 4)) !== 1) {
            return self::fail('query');
        }

        return ['ok' => true, 'reason' => null, 'src' => self::PREFIX.substr($query, 4)];
    }

    /** The value to store: the address put together again, or '' when the code is not taken. */
    public static function clean(mixed $value): string
    {
        return self::parse($value)['src'];
    }

    /** Something was typed and it is not taken (for the note in the admin form). */
    public static function rejected(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && ! self::parse($value)['ok'];
    }

    /** A reason that comes with advice on what to paste instead */
    public static function isHint(?string $reason): bool
    {
        return in_array($reason, self::HINTS, true);
    }

    /**
     * The `src` of the one iframe the text consists of (decoded once), or null when the text is anything else.
     */
    private static function iframeSrc(string $html): ?string
    {
        if (preg_match('~^<iframe(?=[\s/>])~i', $html) !== 1) {
            return null;
        }
        $at = 7;
        $len = strlen($html);
        $srcs = [];

        while (true) {
            $at += strspn($html, " \t\r\n\f", $at);
            if ($at >= $len) {
                return null;
            }
            if ($html[$at] === '>') {
                $at++;

                break;
            }
            if ($html[$at] === '/' && ($html[$at + 1] ?? '') === '>') {
                $at += 2;

                break;
            }
            // name, then an optional value: "…", '…' or a bare word
            if (preg_match('~\G([^\s"\'<>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?~', $html, $a, PREG_UNMATCHED_AS_NULL, $at) !== 1) {
                return null;
            }
            $name = strtolower($a[1]);
            if ($name === 'srcdoc' || str_starts_with($name, 'on')) {
                return null;
            }
            if ($name === 'src') {
                $srcs[] = html_entity_decode($a[2] ?? $a[3] ?? $a[4] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $at += strlen($a[0]);
        }

        // after the tag: nothing but an optional closing tag
        if (preg_match('~\G\s*(?:</iframe\s*>)?\s*$~iD', $html, $end, 0, $at) !== 1 || count($srcs) !== 1) {
            return null;
        }

        return $srcs[0];
    }

    /**
     * @return array{ok: bool, reason: string|null, src: string}
     */
    private static function fail(string $reason): array
    {
        return ['ok' => false, 'reason' => $reason, 'src' => ''];
    }
}
