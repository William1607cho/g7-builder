<?php

namespace Plugins\G7\Builder\Data;

/**
 * Wiki board check — in recent, popular and webzine lists a wiki board post shows only its board name, no category.
 * Taken from the g7-home-widgets v0.5.0 wiki board helper (copied; only the namespace changed).
 *
 * Core board attributes cannot tell a wiki apart. The settings key `wiki_boards` that g7-light-wiki publishes
 * (`[{board_id, front_post_id}]`) is read with the core settings helper `plugin_settings('g7-light-wiki')` (no code
 * dependency). Without the plugin, or with it turned off, the list is empty.
 */
final class WikiBoards
{
    public const PLUGIN = 'g7-light-wiki';

    public const KEY = 'wiki_boards';

    /**
     * @return array<int, int>
     */
    public static function ids(): array
    {
        $all = function_exists('plugin_settings') ? plugin_settings(self::PLUGIN) : [];

        return self::idsFrom(is_array($all) ? ($all[self::KEY] ?? []) : []);
    }

    /**
     * Slugs of the wiki boards among the given boards.
     *
     * @param  array<int, array{id: int, slug: string, name: string}>  $boards
     * @param  array<int, int>|null  $wikiIds  wiki board ids (null: read from the settings — tests pass their own)
     * @return array<int, string>
     */
    public static function slugsIn(array $boards, ?array $wikiIds = null): array
    {
        $wiki = array_fill_keys($wikiIds ?? self::ids(), true);

        return array_values(array_map(fn (array $b) => $b['slug'], array_filter($boards, fn (array $b) => isset($wiki[(int) $b['id']]))));
    }

    /**
     * Takes only the board ids from the settings value (malformed rows are dropped). Pure.
     *
     * @return array<int, int>
     */
    public static function idsFrom(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }
        $ids = [];
        foreach ($rows as $row) {
            $id = is_array($row) ? ($row['board_id'] ?? null) : null;
            if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }
}
