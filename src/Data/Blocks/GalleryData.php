<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\GallerySource;
use Plugins\G7\Builder\Data\PostLists;

/**
 * Gallery recent posts data. Taken from `data()` of the g7-home-widgets v0.5.0 gallery widget (copied).
 * Thumbnails follow the core `PostResource` rule (null for a secret post → a lock on screen). A post without a
 * thumbnail is kept and drawn with a stand-in frame. Image-delivery copies are applied to all blocks at once by
 * {@see \Plugins\G7\Builder\View\BlockDataService}.
 */
final class GalleryData implements BlockData
{
    public const ITEM_KEYS = ['id', 'board_slug', 'board_name', 'title', 'thumbnail', 'is_secret',
        'created_at', 'created_at_formatted'];

    public function __construct(private readonly GallerySource $source) {}

    public function usesBoards(): bool
    {
        return true;
    }

    public function data(array $input, array $boards, Audience $audience): array
    {
        $perBoard = [];
        foreach ($boards as $board) {
            $perBoard[] = ['board' => $board, 'items' => $this->source->ofBoard($board, $audience)];
        }

        return ['items' => self::assemble($perBoard, (int) ($input['limit'] ?? 8))];
    }

    /**
     * @param  array<int, array{board: array{id: int, slug: string, name: string}, items: array<int, array<string, mixed>>}>  $perBoard
     * @return array<int, array<string, mixed>>
     */
    public static function assemble(array $perBoard, int $limit): array
    {
        $items = PostLists::pick(PostLists::mergeRecent($perBoard, $limit, false), self::ITEM_KEYS);

        foreach ($items as $i => $item) {
            // a secret post's thumbnail is emptied whoever asks (the list source empties it too; this is a second guard)
            if (! empty($item['is_secret'])) {
                $items[$i]['thumbnail'] = null;
            }
            $items[$i]['has_thumbnail'] = is_string($items[$i]['thumbnail']) && $items[$i]['thumbnail'] !== '';
        }

        return $items;
    }
}
