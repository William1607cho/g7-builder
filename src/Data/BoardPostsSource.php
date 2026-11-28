<?php

namespace Plugins\G7\Builder\Data;

use App\Providers\AuthServiceProvider;
use Modules\Sirsoft\Board\Models\Post;
use Modules\Sirsoft\Board\Services\BoardService;

/**
 * 코어 게시판 서비스 어댑터 — 빌더 블록이 게시판 데이터를 얻는 통로(최근글·인기글·티커).
 * 원본: g7-home-widgets v0.5.0 src/Home/BoardPostsSource.php(복사·이름공간·캐시 클래스만 바꿈). 1d-1: 문맥({@see Audience}).
 *
 * 판정은 모두 코어가 한다(재구현하지 않는다).
 * - 열람 가능 게시판(호출자): `getReadableActiveBoards()` (활성 + `sirsoft-board.{slug}.posts.read`, 현재 인증 사용자)
 * - 열람 가능 게시판(비회원 기준, 1d-1): `getActiveBoards()` 를 같은 권한 이름으로 코어 비회원 판정
 *   `AuthServiceProvider::checkGuestPermission()` 에 건다. `PermissionHelper::check($ability, null)` 은 null 이면 현재 인증
 *   사용자로 되돌아가므로 쓰지 않는다. 요청의 인증 상태는 바꾸지 않는다.
 * - 게시판별 최근글: `getBoardRecentPostsById()` (삭제·답글·발행 상태 제외, `is_secret` 값 제공 — 사용자와 무관)
 * - 인기글: `getCachedPopularPosts()` (코어 캐시, 비밀글 제외·기간·정렬. 게시판 범위는 제공자가 문맥 기준 게시판으로 다시 좁힌다)
 *
 * 1d-2(명령서 4-1): 게시판별 최근글(코어가 현재 인증 사용자의 읽기 범위·확장 조건을 건다)과 인기글(코어가 현재 인증 사용자
 * 기준으로 거른다)은 {@see BlockDataCache::userBound()} 로 부른다 — 로그인한 봇 요청은 비회원 요청이 만든 캐시만 쓰고,
 * 없으면 코어를 부르지 않고 빈 목록이다(쓰기 없음). 사람 화면은 그대로다(최근글은 로그인 요청끼리의 칸에 담고, 인기글은 매번 코어).
 *
 * 1d-3(명령서 4-2): 사람 화면 로그인 최근글 칸은 권한 범위가 같은 사용자끼리만(`s:<지문>`) 공유한다. 게시판 id 를 넘겨
 * 읽기 범위가 「본인」인 게시판은 캐시를 건너뛴다({@see BlockDataCache} 머리말).
 */
final class BoardPostsSource implements BoardSource
{
    /** 게시판별 최근글 풀 크기 — 최근글(최대 20)·티커(최대 20)가 함께 쓴다 */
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
     * 비회원 기준 열람 가능 게시판 — 순수 함수(시험용으로 따로 둔다). 순서는 받은 그대로.
     *
     * @param  iterable<array{id: int, slug: string, name: string}>  $active  활성 게시판(코어 표시 순서)
     * @param  callable(string): bool  $guestCan  slug → 비회원 열람 권한(코어 판정)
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
     * @param  iterable<object>  $boards  코어 게시판 모델 모음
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
     * 게시글 id 묶음의 분류를 한 번에 읽는다 — 코어 인기글 결과에 분류가 없어서다(id 는 코어가 이미 걸러 준 목록).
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
