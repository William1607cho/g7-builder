<?php

namespace Plugins\G7\Builder\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The builder's one place for exception logs.
 *
 * A log keeps **the exception class name, the code and a short reason key the builder chose** only. The exception message
 * (SQL, bound values, request values or layout text may be in it) and the trace are not kept. The core `report()` keeps
 * the message and trace too, so the builder does not call it.
 */
final class SafeLog
{
    public const PREFIX = '[g7-builder] ';

    /**
     * @param  array<string, mixed>  $context  more fields (names: lower-case letters and underscores; values: reason-key-shaped strings and integers only — anything else `?`)
     */
    public static function warning(string $reason, Throwable $e, array $context = []): void
    {
        Log::warning(self::PREFIX.self::key($reason), self::context($reason, $e, $context));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function error(string $reason, Throwable $e, array $context = []): void
    {
        Log::error(self::PREFIX.self::key($reason), self::context($reason, $e, $context));
    }

    /**
     * Log context — pure function.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, int|string>
     */
    public static function context(string $reason, Throwable $e, array $context = []): array
    {
        $out = ['reason' => self::key($reason), 'exception' => self::className($e), 'code' => self::code($e->getCode())];
        foreach ($context as $name => $value) {
            if (is_string($name) && preg_match('/^[a-z_]{1,20}$/', $name) === 1 && ! isset($out[$name])) {
                $out[$name] = is_int($value) ? $value : (is_string($value) ? self::key($value) : '?');
            }
        }

        return $out;
    }

    /** Exception name for screen and console notes (class name without the namespace — no message) */
    public static function shortName(Throwable $e): string
    {
        $name = self::className($e);
        $at = strrpos($name, '\\');

        return $at === false ? $name : substr($name, $at + 1);
    }

    /** Short reason key — 1–60 lower-case letters, digits, underscores, hyphens and spaces, else `?` */
    private static function key(string $value): string
    {
        return preg_match('/^[a-z0-9_ -]{1,60}$/', $value) === 1 ? $value : '?';
    }

    /** Exception class name — an anonymous class carries a file path, so only up to `class@anonymous` */
    private static function className(Throwable $e): string
    {
        $name = get_class($e);
        $at = strpos($name, '@anonymous');

        return $at === false ? $name : substr($name, 0, $at + strlen('@anonymous'));
    }

    /** The log code: an integer, or a short letters-and-digits code (a SQLSTATE), else 0 — plugin.php's warnPageShow() keeps a copy */
    private static function code(mixed $code): int|string
    {
        if (is_int($code)) {
            return $code;
        }

        return is_string($code) && preg_match('/^[A-Za-z0-9]{1,10}$/', $code) === 1 ? $code : 0;
    }
}
