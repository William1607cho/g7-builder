<?php

namespace Plugins\G7\Builder\Data;

use App\Extension\HookManager;
use App\Helpers\PermissionHelper;
use Illuminate\Support\Facades\Auth;

/**
 * Collects, as values from the core, the input of the permission range fingerprint (the per-user factors).
 *
 * Every decision is the core's (nothing is reimplemented): holding a permission is `PermissionHelper::check()` (the
 * core Gate — other extensions' Gate callbacks run too), the effective range is
 * `PermissionHelper::getEffectiveScope()` (null = all, `role`, `self`), and the role ids are all of `roles()`, as the
 * core read range (`PermissionHelper::applyPermissionScope`) uses them.
 *
 * Factors that cannot be had as values — extension filter hooks that receive the user context ({@see self::HOOKS}) —
 * cannot go into the fingerprint. When such a hook has a listener the signed-in user cache is skipped
 * ({@see self::listened()}). An unknown range value gives null (no fingerprint).
 */
final class CoreScopeFacts
{
    /**
     * Core filter hooks that can change, per user, the result of the visitor screen's signed-in cache path. The builder
     * has no listener on them — any listener at all means "another listener is there".
     *
     * The recent posts path (`getBoardRecentPostsById`) calls one hook, `list_query_extensions`.
     * `filter_list_cache_variant` is the hook by which an extension says "list results split by user or context" (it
     * receives `user` in the context), so it is watched too, on the safe side.
     */
    public const HOOKS = ['sirsoft-board.post.list_query_extensions', 'sirsoft-board.post.filter_list_cache_variant'];

    /** Post model — a global query scope added by an extension could split recent posts by user */
    public const POST_MODEL = 'Modules\\Sirsoft\\Board\\Models\\Post';

    /**
     * Global scopes that are not counted. Only those whose registered name and real class name are **exactly** one of
     * these values are left out. The core 7.2.0 board module's `Post` has `use HasFactory, Searchable, SoftDeletes;`.
     * - `SoftDeletingScope`: added by `SoftDeletes::bootSoftDeletes()`; its `apply()` only adds `deleted_at IS NULL` —
     *   the same for every user.
     * - `SearchableScope`: added by Laravel Scout v11.11.0 `Searchable::bootSearchable()`; its `apply()` is empty and
     *   `extend()` only adds index macros — no query condition, the same for every user.
     * Subclasses, anonymous classes, and closures or other objects registered under the same name string are not left
     * out (they count).
     */
    public const EXEMPT_SCOPES = ['Illuminate\\Database\\Eloquent\\SoftDeletingScope', 'Laravel\\Scout\\SearchableScope'];

    /** @var \WeakMap<object, bool>|null request object → global scope result (reused within that request only; gone with it) */
    private static ?\WeakMap $memo = null;

    /**
     * @param  iterable<array{id: int, slug: string}>  $readable  readable boards of this request (core `getReadableActiveBoards()`)
     * @return array<string, list<int>>|null fingerprint input, or null (guest, unknown range value, roles not readable)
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
     * Whether any watched hook that receives the user context has a listener (the same check as the core
     * `PostQueryExtensions::collect()`).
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
     * Runs {@see postScoped()} once per request. The result is tied to the current request object only and never shared
     * between requests or users. Without a request object nothing is kept and the check runs every time.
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
     * Whether the post model has any global query scope outside {@see EXEMPT_SCOPES}. The core 7.2.0 board module adds
     * only the SoftDeletes and Scout scopes — anything else was added by an extension. When it cannot be decided the
     * answer is "yes" (the safe side). Without the board module there are no recent posts either, so "no".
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
     * Whether a scope is not counted — only when both its registered name and its object's real class name equal one
     * value of {@see EXEMPT_SCOPES}. (Laravel registers a scope object under its class name; subclasses, anonymous
     * classes and closures have another real class name and count.)
     */
    private static function exempt(int|string $name, mixed $scope): bool
    {
        return is_string($name)
            && in_array($name, self::EXEMPT_SCOPES, true)
            && is_object($scope)
            && get_class($scope) === $name;
    }

    /**
     * Console runs (queue workers and commands) keep no per-request result: their request object may be reused.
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

    /** The current request object (`request()`), or null */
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
     * Effective range → field name. null (all) gives null, an unknown value false.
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
