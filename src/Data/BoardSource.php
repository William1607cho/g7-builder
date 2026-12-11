<?php

namespace Plugins\G7\Builder\Data;

/**
 * The way block providers get board posts — implemented by {@see BoardPostsSource} (the core board service adapter).
 *
 * An interface so the forced guest view on the bot path can be tested without the framework (a fake source is put in).
 * An internal contract of the builder — not offered to other extensions.
 */
interface BoardSource
{
    /**
     * Readable active boards for the context (core display order).
     *
     * @return array<int, array{id: int, slug: string, name: string}>
     */
    public function readableBoards(Audience $audience): array;

    /**
     * Recent posts of a board (a safe set that does not depend on the user — deleted, replies and unpublished left out,
     * `is_secret` included).
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentOfBoard(int $boardId): array;

    /**
     * Popular posts pool (core cache — secret posts left out). The provider narrows the boards again to the context's.
     *
     * @return array<int, array<string, mixed>>
     */
    public function popular(string $period, int $limit): array;

    /**
     * @param  array<int, int>  $ids
     * @return array<int, string|null>
     */
    public function categoriesOf(array $ids): array;
}
