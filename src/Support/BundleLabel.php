<?php

namespace Plugins\G7\Builder\Support;

/**
 * Template display name — pure functions.
 *
 * - Leading and trailing blanks (the ideographic space too) are taken off; 1–50 characters (Unicode). A control
 *   character or a line break is refused.
 * - It is stored as received (tags and quotes are not changed). It is escaped where it is shown — the admin screen
 *   draws it only through text bindings.
 */
final class BundleLabel
{
    public const MAX = 50;

    /** The trimmed value when it is acceptable, else null */
    public static function clean(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('//u', $value) !== 1) {
            return null;
        }

        $value = (string) preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', $value);

        if ($value === '' || mb_strlen($value, 'UTF-8') > self::MAX || preg_match('/[\p{Cc}\p{Cf}\x{2028}\x{2029}]/u', $value) === 1) {
            return null;
        }

        return $value;
    }
}
