<?php

namespace Plugins\G7\Builder\View;

/**
 * FAQ screen data helpers — pure functions over screen data (no HTTP, DB or cache).
 *
 * - {@see prefix()}: a general page can hold several template pieces, even the same template twice; each FAQ block's
 *   page-local state key gets the piece number in front so their open/closed states never mix.
 * - {@see openAll()}: on the bot page every answer is open — the two bot paths (home bot context, page bot self-call)
 *   mark every FAQ block with `open_all`. Visitors' screen data never carries it.
 */
final class FaqState
{
    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public static function prefix(array $sections, string $prefix): array
    {
        return self::map($sections, static function (array $blk) use ($prefix): array {
            $blk['state_key'] = $prefix.'-'.(string) ($blk['state_key'] ?? '');

            return $blk;
        });
    }

    /**
     * {@see prefix()} over a whole screen data value. The page piece path uses prefix() on sections; this one is for
     * callers that hold a whole view (tests and read-only checks). Home screen data never gets a prefix.
     *
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    public static function prefixView(array $view, string $prefix): array
    {
        if (is_array($view['sections'] ?? null)) {
            $view['sections'] = self::prefix($view['sections'], $prefix);
        }

        return $view;
    }

    /**
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    public static function openAll(array $view): array
    {
        if (is_array($view['sections'] ?? null)) {
            $view['sections'] = self::openSections($view['sections']);
        }

        return $view;
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public static function openSections(array $sections): array
    {
        return self::map($sections, static function (array $blk): array {
            $blk['open_all'] = true;

            return $blk;
        });
    }

    /**
     * Applies $fn to every FAQ block; anything not shaped like sections → columns → blocks is left as it is.
     *
     * @param  list<array<string, mixed>>  $sections
     * @param  callable(array<string, mixed>): array<string, mixed>  $fn
     * @return list<array<string, mixed>>
     */
    private static function map(array $sections, callable $fn): array
    {
        foreach ($sections as $s => $section) {
            if (! is_array($section) || ! is_array($section['cols'] ?? null)) {
                continue;
            }
            foreach ($section['cols'] as $c => $col) {
                if (! is_array($col) || ! is_array($col['blocks'] ?? null)) {
                    continue;
                }
                foreach ($col['blocks'] as $b => $blk) {
                    if (is_array($blk) && ($blk['type'] ?? null) === 'faq') {
                        $sections[$s]['cols'][$c]['blocks'][$b] = $fn($blk);
                    }
                }
            }
        }

        return $sections;
    }
}
