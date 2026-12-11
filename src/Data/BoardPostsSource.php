<?php

namespace Plugins\G7\Builder\Data;

use App\Providers\AuthServiceProvider;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Services\BoardService;

/**
 * Core board service adapter — the way builder blocks get board data (recent, popular, ticker).
 * Taken from the g7-home-widgets v0.5.0 board posts source (copied; only the namespace and cache class changed), with
 * the context value ({@see Audience}).
 *
 * Every decision is the core's (nothing is reimplemented).
 * - Readable boards (caller): `getReadableActiveBoards()` (active + `sirsoft-board.{slug}.posts.read`, current user)
 * - Readable boards (as a guest): `getActiveBoards()` checked with the same permission name by the core guest check
 *   `AuthServiceProvider::checkGuestPermission()`. `PermissionHelper::check($ability, null)` is not used: with null it
 *   falls back to the current signed-in user. The request's sign-in state is never changed.
 * - Recent posts per board: `getBoardRecentPostsById()` (deleted, replies and unpublished left out; `is_secret` given —
 *   the same for every user)
 * - Popular posts: `getCachedPopularPosts()` (core cache; secret posts left out, period and order. The provider narrows
 *   the boards again to those of the context)
 *
 * Recent posts per board (the core applies the current user's read range and extension conditions) and popular posts
 * (the core filters for the current user) go through {@see BlockDataCache::userBound()}: a signed-in bot request uses
 * only what guest requests stored, and when nothing is there gets an empty list without calling the core (no write).
 * The visitor screen is unchanged (recent posts in the signed-in requests' slot, popular posts from the core each time).
 *
 * The visitor screen's signed-in recent posts slot is shared only between users with the same permission range
 * (`s:<fingerprint>`). The board id is passed so a board whose read range is "own posts" skips the cache (see the
 * {@see BlockDataCache} header).
 */
final class BoardPostsSource implements BoardSource
{
    /** Recent posts pool per board — shared by recent posts (up to 20) and the ticker (up to 20) */
    public const RECENT_POOL = 20;

    public const POPULAR_MIN_POOL = 50;

    public const POPULAR_POOL_FACTOR = 5;

    public function __construct(
        private readonly BoardService $boards,
        private readonly BlockDataCache $cache,
    ) {}

    public function readableBoards(Audience $audience): array
    {
        if ($audience->isGuest()) {
            return self::guestReadable(
                self::rows($this->boards->getActiveBoards('display_order', 'asc')),
                static fn (string $slug): bool => AuthServiceProvider::checkGuestPermission("sirsoft-board.{$slug}.posts.read") === true,
            );
        }

        return self::rows($this->boards->getReadableActiveBoards());
    }

    /**
     * Boards a guest may read — pure (kept apart for tests). The order is kept as given.
     *
     * @param  iterable<array{id: int, slug: string, name: string}>  $active  active boards (core display order)
     * @param  callable(string): bool  $guestCan  slug → guest read permission (core check)
     * @return array<int, array{id: int, slug: string, name: string}>
     */
    public static function guestReadable(iterable $active, callable $guestCan): array
    {
        $out = [];
        foreach ($active as $board) {
            if ($guestCan((string) $board['slug']) === true) {
                $out[] = $board;
            }
        }

        return $out;
    }

    /**
     * @param  iterable<object>  $boards  core board models
     * @return array<int, array{id: int, slug: string, name: string}>
     */
    private static function rows(iterable $boards): array
    {
        $out = [];
        foreach ($boards as $board) {
            $out[] = [
                'id' => (int) $board->id,
                'slug' => (string) $board->slug,
                'name' => (string) $board->getLocalizedName(),
            ];
        }

        return $out;
    }

    public function recentOfBoard(int $boardId): array
    {
        $rows = $this->cache->userBound(
            'recent:'.$boardId.':'.self::RECENT_POOL,
            fn () => $this->boards->getBoardRecentPostsById($boardId, self::RECENT_POOL),
            cacheForCaller: true,
            boardId: $boardId,
        );

        return is_array($rows) ? $rows : [];
    }

    public function popular(string $period, int $limit): array
    {
        $pool = max(self::POPULAR_MIN_POOL, $limit * self::POPULAR_POOL_FACTOR);
        $rows = $this->cache->userBound(
            'popular:'.$period.':'.$pool,
            fn () => $this->boards->getCachedPopularPosts($period, $pool),
            cacheForCaller: false,
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Reads the categories of a set of post ids at once — the core popular result has none (the ids come from a list the
     * core has already filtered).
     */
    public function categoriesOf(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        sort($ids);

        return $this->cache->remember('cat:'.sha1(implode(',', $ids)), fn () => Post::query()
            ->whereIn('id', $ids)
            ->pluck('category', 'id')
            ->map(fn ($c) => is_string($c) && $c !== '' ? $c : null)
            ->all());
    }
}
