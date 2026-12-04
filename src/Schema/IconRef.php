<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Addresses of uploaded icons — pure functions.
 *
 * An uploaded icon is served at `/api/plugins/g7-builder/icons/<32 hex>.<png|webp|jpg>` (the server names the file
 * from its content). Only addresses of exactly that shape are kept in a layout; anything else becomes empty.
 */
final class IconRef
{
    public const PREFIX = '/api/plugins/g7-builder/icons/';

    public const NAME_PATTERN = '/^[a-f0-9]{32}\.(png|webp|jpg)$/';

    /**
     * @return string the address when it is an uploaded icon address, else ''
     */
    public static function clean(mixed $value): string
    {
        return is_string($value) && self::nameOf($value) !== '' ? $value : '';
    }

    /**
     * @return string the file name of an uploaded icon address, else ''
     */
    public static function nameOf(string $url): string
    {
        if (! str_starts_with($url, self::PREFIX)) {
            return '';
        }
        $name = substr($url, strlen(self::PREFIX));

        return preg_match(self::NAME_PATTERN, $name) === 1 ? $name : '';
    }

    /**
     * Every uploaded icon file named anywhere in a layout (any block, any field), in first-seen order.
     *
     * @return list<string>
     */
    public static function collect(mixed $config): array
    {
        $out = [];
        $walk = static function (mixed $v) use (&$walk, &$out): void {
            if (is_string($v)) {
                $name = self::nameOf($v);
                if ($name !== '' && ! in_array($name, $out, true)) {
                    $out[] = $name;
                }
            } elseif (is_array($v)) {
                foreach ($v as $x) {
                    $walk($x);
                }
            }
        };
        $walk($config);

        return $out;
    }

    /**
     * The layout with every uploaded icon address whose file is gone replaced by '' (that item then shows its name).
     *
     * @param  callable(string): bool  $exists
     */
    public static function dropMissing(mixed $config, callable $exists): mixed
    {
        if (is_string($config)) {
            $name = self::nameOf($config);

            return $name !== '' && ! $exists($name) ? '' : $config;
        }
        if (is_array($config)) {
            foreach ($config as $k => $v) {
                $config[$k] = self::dropMissing($v, $exists);
            }
        }

        return $config;
    }
}
