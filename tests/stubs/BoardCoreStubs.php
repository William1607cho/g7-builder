<?php

/*
 * 1d-2(명령서 4-1) 시험용 — 코어 게시판 모듈의 아주 작은 가짜. 실제 빌더 원천(BoardPostsSource·BoardGallerySource)과
 * 블록 데이터 캐시를 그대로 돌리려고 쓴다. 코어가 없을 때만 선언한다.
 *
 * 흉내 내는 것(코어 7.2.0 동작의 요지):
 * - 게시판 3개: notice(1)·free(2) 는 비회원 열람 가능, members(3) 는 로그인 사용자만.
 * - 「현재 인증 사용자」(Auth::$user)에 따라 결과가 달라지는 호출: 게시판별 최근글(읽기 범위·확장 조건), 인기글(열람 권한 거르기),
 *   게시판 글 목록(getPosts 'user' — 결과 훅). 확장 훅이 사용자별로 결과를 늘리는 경우를 G7bCore::$expand 로 흉내 낸다.
 * - 호출 횟수를 센다(봇 경로 + 로그인 + 캐시 없음 → 코어 호출 0 을 확인).
 */

namespace {
    final class G7bCore
    {
        /** @var array<string, int> 호출 횟수 */
        public static array $calls = [];

        /** @var (Closure(object): list<array<string, mixed>>)|null 사용자별로 결과를 늘리는 가짜 확장 훅(시험에서만 등록) */
        public static ?Closure $expand = null;

        public static function reset(): void
        {
            self::$calls = [];
            self::$expand = null;
            G7bScope::reset();
        }

        public static function hit(string $name): void
        {
            self::$calls[$name] = (self::$calls[$name] ?? 0) + 1;
        }

        /** @return list<array{id: int, slug: string, guest: bool}> */
        public static function boards(): array
        {
            return [
                ['id' => 1, 'slug' => 'notice', 'guest' => true],
                ['id' => 2, 'slug' => 'free', 'guest' => true],
                ['id' => 3, 'slug' => 'members', 'guest' => false],
                ...G7bScope::boards(),
            ];
        }

        /** @return list<array<string, mixed>> 게시판의 글(원본) */
        public static function posts(int $boardId): array
        {
            $rows = [
                1 => [['id' => 11, 'title' => 'n1', 'created_at' => '2026-11-20 10:00:00', 'is_secret' => false, 'category' => null, 'thumbnail' => null]],
                2 => [['id' => 21, 'title' => 'f1', 'created_at' => '2026-11-21 10:00:00', 'is_secret' => false, 'category' => '잡담', 'thumbnail' => '/storage/f1.png'],
                    ['id' => 22, 'title' => 's', 'created_at' => '2026-11-22 10:00:00', 'is_secret' => true, 'category' => null, 'thumbnail' => '/storage/s.png']],
                3 => [['id' => 31, 'title' => 'm1', 'created_at' => '2026-11-23 10:00:00', 'is_secret' => false, 'category' => null, 'thumbnail' => '/storage/m1.png']],
            ][$boardId] ?? [];

            return [...$rows, ...G7bScope::posts($boardId)];
        }

        public static function canRead(array $board): bool
        {
            if (G7bScope::$on) {
                return G7bScope::allows("sirsoft-board.{$board['slug']}.posts.read", \Illuminate\Support\Facades\Auth::user());
            }

            return $board['guest'] || \Illuminate\Support\Facades\Auth::check();
        }

        /** 사용자별로 늘어난 글(가짜 확장 훅) — 로그인했을 때만 */
        public static function extra(int $boardId): array
        {
            $user = \Illuminate\Support\Facades\Auth::user();
            if ($user === null || self::$expand === null) {
                return [];
            }

            return array_values(array_filter((self::$expand)($user), static fn (array $p): bool => ($p['board_id'] ?? 0) === $boardId));
        }

