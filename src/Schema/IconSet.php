<?php

namespace Plugins\G7\Builder\Schema;

/**
 * The icons a block title may have — the names in `resources/icons/icons.json` (the one source).
 *
 * The generators make the inline SVG set (`dist/js/plugin.iife.js`) and the admin icon list from the same file. A name
 * that is not in it becomes the field's default when saved (the set would draw nothing for it).
 */
final class IconSet
{
    public const NAME_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+){0,5}$/D';

    /** @var list<string>|null */
    private static ?array $cache = null;

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $path = dirname(__DIR__, 2).'/resources/icons/icons.json';
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $icons = is_array($data['icons'] ?? null) ? $data['icons'] : [];
        $out = [];

        foreach ($icons as $name) {
            if (is_string($name) && preg_match(self::NAME_PATTERN, $name) === 1 && ! in_array($name, $out, true)) {
                $out[] = $name;
            }
        }

        return self::$cache = $out;
    }

    public static function has(string $name): bool
    {
        return in_array($name, self::names(), true);
    }
}
