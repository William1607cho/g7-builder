<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `gallery` — recent posts as a grid of thumbnail cards. A secret post shows its title only, with a lock in place of the
 * thumbnail. Data: {@see \Plugins\G7\Builder\Data\Blocks\GalleryData}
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
