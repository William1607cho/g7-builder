<?php

namespace Plugins\G7\Builder\Data;

use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use Illuminate\Support\Facades\Auth;

/**
 * 권한 범위 지문의 입력을 코어에서 값으로 모은다(1d-3, 명령서 4-2 — REPORT 4-1 표의 사용자별 요인).
 *
 * 판정은 모두 코어가 한다(재구현하지 않는다): 권한 보유 `PermissionHelper::check()`(코어 Gate — 다른 확장의 Gate 콜백도
 * 함께 탄다), 유효 범위 `PermissionHelper::getEffectiveScope()`(null 전체·`role`·`self`), 역할 id 는 코어 읽기 범위
 * (`PermissionHelper::applyPermissionScope`)와 같은 `roles()` 전체.
 *
 * 값으로 얻을 수 없는 요인 — 사용자 맥락을 받는 확장 필터 훅({@see self::HOOKS}) — 은 지문에 넣지 못한다.
 * 그 훅에 리스너가 있으면 로그인 사용자 캐시를 건너뛴다({@see self::listened()}). 모르는 범위 값이 나오면 null(지문 없음).
 */
final class CoreScopeFacts
{
    /**
     * 사람 화면 로그인 캐시 경로의 결과를 사용자별로 바꿀 수 있는 코어 필터 훅(REPORT 4-1 표 recent 줄 ②).
     * 빌더는 이 훅들에 리스너를 두지 않는다 — 리스너가 하나라도 있으면 「다른 리스너 있음」이다.
     *
     * 1e(명령서 4-7, 1d-3 검토 낮음 #2 — 전수 조사는 1e REPORT 9절): 최근글 경로(`getBoardRecentPostsById`)가 부르는 훅은
     * `list_query_extensions` 하나다. `filter_list_cache_variant` 는 확장이 「목록 결과가 사용자·맥락 축으로 갈린다」고 알리는
     * 훅이라(맥락에 `user` 를 받는다) 안전 쪽으로 함께 본다.
     */
    public const HOOKS = ['sirsoft-board.post.list_query_extensions', 'sirsoft-board.post.filter_list_cache_variant'];

    /** 게시글 모델 — 확장이 전역 쿼리 스코프를 붙이면 최근글 결과가 사용자별로 갈릴 수 있다(1e, 4-7) */
    public const POST_MODEL = 'Modules\\Sirsoft\\Board\\Models\\Post';

    /**
     * 세지 않는 전역 스코프(1e-2, 명령서 4-1 — 1e 검토 #1). 등록 이름과 객체의 실제 클래스 이름이 **정확히** 이 값인 것만 뺀다.
     * 코어 7.2.0 게시판 모듈 `Post` 는 `use HasFactory, Searchable, SoftDeletes;`(`modules/sirsoft-board/src/Models/Post.php:15·16·28`).
     * - `SoftDeletingScope`(명령서 4-1 이 정한 것): `SoftDeletes::bootSoftDeletes()` 가 붙인다(`vendor/laravel/framework/src/Illuminate/Database/Eloquent/SoftDeletes.php:29-31`).
     *   `apply()` 는 `deleted_at IS NULL` 만 더한다(`…/Eloquent/SoftDeletingScope.php:23-26`) — 사용자와 무관.
     * - `SearchableScope`(DECISIONS D-1 — 4-1 의 세 조건): Laravel Scout v11.11.0 `Searchable::bootSearchable()` 가 붙인다(`vendor/laravel/scout/src/Searchable.php:25-27`).
     *   `apply()` 가 비어 있고(`vendor/laravel/scout/src/SearchableScope.php:21-24`) `extend()` 는 색인 매크로만 둔다(`:32-71`) — 쿼리 조건 없음, 사용자와 무관.
     * 상속한 클래스·익명 클래스·같은 이름 문자열로 등록한 클로저나 다른 객체는 빼지 않는다(있음으로 센다).
     */
    public const EXEMPT_SCOPES = ['Illuminate\\Database\\Eloquent\\SoftDeletingScope', 'Laravel\\Scout\\SearchableScope'];

    /** @var \WeakMap<object, bool>|null 요청 객체 → 전역 스코프 판정(그 요청 안에서만 다시 쓴다 — 요청이 사라지면 함께 사라진다) */
    private static ?\WeakMap $memo = null;