        public static function boardById(int $id): ?array
        {
            foreach (self::boards() as $b) {
                if ($b['id'] === $id) {
                    return $b;
                }
            }

            return null;
        }
    }

    final class G7bBoardModel
    {
        public bool $is_active = true;

        public array $categories = [];

        public function __construct(public int $id, public string $slug) {}

        public function getLocalizedName(): string
        {
            return strtoupper($this->slug);
        }
    }

    final class G7bPostModel
    {
        public function __construct(public array $row) {}

        public function setRelation(string $name, mixed $value): void {}
    }

    final class G7bColl
    {
        public function __construct(private array $items) {}

        public function map(callable $fn): self
        {
            return new self(array_map($fn, $this->items));
        }

        public function all(): array
        {
            return $this->items;
        }

        /** 1d-3: 역할 id 묶음(`roles()->pluck('roles.id')`) — 이미 id 목록이라 그대로 */
        public function pluck(string $column): self
        {
            return $this;
        }
    }

    final class G7bQuery
    {
        private array $ids = [];

        public function whereIn(string $col, array $ids): self
        {
            $this->ids = $ids;

            return $this;
        }

        public function pluck(string $value, string $key): G7bColl
        {
            G7bCore::hit('categories');
            $out = [];
            foreach (G7bCore::boards() as $b) {
                foreach (G7bCore::posts($b['id']) as $p) {
                    if (in_array($p['id'], $this->ids, true)) {
                        $out[$p['id']] = $p['category'];
                    }
                }
            }

            return new G7bColl($out);
        }
    }

    // request() 는 FrameworkStubs.php 가 선언한다(먼저 읽힌다).
    // 1d-3(4-2): 권한 범위 가짜(G7bScope·G7bUser·PermissionHelper·HookManager)는 따로 둔다.
    require_once __DIR__.'/ScopeStubs.php';
}

namespace App\Providers {
    if (! class_exists(AuthServiceProvider::class, false)) {
        final class AuthServiceProvider
        {
            public static function checkGuestPermission(string $ability): ?bool
            {
                foreach (\G7bCore::boards() as $b) {
                    if ($ability === "sirsoft-board.{$b['slug']}.posts.read") {
                        return $b['guest'] ? true : null;
                    }
                }

                return null;
            }
        }
    }
}

// 1e-2(4-1): 코어 Post 가 늘 붙는 프레임워크 스코프 두 개의 이름만 흉내(내용 없음 — 판정은 클래스 이름으로만 한다)
namespace Illuminate\Database\Eloquent {
    if (! class_exists(SoftDeletingScope::class, false)) {
        class SoftDeletingScope {}
    }
}

namespace Laravel\Scout {
    if (! class_exists(SearchableScope::class, false)) {
        class SearchableScope {}
    }
}

namespace Modules\Sirsoft\Board\Models {
    if (! class_exists(Post::class, false)) {
        final class Post
        {
            /** 1e(4-7): 확장이 붙인 전역 쿼리 스코프 흉내(시험이 바꾼다) */
            public static array $scopes = [];

            /** 1e-2(4-1): 만든 횟수 — 「요청당 판정 1회」 시험이 센다 */
            public static int $made = 0;

            public function __construct()
            {
                self::$made++;
            }

            public static function query(): \G7bQuery
            {
                return new \G7bQuery;
            }

            /** 1e-2(4-1): 참이면 스코프 목록 조회가 예외로 끝난다 */
            public static bool $scopesFail = false;

            public function getGlobalScopes(): array
            {
                if (self::$scopesFail) {
                    throw new \RuntimeException('스코프 목록 실패');
                }

                return self::$scopes;
            }
        }
    }
}

