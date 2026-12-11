<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\PostLists;
use Plugins\G7\Builder\Data\WikiBoards;

/**
 * Recent posts data. Taken from `data()` of the g7-home-widgets v0.5.0 recent posts widget (copied).
 *
 * Recent posts per board are the core `getBoardRecentPostsById()` result (a safe set). Secret posts follow the core
 * recent list's "title is public" rule: they are kept with `is_secret` (a lock and the title on screen). Wiki board
 * posts drop their category.
 */
final class RecentData implements BlockData
{
    public const ITEM_KEYS = ['id', 'board_slug', 'board_name', 'title', 'category', 'created_at',
        'created_at_formatted', 'view_count', 'comment_count', 'is_new', 'is_secret'];

    public function __construct(private readonly BoardSource $source) {}

    public function usesBoards(): bool
    {
        return true;
    }

    public function data(array $input, array $boards, Audience $audience): array
    {
        $perBoard = [];
        foreach ($boards as $board) {
            $perBoard[] = ['board' => $board, 'items' => $this->source->recentOfBoard($board['id'])];
        }

        return ['items' => self::assemble($perBoard, (int) ($input['limit'] ?? 10), WikiBoards::slugsIn($boards))];
    }

    /**
     * Plain assembly (kept apart for tests).
     *
     * @param  array<int, array{board: array{id: int, slug: string, name: string}, items: array<int, array<string, mixed>>}>  $perBoard
     * @param  array<int, string>  $wikiSlugs
     * @return array<int, array<string, mixed>>
     */
    public static function assemble(array $perBoard, int $limit, array $wikiSlugs): array
    {
        $items = PostLists::mergeRecent($perBoard, $limit, false);
        $items = PostLists::withCategory($items, null, $wikiSlugs);

        return PostLists::pick($items, self::ITEM_KEYS);
    }
}
