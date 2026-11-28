<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `gallery` — 갤러리 최근글(썸네일 카드 격자). 비밀글은 제목만·썸네일 자리는 자물쇠. home-widgets `gallery` 위젯 흡수.
 * 데이터: {@see \Plugins\G7\Builder\Data\Blocks\GalleryData}
 */
final class GalleryBlock extends BoardListBlock
{
    public function type(): string
    {
        return 'gallery';
    }

    protected function defaultIcon(): string
    {
        return 'images';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\GalleryData::class;
    }

    protected function defaultLimit(): int
    {
        return 8;
    }
}