namespace Modules\Sirsoft\Board\Services {
    if (! class_exists(BoardService::class, false)) {
        class BoardService
        {
            /** @return list<\G7bBoardModel> */
            public function getActiveBoards(string $orderBy = 'created_at', string $orderDirection = 'desc'): array
            {
                \G7bCore::hit('active_boards');

                return array_map(static fn (array $b) => new \G7bBoardModel($b['id'], $b['slug']), \G7bCore::boards());
            }

            /** @return list<\G7bBoardModel> 현재 인증 사용자 기준 */
            public function getReadableActiveBoards(): array
            {
                \G7bCore::hit('readable_boards');
                $out = [];
                foreach (\G7bCore::boards() as $b) {
                    if (\G7bCore::canRead($b)) {
                        $out[] = new \G7bBoardModel($b['id'], $b['slug']);
                    }
                }

                return $out;
            }

            /** 게시판별 최근글 — 코어처럼 현재 인증 사용자의 범위·확장 조건이 걸린다(여기서는 가짜 훅이 늘린다) */
            public function getBoardRecentPostsById(int $boardId, int $limit, mixed $board = null): array
            {
                \G7bCore::hit('recent');
                \G7bCore::hit('recent:'.$boardId);
                $rows = [...\G7bCore::posts($boardId), ...\G7bCore::extra($boardId)];
                $rows = \G7bScope::inScope(\G7bCore::boardById($boardId) ?? ['slug' => ''], $rows);

                return array_slice($rows, 0, $limit);
            }

            /** 인기글 — 현재 인증 사용자 기준으로 열람 권한을 거른다 */
            public function getCachedPopularPosts(string $period = 'week', int $limit = 20): array
            {
                \G7bCore::hit('popular');
                $out = [];
                foreach (\G7bCore::boards() as $b) {
                    if (! \G7bCore::canRead($b)) {
                        continue;
                    }
                    foreach (\G7bScope::inScope($b, [...\G7bCore::posts($b['id']), ...\G7bCore::extra($b['id'])]) as $p) {
                        if (! $p['is_secret']) {
                            $out[] = $p + ['board_slug' => $b['slug'], 'board_name' => strtoupper($b['slug'])];
                        }
                    }
                }

                return array_slice($out, 0, $limit);
            }

            public function getBoardBySlug(string $slug, bool $checkScope = true): ?\G7bBoardModel
            {
                foreach (\G7bCore::boards() as $b) {
                    if ($b['slug'] === $slug) {
                        return new \G7bBoardModel($b['id'], $b['slug']);
                    }
                }

                return null;
            }
        }
    }

    if (! class_exists(PostService::class, false)) {
        class PostService
        {
            public function buildListParams(array $requestParams, array $options = []): array
            {
                return ['filters' => [], 'perPage' => 20];
            }

            /** 게시판 글 목록('user' 문맥) — 코어처럼 결과 훅이 현재 인증 사용자 기준으로 돈다 */
            public function getPosts(string $slug, array $filters = [], int $perPage = 15, bool $withTrashed = false, string $context = 'admin', mixed $board = null): array
            {
                \G7bCore::hit('posts');
                $id = $board?->id ?? 0;
                $rows = \G7bScope::inScope(\G7bCore::boardById($id) ?? ['slug' => ''], [...\G7bCore::posts($id), ...\G7bCore::extra($id)]);

                return array_map(static fn (array $r) => new \G7bPostModel($r), array_slice($rows, 0, $perPage));
            }
        }
    }
}

namespace Modules\Sirsoft\Board\Http\Resources {
    if (! class_exists(PostResource::class, false)) {
        final class PostResource
        {
            public function __construct(private \G7bPostModel $post) {}

            public function resolve(mixed $request = null): array
            {
                $r = $this->post->row;

                return [
                    'id' => $r['id'],
                    'title' => $r['title'],
                    'category' => $r['category'] ?? null,
                    'is_secret' => $r['is_secret'],
                    'thumbnail' => $r['thumbnail'] ?? null,
                    'status' => 'published',
                    'parent_id' => null,
                    'created_at' => $r['created_at'],
                    'created_at_formatted' => $r['created_at'],
                ];
            }
        }
    }
}
