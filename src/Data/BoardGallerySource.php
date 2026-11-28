<?php

namespace Plugins\G7\Builder\Data;

use Modules\Sirsoft\Board\Http\Resources\PostResource;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostService;

/**
 * 갤러리·웹진 블록용 게시판 글 목록 — 코어 게시판 목록 경로를 그대로 따른다.
 * 원본: g7-home-widgets v0.5.0 src/Home/BoardGallerySource.php(복사·이름공간·캐시 클래스만 바꿈). 1d-1: 문맥({@see Audience}).
 *
 * `PostService::buildListParams()` → `PostService::getPosts(…, 'user', $board)` → board 관계 주입 → `PostResource`.
 * 썸네일은 `PostResource` 의 `thumbnail`. image-delivery 변환본으로 바꾸는 것은 캐시 뒤에서 한다.
 *
 * - 답글과 발행 상태가 아닌 글은 뺀다.
 * - **비밀글 썸네일은 호출자와 무관하게 null** — 목록을 캐시로 공유하려면 사용자에 따라 달라지는 값이 없어야 한다.
 * - 캐시({@see BlockDataCache::userBound()}): 비회원 요청은 읽고 쓴다. 로그인 요청은 호출자 기준이면 매번 조회(목록 권한 범위가
 *   사용자마다 다를 수 있다). 비회원 기준 문맥(봇 경로)이면 로그인 요청이어도 비회원 요청이 만든 캐시를 **읽기만** 하고,
 *   1d-2(명령서 4-1): 없으면 **코어를 부르지 않고 빈 목록**이다(쓰기 없음) — 코어 목록 조회·결과 훅·`PostResource` 가 현재 인증
 *   사용자 기준으로 돌아, 확장 훅이 사용자별로 결과를 늘리면 공용 SEO 캐시에 섞일 수 있기 때문이다.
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
