<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\GallerySource;
use Plugins\G7\Builder\Data\PostLists;

/**
 * 갤러리 최근글 데이터. 원본: g7-home-widgets v0.5.0 src/Home/Widgets/GalleryWidget.php `data()`(복사).
 * 썸네일은 코어 `PostResource` 규칙(비밀글은 null → 화면 자물쇠). 썸네일이 없는 글은 빼지 않고 대체 틀로 그린다.
 * image-delivery 변환본은 {@see \Plugins\G7\Builder\View\BlockDataService} 가 모든 블록을 모아 한 번에 입힌다.
 */
final class GalleryData implements BlockData
{
    public const ITEM_KEYS = ['id', 'board_slug', 'board_name', 'title', 'thumbnail', 'is_secret',
        'created_at', 'created_at_formatted'];

    public function __construct(private readonly GallerySource $source) {}

    public function type(): string
    {
        return 'gallery';
    }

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
            // 비밀글은 호출자와 무관하게 썸네일을 비운다(목록 원천에서도 비우지만 여기서 한 번 더 막는다).
            if (! empty($item['is_secret'])) {
                $items[$i]['thumbnail'] = null;
            }
            $items[$i]['has_thumbnail'] = is_string($items[$i]['thumbnail']) && $items[$i]['thumbnail'] !== '';
        }

        return $items;
    }
}
