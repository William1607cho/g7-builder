<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `recent` — recent posts of the picked boards, together in order of their date.
 * Data: {@see \Plugins\G7\Builder\Data\Blocks\RecentData}
 */
final class RecentBlock extends BoardListBlock
{
    public function type(): string
    {
        return 'recent';
    }

    protected function defaultIcon(): string
    {
        return 'clock';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\RecentData::class;
    }

    protected function defaultLimit(): int
    {
        return 10;
    }
}
