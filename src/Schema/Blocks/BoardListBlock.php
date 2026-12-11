<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * What the board list blocks share: the choice of boards (all · only the ones picked · all but the ones picked, up to
 * 500 ids) and how many posts (1–20).
 *
 * Every board the reader may read is the default. A type with a default board (the ticker: `notice`) starts with "only
 * that one": the server's default names it by slug ({@see \Plugins\G7\Builder\Data\BoardScope::resolve()} finds its id
 * among the readable boards), and the admin screen fills in the id from the board list when a block is added.
 */
abstract class BoardListBlock extends DataBlock
{
    public const LIMIT_MIN = 1;

    public const LIMIT_MAX = 20;

    abstract protected function defaultLimit(): int;

    /** Slug of the default board (null: all boards) */
    protected function defaultBoardSlug(): ?string
    {
        return null;
    }

    /**
     * The type's own fields, after the boards and the count.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function extraFields(): array
    {
        return [];
    }

    protected function sharedEmpty(): bool
    {
        return true;
    }

    protected function ownFields(): array
    {
        $slug = $this->defaultBoardSlug();
        $boards = $slug === null
            ? ['kind' => 'boards', 'default' => ['mode' => 'all', 'ids' => []]]
            : ['kind' => 'boards', 'default' => ['mode' => 'only', 'ids' => [], 'slug' => $slug], 'default_slug' => $slug];

        return [
            'boards' => $boards,
            'limit' => ['kind' => 'int', 'min' => self::LIMIT_MIN, 'max' => self::LIMIT_MAX, 'default' => $this->defaultLimit()],
        ] + $this->extraFields();
    }
}
