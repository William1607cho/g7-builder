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
 * Webzine recent posts data. Taken from `data()` of the g7-home-widgets v0.5.0 webzine widget (copied).
 *
 * The post list takes the same core path as the gallery; only summaries and thumbnails come from the g7-webzine-addon
 * public contract `WebzineCards`. Without the addon this provider is not used —
 * {@see \Plugins\G7\Builder\View\BlockDataService} draws recent posts with the same field values instead.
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
        // card values do not depend on the user (secret posts are emptied for everyone) → cached briefly by contract input
        $cards = $contractInput === [] ? [] : $this->cache->remember(
            'webzine:'.sha1((string) json_encode($contractInput)),
            fn () => $this->contracts->webzineCards($contractInput),
        );

        return ['items' => PostLists::pick(WebzineItems::apply($items, is_array($cards) ? $cards : []), self::ITEM_KEYS)];
    }
}
