<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;

/**
 * Puts together what one block type needs per request. Pairs with the block declaration
 * ({@see \Plugins\G7\Builder\Schema\Blocks\DataBlock}, which names its provider class).
 *
 * It decides nothing about permissions, secret or deleted posts — it only joins and cuts what the core board service
 * has already decided.
 */
interface BlockData
{
    /** Does it use the board choice (HTML does not) */
    public function usesBoards(): bool;

    /**
     * @param  array<string, mixed>  $input  cleaned values of the type's own fields (`_data`)
     * @param  array<int, array{id: int, slug: string, name: string}>  $boards  the boards this block uses (permissions of
     *                                                                        the audience and the choice already applied)
     * @param  Audience  $audience  for whom (bot pages: a guest); decisions outside boards (caching etc.) follow it too
     * @return array<string, mixed> what the block node reads (`items`, `periods`, `html` …)
     */
    public function data(array $input, array $boards, Audience $audience): array;
}
