<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `webzine` — recent posts with thumbnail, title, summary, board and category, and date. The summary and the thumbnail
 * come from the public contract `WebzineCards` of g7-webzine-addon; while that add-on is missing or off, recent posts
 * (`recent`) are drawn instead with the same fields (title, icon, boards, count).
 * Data: {@see \Plugins\G7\Builder\Data\Blocks\WebzineData}
 */
final class WebzineBlock extends BoardListBlock
{
    public function type(): string
    {
        return 'webzine';
    }

    protected function defaultIcon(): string
    {
        return 'newspaper';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\WebzineData::class;
    }

    protected function defaultLimit(): int
    {
        return 5;
    }
}
