<?php

/*
 * For tests — a very small fake of the core board module, so the real builder sources (BoardPostsSource,
 * BoardGallerySource) and the block data cache run as they are. Declared only when the core is absent.
 *
 * What it imitates (the gist of core 7.2.0 behaviour):
 * - three boards: notice (1) and free (2) readable by guests, members (3) by signed-in users only;
 * - calls whose result depends on the current signed-in user (Auth::$user): recent posts per board (read range and
 *   extension conditions), popular posts (read permission filter) and board post lists (getPosts 'user' — result
 *   hooks). G7bCore::$expand imitates an extension hook that adds results per user;
 * - call counts (to confirm bot path + signed in + no cache → no core call).
 */

namespace {
    final class G7bCore
    {
        /** @var array<string, int> call counts */
        public static array $calls = [];

        /** @var (Closure(object): list<array<string, mixed>>)|null fake extension hook adding results per user (set by tests only) */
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

        /** @return list<array<string, mixed>> the board's posts (originals) */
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

        /** Posts added per user (fake extension hook) — only when signed in */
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

        /** Role id set (`roles()->pluck('roles.id')`) — already an id list, so returned as it is */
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

    // request() is declared by FrameworkStubs.php (loaded first).
    // the permission range fakes (G7bScope, G7bUser, PermissionHelper, HookManager) live in their own file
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

// only the names of the two framework scopes the core Post always has (empty — the check looks at class names only)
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
            /** imitates global query scopes added by an extension (tests change it) */
            public static array $scopes = [];

            /** times constructed — counted by the "one check per request" test */
            public static int $made = 0;

            public function __construct()
            {
                self::$made++;
            }

            public static function query(): \G7bQuery
            {
                return new \G7bQuery;
            }

            /** when true, reading the scope list throws */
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

            /** @return list<\G7bBoardModel> for the current signed-in user */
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

            /** recent posts per board — like the core, the current user's range and extension conditions apply (here the fake hook adds) */
            public function getBoardRecentPostsById(int $boardId, int $limit, mixed $board = null): array
            {
                \G7bCore::hit('recent');
                \G7bCore::hit('recent:'.$boardId);
                $rows = [...\G7bCore::posts($boardId), ...\G7bCore::extra($boardId)];
                $rows = \G7bScope::inScope(\G7bCore::boardById($boardId) ?? ['slug' => ''], $rows);

                return array_slice($rows, 0, $limit);
            }

            /** popular posts — filtered by the current signed-in user's read permission */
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

            /** board post list ('user' context) — like the core, result hooks run for the current signed-in user */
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
