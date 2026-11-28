<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `recent` — 최근 게시물(고른 게시판들의 글을 작성일 순으로 합친다). home-widgets `recent` 위젯 흡수.
 * 데이터: {@see \Plugins\G7\Builder\Data\Blocks\RecentData}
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
