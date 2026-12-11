<?php

/*
 * For tests — a fake core whose permission ranges differ per user. Loaded by BoardCoreStubs.php (declared only when
 * the core is absent).
 *
 * Turned on (G7bScope::$on), these appear on top of the base fake (boards 1, 2, 3); turned off, the base fake stays
 * as it is.
 * - board 4 staff: read by admin only (or users granted it through $grantStaff). Post 41 (author 1)
 * - board 5 diary: read by signed-in members; everyone but admin has the "own posts" read range. Posts 51 (author 5),
 *   52 (7), 53 (5, secret)
 * - board 3 members: operator has the "owner role" read range. Posts 31 (author 6), 32 (5)
 * - secret post reading: admin everything, operator only free (2) with the "owner role" range. Board manager: admin
 *   only
 * - user id => role: 1 admin[1], 5/7/8 member[3], 6/9 operator[2]
 */

namespace {
    final class G7bScope
    {
        public static bool $on = false;

        /** @var array<int, true> user ids granted staff board reading (permission change tests) */
        public static array $grantStaff = [];

        /** post id => author id */
        public const AUTHORS = [31 => 6, 32 => 5, 41 => 1, 51 => 5, 52 => 7, 53 => 5];

        /** user id => role ids */
        public const ROLES = [1 => [1], 5 => [3], 6 => [2], 7 => [3], 8 => [3], 9 => [2]];

        public static function reset(): void
        {
            self::$on = false;
            self::$grantStaff = [];
            \App\Extension\HookManager::$filters = [];
        }

        /** @return list<array{id: int, slug: string, guest: bool}> */
        public static function boards(): array
        {
            return self::$on ? [['id' => 4, 'slug' => 'staff', 'guest' => false], ['id' => 5, 'slug' => 'diary', 'guest' => false]] : [];
        }

        /** @return list<array<string, mixed>> */
        public static function posts(int $boardId): array
        {
            if (! self::$on) {
                return [];
            }

            return [
                3 => [['id' => 32, 'title' => 'm2', 'created_at' => '2026-11-23 11:00:00', 'is_secret' => false, 'category' => null, 'thumbnail' => null]],
                4 => [['id' => 41, 'title' => 'a1', 'created_at' => '2026-11-24 10:00:00', 'is_secret' => false, 'category' => null, 'thumbnail' => '/storage/a1.png']],
                5 => [['id' => 51, 'title' => 'd1', 'created_at' => '2026-11-25 10:00:00', 'is_secret' => false, 'category' => null, 'thumbnail' => null],
                    ['id' => 52, 'title' => 'd2', 'created_at' => '2026-11-25 11:00:00', 'is_secret' => false, 'category' => null, 'thumbnail' => null],
                    ['id' => 53, 'title' => 'd3', 'created_at' => '2026-11-25 12:00:00', 'is_secret' => true, 'category' => null, 'thumbnail' => '/storage/d3.png']],
            ][$boardId] ?? [];
        }

        /** Permission check (fake PermissionHelper::check) */
        public static function allows(string $ability, ?object $user): bool
        {
            if (preg_match('/^sirsoft-board\.([a-z]+)\.(posts\.read|posts\.read-secret|manager)$/', $ability, $m) !== 1) {
                return false;
            }
            $board = null;
            foreach (\G7bCore::boards() as $b) {
                $board = $b['slug'] === $m[1] ? $b : $board;
            }
            if ($board === null) {
                return false;
            }
            $kind = $user === null ? 'guest' : ($user->kind ?? 'member');
            if ($m[2] === 'posts.read') {
                if (! self::$on) {
                    return $board['guest'] || $user !== null;
                }

                return match ($board['id']) {
                    4 => $kind === 'admin' || isset(self::$grantStaff[(int) ($user->id ?? 0)]),
                    1, 2 => true,
                    default => $user !== null,
                };
            }
            if (! self::$on) {
                return false;
            }

            return $m[2] === 'manager' ? $kind === 'admin' : ($kind === 'admin' || ($kind === 'operator' && $board['id'] === 2));
        }

        /** Effective range (fake PermissionHelper::getEffectiveScope) — null = all, role, self */
        public static function scopeOf(string $permission, ?object $user): ?string
        {
            if (! self::$on || $user === null || ! self::allows($permission, $user)) {
                return null;
            }
            $kind = $user->kind ?? 'member';
            if ($kind === 'admin') {
                return null;
            }
            if (str_ends_with($permission, '.posts.read-secret')) {
                return 'role';
            }
            if (str_starts_with($permission, 'sirsoft-board.diary.')) {
                return 'self';
            }

            return $kind === 'operator' && str_starts_with($permission, 'sirsoft-board.members.') ? 'role' : null;
        }

        /** Imitates the core read range — filtered by the current signed-in user's range */
        public static function inScope(array $board, array $rows): array
        {
            $user = \Illuminate\Support\Facades\Auth::user();
            $scope = self::scopeOf("sirsoft-board.{$board['slug']}.posts.read", $user);
            if ($scope === null) {
                return $rows;
            }
            $mine = self::ROLES[(int) $user->id] ?? [];

            return array_values(array_filter($rows, static function (array $p) use ($scope, $user, $mine): bool {
                $author = self::AUTHORS[$p['id']] ?? 0;

                return $scope === 'self' ? $author === (int) $user->id : array_intersect(self::ROLES[$author] ?? [], $mine) !== [];
            }));
        }
    }

    /** Fake user (kind, roles) — gives role ids through `roles()->pluck('roles.id')->all()` like the core */
    final class G7bUser
    {
        public function __construct(public int $id, public string $kind) {}

        public function roles(): G7bColl
        {
            return new G7bColl(G7bScope::ROLES[$this->id] ?? []);
        }
    }
}

namespace App\Helpers {
    if (! class_exists(PermissionHelper::class, false)) {
        /** Fake of the core PermissionHelper (decided by G7bScope) */
        final class PermissionHelper
        {
            public static function check(string $ability, ?object $user = null): bool
            {
                return \G7bScope::allows($ability, $user ?? \Illuminate\Support\Facades\Auth::user());
            }

            public static function getEffectiveScope(string $permission, ?object $user = null): ?string
            {
                return \G7bScope::scopeOf($permission, $user ?? \Illuminate\Support\Facades\Auth::user());
            }
        }
    }
}

namespace App\Extension {
    if (! class_exists(HookManager::class, false)) {
        /** Fake of the core HookManager — tests change the filter list */
        final class HookManager
        {
            /** @var array<string, array<int, list<callable>>> */
            public static array $filters = [];

            public static function getFilters(): array
            {
                return self::$filters;
            }
        }
    }
}
