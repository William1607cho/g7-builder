<?php

/*
 * 봇 경로 비회원 강제 시험(1d-1 4-1)용 — 데이터 채우기 서비스를 프레임워크 없이 돌리기 위한 최소 가짜.
 * 코어·Laravel 이 없을 때만 선언한다. 흉내 내는 것: Cache(배열), Log(무시), app()·__()·report(), 플러그인 저장소 계약,
 * 웹진 애드온 공개 계약(빈 카드). 권한 판정은 흉내 내지 않는다 — 시험 파일의 가짜 원천(BoardSource·GallerySource)이 한다.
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

            /** 2a: 지우기(홈 골든·묶음 지우기 시험) */
            public static function forget(string $key): bool
            {
                $had = array_key_exists($key, self::$store);
                unset(self::$store[$key]);

                return $had;
            }

            /** 1d-3: 로그인 사용자 칸 쓰기(시험이 예외를 낼 수 있다) */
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

    // 1d-2(4-1): 요청 인증 상태 흉내 — 시험이 $user 를 바꾼다(가짜 코어 서비스도 이 값을 「현재 인증 사용자」로 본다).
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

    // 1e-3(4-4): 로그 가짜 — 남긴 수준·메시지·맥락을 기록한다(CoreSeoStubs 와 같은 모양, 먼저 읽힌 쪽이 선언).
    if (! class_exists(Log::class, false)) {
        final class Log
        {
            /** @var list<array{0: string, 1: mixed, 2: mixed}> */
            public static array $records = [];

            /** 참이면 기록 대신 예외(로그 기록 실패 흉내) */
            public static bool $fail = false;

            public static function warning(mixed $message = null, mixed $context = []): void
            {
                if (self::$fail) {
                    throw new \RuntimeException('가짜 로그 실패');
                }
                self::$records[] = ['warning', $message, $context];
            }

            public static function error(mixed $message = null, mixed $context = []): void
            {
                self::$records[] = ['error', $message, $context];
            }
        }
    }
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
    /** @var array<string, object> 시험 컨테이너(클래스 이름 → 객체) */
    $GLOBALS['g7b_app'] = $GLOBALS['g7b_app'] ?? [];

    // 1e-3: 인자 없는 app() 이 돌려주는 앱 흉내 — 콘솔 여부를 시험이 바꾼다(기본은 웹 요청).
    if (! class_exists('G7bApp', false)) {
        final class G7bApp
        {
            /** runningInConsole() 이 돌려줄 값(시험이 bool 이 아닌 값도 둔다) */
            public static mixed $console = false;

            /** true 면 인자 없는 app() 이 예외를 던진다 */
            public static bool $throw = false;

            public function runningInConsole(): mixed
            {
                return self::$console;
            }

            /** 2c: `app()->terminating()` 로 맡긴 콜백 — 요청(명령) 끝에 시험이 `terminate()` 로 차례로 부른다 */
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

            // 등록하지 않은 클래스는 컨테이너 자동 생성처럼 인자 없이 만든다(코어 HTML 정제기 등).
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

    // 1d-2: 요청 쿼리 흉내 — `request()->query('x')`(값)와 `request()->query->has('x')`(키 있음) 둘 다.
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
            /** @var array<string, mixed> 시험이 바꾸는 쿼리 */
            public static array $params = [];

            /** 원래 쿼리 문자열(`QUERY_STRING`) — 시험이 바꾼다(1d-2 다듬기 전 원문 판정) */
            public static ?string $qs = null;

            /** 1e-2: 지금 요청 객체(시험이 둔다 — null 이면 request() 가 매번 새 객체) */
            public static ?G7bRequest $current = null;

            /** 1e-2(4-4 #5): 요청 속성 흉내(시험이 get·set 을 가진 객체를 둔다 — 없으면 null) */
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
        // 1e-2(4-1): 시험이 `G7bRequest::$current` 를 두면 그 객체가 「지금 요청」(Laravel 처럼 요청 안에서 같은 객체).
        // 두지 않으면 부를 때마다 새 객체(1e 까지의 동작 — 요청 안 재사용이 일어나지 않는다).
        function request(): G7bRequest
        {
            return G7bRequest::$current ?? new G7bRequest;
        }
    }
}