    /**
     * @param  iterable<array{id: int, slug: string}>  $readable  지금 요청의 열람 가능 게시판(코어 `getReadableActiveBoards()` 결과)
     * @return array<string, list<int>>|null 지문 입력, 또는 null(비회원·모르는 범위 값·역할을 못 읽음)
     */
    public function collect(iterable $readable): ?array
    {
        $user = Auth::user();
        if ($user === null) {
            return null;
        }

        $facts = array_fill_keys(ScopeFingerprint::FIELDS, []);

        foreach ($readable as $board) {
            $id = (int) $board['id'];
            $slug = (string) $board['slug'];
            $facts['list'][] = $id;
            $facts['read'][] = $id;

            $read = self::bucket(PermissionHelper::getEffectiveScope("sirsoft-board.{$slug}.posts.read", $user), 'read');
            if ($read === false) {
                return null;
            }
            if ($read !== null) {
                $facts[$read][] = $id;
            }

            $secretAbility = "sirsoft-board.{$slug}.posts.read-secret";
            if (PermissionHelper::check($secretAbility, $user) === true) {
                $secret = self::bucket(PermissionHelper::getEffectiveScope($secretAbility, $user), 'secret') ?? 'secret_all';
                if ($secret === false) {
                    return null;
                }
                $facts[$secret][] = $id;
            }

            if (PermissionHelper::check("sirsoft-board.{$slug}.manager", $user) === true) {
                $facts['manager'][] = $id;
            }
        }

        if ($facts['read_role'] !== [] || $facts['secret_role'] !== []) {
            $roles = self::roleIds($user);
            if ($roles === null) {
                return null;
            }
            $facts['roles'] = $roles;
        }

        return $facts;
    }

    /**
     * 사용자 맥락을 받는 대상 훅에 리스너가 하나라도 있는가(코어 `PostQueryExtensions::collect()` 와 같은 판정).
     */
    public static function listened(): bool
    {
        $filters = HookManager::getFilters();

        foreach (self::HOOKS as $hook) {
            if (array_filter($filters[$hook] ?? []) !== []) {
                return true;
            }
        }

        return self::postScopedOnce();
    }

    /**
     * {@see postScoped()} 를 요청당 한 번만 한다(1e-2, 4-1). 결과는 지금 요청 객체에만 묶어 두고 요청 사이·사용자 사이에 나누지 않는다.
     * 요청 객체를 얻지 못하면 묶지 않고 매번 판정한다.
     * 1e-2 검토 F2 처리(1e-3).
     */
    public static function postScopedOnce(): bool
    {
        $request = self::inConsole() ? null : self::currentRequest();
        if ($request === null) {
            return self::postScoped();
        }

        self::$memo ??= new \WeakMap;
        if (! isset(self::$memo[$request])) {
            self::$memo[$request] = self::postScoped();
        }

        return self::$memo[$request];
    }

    /**
     * 게시글 모델에 {@see EXEMPT_SCOPES} 밖의 전역 쿼리 스코프가 하나라도 있는가(1e 4-7, 1e-2 4-1).
     * 코어 7.2.0 게시판 모듈은 SoftDeletes·Scout 스코프만 붙인다 — 그 밖의 것이 있으면 확장이 붙인 것이다.
     * 판정하지 못하면 「있음」(안전 쪽). 게시판 모듈이 없으면 최근글도 없으므로 「없음」.
     */
    public static function postScoped(?object $model = null): bool
    {
        try {
            if ($model === null) {
                $class = self::POST_MODEL;
                if (! class_exists($class)) {
                    return false;
                }
                $model = new $class;
            }

            if (! method_exists($model, 'getGlobalScopes')) {
                return true;
            }

            $scopes = $model->getGlobalScopes();
            if (! is_array($scopes)) {
                return true;
            }

            foreach ($scopes as $name => $scope) {
                if (! self::exempt($name, $scope)) {
                    return true;
                }
            }

            return false;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * 세지 않는 스코프인가 — 등록 이름과 객체의 실제 클래스 이름이 모두 {@see EXEMPT_SCOPES} 의 한 값과 정확히 같을 때만.
     * (Laravel 은 스코프 객체를 그 클래스 이름으로 등록한다. 상속 클래스·익명 클래스·클로저는 실제 클래스 이름이 달라 센다.)
     */
    private static function exempt(int|string $name, mixed $scope): bool
    {
        return is_string($name)
            && in_array($name, self::EXEMPT_SCOPES, true)
            && is_object($scope)
            && get_class($scope) === $name;
    }

    /**
     * 1e-2 검토 F2 처리(1e-3).
     */
    private static function inConsole(): bool
    {
        try {
            $app = function_exists('app') ? app() : null;

            return ! is_object($app) || ! method_exists($app, 'runningInConsole') || $app->runningInConsole() !== false;
        } catch (\Throwable) {
            return true;
        }
    }

    /** 지금 요청 객체(`request()`), 없으면 null */
    private static function currentRequest(): ?object
    {
        try {
            if (! function_exists('request')) {
                return null;
            }
            $request = request();

            return is_object($request) ? $request : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * 유효 범위 → 칸 이름. null(전체)은 null, 모르는 값은 false.
     */
    private static function bucket(mixed $scope, string $prefix): string|false|null
    {
        return match ($scope) {
            null => null,
            'role' => $prefix.'_role',
            'self' => $prefix.'_self',
            default => false,
        };
    }

    /**
     * @return list<int>|null
     */
    private static function roleIds(object $user): ?array
    {
        if (! method_exists($user, 'roles')) {
            return null;
        }

        $ids = $user->roles()->pluck('roles.id')->all();

        return is_array($ids) ? array_values(array_map('intval', $ids)) : null;
    }
}
