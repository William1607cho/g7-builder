<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\PostLists;
use Plugins\G7\Builder\Data\WikiBoards;

/**
 * 최근 게시물 데이터. 원본: g7-home-widgets v0.5.0 src/Home/Widgets/RecentWidget.php `data()`(복사).
 *
 * 게시판별 최근글은 코어 `getBoardRecentPostsById()` 결과(안전집합). 비밀글은 코어 최근글과 같은 "제목 공개"
 * 정책이라 빼지 않고 `is_secret` 을 싣는다(화면은 자물쇠 + 제목). 위키 게시판 글은 분류를 뺀다.
 */
final class RecentData implements BlockData
{
    public const ITEM_KEYS = ['id', 'board_slug', 'board_name', 'title', 'category', 'created_at',
        'created_at_formatted', 'view_count', 'comment_count', 'is_new', 'is_secret'];

    public function __construct(private readonly BoardSource $source) {}

    public function type(): string
    {
        return 'recent';
    }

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
     * 순수 조립(시험용으로 따로 둔다).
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
