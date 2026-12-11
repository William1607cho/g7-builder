<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `ticker` — news ticker: the latest posts of the picked boards, one line at a time, without secret posts.
 * Its box is the ticker band, not a card (overlay). It moves by CSS alone (`gbuilder-ticker-*`, no script).
 * Data: {@see \Plugins\G7\Builder\Data\Blocks\TickerData}
 */
final class TickerBlock extends BoardListBlock
{
    public function type(): string
    {
        return 'ticker';
    }

    protected function defaultIcon(): string
    {
        return 'bullhorn';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\TickerData::class;
    }

    protected function defaultLimit(): int
    {
        return 5;
    }

    /**
     * The notice board alone. Without such a board (or when the reader may not read it) nothing is picked, the list is
     * empty and no ticker is drawn.
     */
    protected function defaultBoardSlug(): ?string
    {
        return 'notice';
    }

    protected function wrapClass(): string
    {
        return 'gbuilder:min-w-0';
    }

    /** The title is a label at the left of the band (no card head) */
    protected function card(): bool
    {
        return false;
    }

    /** An empty list draws nothing at all */
    protected function sharedEmpty(): bool
    {
        return false;
    }
}
