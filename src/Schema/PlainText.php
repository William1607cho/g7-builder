<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Plain text cleaning — pure functions (no HTTP, DB or framework).
 *
 * The builder takes no HTML. Strings are handled as plain text only and escaped on output by the screen (React) and
 * the bot renderer. Before that, this class:
 *
 * - accepts only strings, integers and floats (anything else becomes an empty string);
 * - repairs broken UTF-8;
 * - turns every line break into a single `\n`;
 * - removes tag shapes (`<letters…>`, `</letters…>`, `<!-- … -->`); a less-than sign that is not a tag, as in `1<2`,
 *   stays;
 * - removes control characters (only the `\n` of multi-line fields stays); tabs become spaces;
 * - trims surrounding spaces and cuts to the character limit.
 */
final class PlainText
{
    /** Tag shapes: opening and closing tags that start with a letter, and comments */
    private const TAG_PATTERN = '/<!--.*?-->|<\/?[A-Za-z][^<>]*>/su';

    /**
     * Single-line field — a line break becomes one space.
     */
    public static function singleLine(mixed $value, int $max): string
    {
        $text = self::base($value);
        $text = (string) preg_replace('/\s*\n\s*/u', ' ', $text);
        $text = (string) preg_replace('/ {2,}/u', ' ', $text);

        return self::cut(trim($text), $max);
    }

    /**
     * Multi-line field — line breaks stay, but at most two in a row.
     */
    public static function multiLine(mixed $value, int $max): string
    {
        $text = self::base($value);
        $text = (string) preg_replace('/[ ]+\n/u', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/u', "\n\n", $text);

        return self::cut(trim($text), $max);
    }

    private static function base(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || $value === '') {
            return '';
        }

        $text = mb_scrub($value, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace("\t", ' ', $text);
        $text = (string) preg_replace(self::TAG_PATTERN, '', $text);

        // remove the C0 control characters other than \n (0x0A), DEL and the C1 control characters
        return (string) preg_replace('/[\x{0000}-\x{0009}\x{000B}-\x{001F}\x{007F}-\x{009F}]/u', '', $text);
    }

    private static function cut(string $text, int $max): string
    {
        if ($max < 1) {
            return '';
        }

        return mb_strlen($text, 'UTF-8') > $max ? rtrim(mb_substr($text, 0, $max, 'UTF-8')) : $text;
    }
}
