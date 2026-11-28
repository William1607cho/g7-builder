<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Data\GallerySource;
use Plugins\G7\Builder\Data\PostLists;
use Plugins\G7\Builder\Data\WebzineItems;
use Plugins\G7\Builder\Data\WikiBoards;

/**
 * 웹진 최근글 데이터. 원본: g7-home-widgets v0.5.0 src/Home/Widgets/WebzineWidget.php `data()`(복사).
 *
 * 글 목록은 갤러리와 같은 코어 경로, 요약·썸네일만 g7-webzine-addon 공개 계약 `WebzineCards` 로 받는다.
 * 애드온이 없으면 이 제공자는 쓰이지 않는다 — {@see \Plugins\G7\Builder\View\BlockDataService} 가 같은 칸 값으로
 * 최근 게시물을 대신 그린다.
 */
final class WebzineData implements BlockData
{
    public const ITEM_KEYS = ['id', 'board_slug', 'board_name', 'title', 'category', 'summary', 'thumbnail',
        'has_thumbnail', 'fallback_image', 'is_secret', 'created_at', 'created_at_formatted'];

    public function __construct(
        private readonly GallerySource $source,
        private readonly ExtensionContract $contracts,
        private readonly BlockDataCache $cache,
    ) {}

    public function type(): string
    {
        return 'webzine';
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
        $items = PostLists::mergeRecent($perBoard, (int) ($input['limit'] ?? 5), false);
        $items = PostLists::withCategory($items, null, WikiBoards::slugsIn($boards));

        $contractInput = WebzineItems::contractInput($items);
        // 카드 값은 사용자와 무관하다(비밀글은 누구에게나 비운다) → 계약 입력 묶음으로 짧게 캐시한다.
        $cards = $contractInput === [] ? [] : $this->cache->remember(
            'webzine:'.sha1((string) json_encode($contractInput)),
            fn () => $this->contracts->webzineCards($contractInput),
        );

        return ['items' => PostLists::pick(WebzineItems::apply($items, is_array($cards) ? $cards : []), self::ITEM_KEYS)];
    }
}
