<?php

/*
 * 1d-3(명령서 4-2) 시험용 — 권한 범위가 사용자마다 다른 가짜 코어. BoardCoreStubs.php 가 읽는다(코어가 없을 때만 선언).
 *
 * 켜면(G7bScope::$on) 1d-2 가짜(게시판 1·2·3) 위에 다음이 생긴다. 끄면 1d-2 가짜 그대로다.
 * - 게시판 4 staff: admin 만(또는 $grantStaff 로 더 받은 사용자) 읽기. 글 41(작성자 1)
 * - 게시판 5 diary: 로그인 회원 읽기, admin 말고는 읽기 범위 「본인」. 글 51(작성자 5)·52(7)·53(5, 비밀글)
 * - 게시판 3 members: operator 는 읽기 범위 「소유역할」. 글 31(작성자 6)·32(5)
 * - 비밀글 열람: admin 전체, operator 는 free(2) 만 「소유역할」 범위. 게시판 관리자: admin 만
 * - 사용자 id => 역할: 1 admin[1], 5·7·8 member[3], 6·9 operator[2]
 */

namespace {
    final class G7bScope
    {
        public static bool $on = false;

        /** @var array<int, true> staff 게시판 읽기를 더 받은 사용자 id(권한 바꾸기 시험) */
        public static array $grantStaff = [];

        /** 글 id => 작성자 id */
        public const AUTHORS = [31 => 6, 32 => 5, 41 => 1, 51 => 5, 52 => 7, 53 => 5];

        /** 사용자 id => 역할 id */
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

        /** 권한 판정(가짜 PermissionHelper::check) */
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

        /** 유효 범위(가짜 PermissionHelper::getEffectiveScope) — null 전체·role·self */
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

        /** 코어 읽기 범위 흉내 — 현재 인증 사용자의 범위로 거른다 */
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

    /** 가짜 사용자(종류·역할) — 코어처럼 `roles()->pluck('roles.id')->all()` 로 역할 id 를 준다 */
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
        /** 코어 PermissionHelper 의 가짜(판정은 G7bScope) */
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
        /** 코어 HookManager 의 가짜 — 시험이 필터 목록을 바꾼다 */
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
