<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Walks a whole layout (any block, any field) for references to uploaded files — pure functions shared by
 * {@see IconRef} and {@see ImageRef}, which differ only in how a string is read as a file name.
 */
final class RefWalk
{
    /**
     * Every file name found anywhere in the layout, in first-seen order.
     *
     * @param  callable(string): string  $nameOf  file name of a reference, '' when the string is not one
     * @return list<string>
     */
    public static function collect(mixed $config, callable $nameOf): array
    {
        $out = [];
        $walk = static function (mixed $v) use (&$walk, &$out, $nameOf): void {
            if (is_string($v)) {
                $name = $nameOf($v);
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
     * The layout with every reference whose file is gone replaced by ''.
     *
     * @param  callable(string): string  $nameOf
     * @param  callable(string): bool  $exists  by file name
     */
    public static function drop(mixed $config, callable $nameOf, callable $exists): mixed
    {
        if (is_string($config)) {
            $name = $nameOf($config);

            return $name !== '' && ! $exists($name) ? '' : $config;
        }
        if (is_array($config)) {
            foreach ($config as $k => $v) {
                $config[$k] = self::drop($v, $nameOf, $exists);
            }
        }

        return $config;
    }
}
