<?php

namespace Plugins\G7\Builder\Data;

use Modules\Sirsoft\Board\Http\Resources\PostResource;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostService;

/**
 * Board post lists for the gallery and webzine blocks — following the core board list path as it is.
 * Taken from the g7-home-widgets v0.5.0 gallery source (copied; only the namespace and cache class changed), with the
 * context value ({@see Audience}).
 *
 * `PostService::buildListParams()` → `PostService::getPosts(…, 'user', $board)` → board relation set → `PostResource`.
 * The thumbnail is `PostResource`'s `thumbnail`; swapping in image-delivery copies happens after the cache.
 *
 * - Replies and posts not in the published state are left out.
 * - **A secret post's thumbnail is null whoever asks** — a list shared through the cache must hold nothing that
 *   depends on the user.
 * - Cache ({@see BlockDataCache::userBound()}): guest requests read and write it. A signed-in request in the caller
 *   context queries every time (list permission ranges may differ per user). In the guest context (bot path) a
 *   signed-in request only **reads** what guest requests stored; when nothing is there the answer is **an empty list
 *   without calling the core** (no write) — the core list query, its result hooks and `PostResource` run as the
 *   current signed-in user, and an extension hook that widens the result per user could leak into the shared SEO cache.
 */
final class BoardGallerySource implements GallerySource
{
    public const POOL = 20;

    public function __construct(
        private readonly BoardService $boards,
        private readonly PostService $posts,
        private readonly BlockDataCache $cache,
    ) {}

    public function ofBoard(array $board, Audience $audience): array
    {
        $rows = $this->cache->userBound(
            'gallery:'.$board['id'].':'.self::POOL,
            fn () => $this->load($board['slug']),
            cacheForCaller: false,
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function load(string $slug): array
    {
        $board = $this->boards->getBoardBySlug($slug, checkScope: false);
        if (! $board || ! $board->is_active) {
            return [];
        }
        $params = $this->posts->buildListParams([], ['context' => 'user', 'board' => $board]);
        $page = $this->posts->getPosts($slug, $params['filters'], self::POOL, false, 'user', $board);

        $rows = [];
        foreach ($page as $post) {
            $post->setRelation('board', $board);
            $r = (new PostResource($post))->resolve(request());
            if (! empty($r['parent_id']) || ($r['status'] ?? null) !== 'published') {
                continue;
            }
            $secret = (bool) ($r['is_secret'] ?? false);
            $rows[] = [
                'id' => (int) $r['id'],
                'title' => (string) ($r['title'] ?? ''),
                'category' => $r['category'] ?? null,
                'is_secret' => $secret,
                'thumbnail' => $secret ? null : ($r['thumbnail'] ?? null),
                'created_at' => $r['created_at'] ?? '',
                'created_at_formatted' => $r['created_at_formatted'] ?? '',
            ];
        }

        return $rows;
    }
}
