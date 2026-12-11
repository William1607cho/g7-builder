<?php

/*
 * For the forced-guest bot path tests — the smallest fakes needed to run the data fill service without the framework.
 * Declared only when the core and Laravel are absent. Imitates Cache (an array), Log (ignored), app(), __(), report(),
 * the plugin repository contract and the webzine addon public contract (empty cards). No permission checks — the fake
 * sources of the test files (BoardSource, GallerySource) do those.
 */

namespace Illuminate\Support\Facades {
    if (! class_exists(Cache::class, false)) {
        final class Cache
        {
            /** @var array<string, mixed> */
            public static array $store = [];

            public static function remember(string $key, int $ttl, \Closure $fn): mixed
            {
                if (! array_key_exists($key, self::$store)) {
                    self::$store[$key] = $fn();
                }

                return self::$store[$key];
            }

            public static function get(string $key, mixed $default = null): mixed
            {
                if (self::$fail !== null) {
                    (self::$fail)('get', $key);
                }

                return self::$store[$key] ?? $default;
            }

            public static function forever(string $key, mixed $value): void
            {
                self::$store[$key] = $value;
            }

            /** delete (home golden and template delete tests) */
            public static function forget(string $key): bool
            {
                $had = array_key_exists($key, self::$store);
                unset(self::$store[$key]);

                return $had;
            }

            /** signed-in slot writes (a test may make them throw) */
            public static ?\Closure $fail = null;

            public static function put(string $key, mixed $value, int $ttl): bool
            {
                if (self::$fail !== null) {
                    (self::$fail)('put', $key);
                }
                self::$store[$key] = $value;

                return true;
            }
        }
    }

    // imitates the request's sign-in state — tests change $user (the fake core services treat it as the current user too)
    if (! class_exists(Auth::class, false)) {
        final class Auth
        {
            public static ?object $user = null;

            public static function check(): bool
            {
                return self::$user !== null;
            }

            public static function user(): ?object
            {
                return self::$user;
            }
        }
    }

    // the log stand-in (one copy, shared with CoreSeoStubs)
    require_once __DIR__.'/LogStub.php';
}

namespace App\Contracts\Repositories {
    if (! interface_exists(PluginRepositoryInterface::class, false)) {
        interface PluginRepositoryInterface
        {
            public function findActiveByIdentifier(string $identifier): mixed;
        }
    }
}

namespace App\Contracts\Extension {
    if (! interface_exists(StorageInterface::class, false)) {
        /** The part of the extension storage contract the plugin's file stores use */
        interface StorageInterface
        {
            public function put(string $category, string $path, mixed $content): bool;

            public function exists(string $category, string $path): bool;

            public function delete(string $category, string $path): bool;

            public function files(string $category, string $directory = ''): array;

            public function getBasePath(string $category): string;

            public function response(string $category, string $path, string $filename, array $headers = []): mixed;
        }
    }
}

namespace Plugins\G7\Webzine\Addon\PublicApi {
    if (! class_exists(WebzineCards::class, false)) {
        final class WebzineCards
        {
            public const VERSION = 1;

            /** @return array<int, array<string, mixed>> */
            public static function cards(array $items): array
            {
                return [];
            }
        }
    }
}

namespace {
    /** @var array<string, object> test container (class name → object) */
    $GLOBALS['g7b_app'] = $GLOBALS['g7b_app'] ?? [];

    // imitates the app returned by app() without arguments — tests switch console mode (default: a web request)
    if (! class_exists('G7bApp', false)) {
        final class G7bApp
        {
            /** what runningInConsole() returns (tests also set non-bool values) */
            public static mixed $console = false;

            /** when true, app() without arguments throws */
            public static bool $throw = false;

            public function runningInConsole(): mixed
            {
                return self::$console;
            }

            /** callbacks handed to `app()->terminating()` — the test calls them in order with `terminate()` at request end */
            public static array $terminating = [];

            public function terminating(\Closure $fn): void
            {
                self::$terminating[] = $fn;
            }

            public static function terminate(): void
            {
                $queued = self::$terminating;
                self::$terminating = [];
                foreach ($queued as $fn) {
                    $fn();
                }
            }
        }
    }

    if (! function_exists('app')) {
        function app(?string $class = null): mixed
        {
            if ($class === null) {
                if (G7bApp::$throw) {
                    throw new \RuntimeException('시험: 앱 없음');
                }

                return new G7bApp;
            }

            if ($class !== null && isset($GLOBALS['g7b_app'][$class])) {
                return $GLOBALS['g7b_app'][$class];
            }

            // a class not registered is built without arguments, like container auto-resolution (core HTML cleaner and so on)
            if ($class !== null && class_exists($class)) {
                return new $class;
            }

            throw new \RuntimeException('시험 컨테이너에 없음: '.(string) $class);
        }
    }

    if (! function_exists('__')) {
        function __(string $key): string
        {
            return $key;
        }
    }

    if (! function_exists('report')) {
        function report(mixed $e): void {}
    }

    // imitates request queries — both `request()->query('x')` (value) and `request()->query->has('x')` (key present)
    if (! class_exists('G7bQueryBag', false)) {
        final class G7bQueryBag
        {
            public function has(string $key): bool
            {
                return array_key_exists($key, G7bRequest::$params);
            }
        }

        final class G7bRequest
        {
            /** @var array<string, mixed> query changed by tests */
            public static array $params = [];

            /** the original query string (`QUERY_STRING`) — tests change it (for checks on the untrimmed original) */
            public static ?string $qs = null;

            /** the current request object (set by tests — with null request() gives a new object each time) */
            public static ?G7bRequest $current = null;

            /** imitates request attributes (tests set an object with get and set — null when absent) */
            public ?object $attributes = null;

            public function server(?string $key = null): mixed
            {
                return $key === 'QUERY_STRING' ? self::$qs : null;
            }

            public G7bQueryBag $query;

            public function __construct()
            {
                $this->query = new G7bQueryBag;
            }

            public function query(?string $key = null, mixed $default = null): mixed
            {
                return $key === null ? self::$params : (self::$params[$key] ?? $default);
            }
        }
    }

    if (! function_exists('request')) {
        // when a test sets `G7bRequest::$current`, that object is "the current request" (the same object within a
        // request, as in Laravel); otherwise each call gives a new object (no reuse within a request)
        function request(): G7bRequest
        {
            return G7bRequest::$current ?? new G7bRequest;
        }
    }
}
