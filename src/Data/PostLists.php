<?php

namespace Plugins\G7\Builder\Data;

/**
 * Merging and cutting post lists — pure functions.
 * Taken from the g7-home-widgets v0.5.0 post list helpers (copied; only the namespace changed).
 */
final class PostLists
{
    /**
     * Merges the per-board lists into the newest n posts.
     *
     * Each item gets its board slug and name (the core per-board result has neither). Sorted by the written-at string
     * (one format within a request) descending, then by id descending.
     *
     * @param  array<int, array{board: array{id: int, slug: string, name: string}, items: array<int, array<string, mixed>>}>  $perBoard
     * @param  int  $limit  how many to keep
     * @param  bool  $dropSecret  whether secret posts (`is_secret`) are left out
     * @return array<int, array<string, mixed>>
     */
    public static function mergeRecent(array $perBoard, int $limit, bool $dropSecret): array
    {
        $all = [];
        foreach ($perBoard as $entry) {
            foreach ($entry['items'] as $item) {
                if ($dropSecret && ! empty($item['is_secret'])) {
                    continue;
                }
                $item['board_slug'] = $entry['board']['slug'];
                $item['board_name'] = $entry['board']['name'];
                $all[] = $item;
            }
        }

        usort($all, static function (array $a, array $b): int {
            $byTime = strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));

            return $byTime !== 0 ? $byTime : ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        });

        return array_slice($all, 0, max(0, $limit));
    }

    /**
     * Keeps only items of the given board slugs, the first n (original order kept).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, string>  $slugs
     * @return array<int, array<string, mixed>>
     */
    public static function keepBoards(array $items, array $slugs, int $limit): array
    {
        $allowed = array_fill_keys($slugs, true);
        $out = [];
        foreach ($items as $item) {
            if (isset($allowed[$item['board_slug'] ?? ''])) {
                $out[] = $item;
                if (count($out) >= $limit) {
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Fills empty board names from the readable board list already at hand (slug → name).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, string>  $namesBySlug
     * @return array<int, array<string, mixed>>
     */
    public static function fillBoardNames(array $items, array $namesBySlug): array
    {
        foreach ($items as $i => $item) {
            if (($item['board_name'] ?? '') === '' || $item['board_name'] === null) {
                $items[$i]['board_name'] = $namesBySlug[$item['board_slug'] ?? ''] ?? '';
            }
        }

        return $items;
    }

    /**
     * Sets the category (when there is one) and drops it for wiki board posts — the screen shows "board name ·
     * category", a wiki only the name.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, string|null>|null  $categories  id => category (null: keep the item's own category)
     * @param  array<int, string>  $wikiSlugs  wiki board slugs
     * @return array<int, array<string, mixed>>
     */
    public static function withCategory(array $items, ?array $categories, array $wikiSlugs): array
    {
        $wiki = array_fill_keys($wikiSlugs, true);
        foreach ($items as $i => $item) {
            $category = $categories === null ? ($item['category'] ?? null) : ($categories[(int) ($item['id'] ?? 0)] ?? null);
            $category = is_string($category) && $category !== '' ? $category : null;
            $items[$i]['category'] = isset($wiki[$item['board_slug'] ?? '']) ? null : $category;
        }

        return $items;
    }

    /**
     * Keeps only the given keys of each item (fixed answer size and exposed fields).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, string>  $keys
     * @return array<int, array<string, mixed>>
     */
    public static function pick(array $items, array $keys): array
    {
        return array_map(static function (array $item) use ($keys): array {
            $row = [];
            foreach ($keys as $key) {
                $row[$key] = $item[$key] ?? null;
            }

            return $row;
        }, $items);
    }
}
