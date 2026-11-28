<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\PostLists;

/**
 * 뉴스 티커 데이터. 원본: g7-home-widgets v0.5.0 src/Home/Widgets/TickerWidget.php `data()`(복사).
 * 비밀글은 뺀다(0.3.0 공지 티커 정책). 움직임은 화면 CSS 가 맡고 봇 화면에는 같은 목록이 정적 링크로 나간다.
 */
final class TickerData implements BlockData
{
    public const ITEM_KEYS = ['id', 'board_slug', 'title', 'created_at', 'created_at_formatted'];

    public function __construct(private readonly BoardSource $source) {}

    public function type(): string
    {
        return 'ticker';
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

        return self::assemble($perBoard, (int) ($input['limit'] ?? 5));
    }

    /**
     * 순수 조립. `rows` 는 화면 CSS 움직임(줄 수)에 쓴다.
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
