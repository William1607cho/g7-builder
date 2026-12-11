<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\PostLists;

/**
 * News ticker data. Taken from `data()` of the g7-home-widgets v0.5.0 ticker widget (copied).
 * Secret posts are left out (the notice ticker rule since home-widgets 0.3.0). The screen CSS does the motion; bot pages
 * get the same list as plain links.
 */
final class TickerData implements BlockData
{
    public const ITEM_KEYS = ['id', 'board_slug', 'title', 'created_at', 'created_at_formatted'];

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

        return self::assemble($perBoard, (int) ($input['limit'] ?? 5));
    }

    /**
     * Plain assembly. `rows` drives the screen CSS motion (the row count).
     *
     * @param  array<int, array{board: array{id: int, slug: string, name: string}, items: array<int, array<string, mixed>>}>  $perBoard
     * @return array{items: array<int, array<string, mixed>>, rows: string}
     */
    public static function assemble(array $perBoard, int $limit): array
    {
        $items = PostLists::pick(PostLists::mergeRecent($perBoard, $limit, true), self::ITEM_KEYS);

        return ['items' => $items, 'rows' => (string) max(1, count($items))];
    }
}
