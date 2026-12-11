<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `popular` — popular posts with period tabs (this week, this month, one year), all three lists in one answer.
 * `period` is the tab open at first; switching tabs only changes browser state (no new request). Bots get the list of
 * the first tab only. Data: {@see \Plugins\G7\Builder\Data\Blocks\PopularData}
 */
final class PopularBlock extends BoardListBlock
{
    public const PERIODS = ['week', 'month', 'year'];

    public function type(): string
    {
        return 'popular';
    }

    protected function defaultIcon(): string
    {
        return 'fire';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\PopularData::class;
    }

    protected function defaultLimit(): int
    {
        return 10;
    }

    /** each period draws its own empty notice */
    protected function sharedEmpty(): bool
    {
        return false;
    }

    protected function ownFields(): array
    {
        // `row: settings` (admin form only): the number of posts and the first tab are drawn as one table (stored data
        // unchanged); the other board lists have the number alone, which keeps a line of its own
        $fields = parent::ownFields();
        $fields['limit']['row'] = 'settings';

        return $fields;
    }

    protected function extraFields(): array
    {
        return [
            'period' => ['kind' => 'enum', 'values' => self::PERIODS, 'default' => 'week', 'row' => 'settings'],
        ];
    }
}
