<?php

namespace Plugins\G7\Builder\Http\Middleware;

/**
 * 빌더 API 응답 캐시 금지 헤더(1d-1, 명령서 4-2) — `Cache-Control: private, no-store` + `Vary: Authorization`.
 *
 * 공개 데이터 API 응답에는 호출자 기준 글 목록이 들어가고(1c), `?draft=1` 은 권한자에게 초안을 준다. 앞단(프록시·CDN)이
 * `/api` JSON 을 캐시하도록 설정되면 그 응답이 다른 사람에게 나갈 수 있다 → 저장 자체를 막는다.
 *
 * 붙이는 자리: 요청 처리 끝 이벤트 `RequestHandled`({@see \Plugins\G7\Builder\Providers\BuilderServiceProvider::boot()}).
 * 1차 구현(라우트 묶음 맨 앞 미들웨어)은 스테이징 실측(단계 D5)에서 인증 실패 401 에 헤더가 붙지 않았다 — 프레임워크가 라우트
 * 미들웨어를 우선순위 목록으로 정렬해 `auth:sanctum`·`throttle` 이 이 미들웨어보다 앞(api 그룹의 상태 관문 자리)으로 옮겨진다.
 * 이벤트는 미들웨어·예외 렌더링·라우트 불일치(404)까지 모두 끝난 응답에 대해 발행되므로 빠짐없이 붙인다.
 *
 * 1d-2(명령서 4-2) — 판정: **디코딩된 경로**(`Request::decodedPath()`, 라우터가 맞추는 것과 같은 값) 또는 **매칭된 라우트**
 * (이름 접두 `api.plugins.g7-builder.` 또는 URI 접두 `api/plugins/g7-builder`) 중 하나라도 맞으면 붙인다(OR).
 * 경로는 판정 전에 연속 슬래시를 하나로, 앞뒤 슬래시를 지운다. `api/plugins/g7-builder` 와 같거나 그 아래(`…/`)면 해당.
 * 1d-1 은 디코딩 전 경로(`path()`)라 `g7%2Dbuilder` 같은 인코딩 변형 주소의 응답에 헤더가 빠졌다(1d-1 검토 #2).
 *
 * 봇 HTML 응답(코어 SEO 렌더)은 이 경로가 아니므로 건드리지 않는다.
 *
 * Exception: a found uploaded icon file ({@see isIconFile()}) gets {@see ICON_CACHE} instead; every other answer of the
 * icon route keeps the no-store headers.
 */
final class NoStoreResponse
{
    public const CACHE_CONTROL = 'private, no-store';

    public const VARY = 'Authorization';

    /** 빌더 API 경로 접두(정규화한 디코딩 경로 모양 — 앞뒤 슬래시 없음) */
    public const PATH_PREFIX = 'api/plugins/g7-builder';

    /** 플러그인 라우트 이름 접두(코어 PluginRouteServiceProvider: `api.plugins.<id>.`) */
    public const ROUTE_NAME_PREFIX = 'api.plugins.g7-builder.';

    /** public uploaded icon route — its found files may be cached ({@see isIconFile()}) */
    public const ICON_ROUTE = self::ROUTE_NAME_PREFIX.'icons.show';

    /** public uploaded image route — the same: a stored copy has a random name that is never given to other bytes */
    public const IMAGE_ROUTE = self::ROUTE_NAME_PREFIX.'images.show';

    public const ICON_CACHE = 'public, max-age=31536000, immutable';

    /**
     * 이 요청의 응답에 헤더를 붙일까 — 디코딩된 경로 OR 매칭된 라우트.
     *
     * @param  object  $request  Laravel 요청(`decodedPath()`·`route()`)
     */
    public static function forRequest(object $request): bool
    {
        $path = method_exists($request, 'decodedPath') ? (string) $request->decodedPath() : '';
        $route = method_exists($request, 'route') ? $request->route() : null;
        $name = is_object($route) && method_exists($route, 'getName') ? $route->getName() : null;
        $uri = is_object($route) && method_exists($route, 'uri') ? $route->uri() : null;

        return self::forPath($path) || self::forRoute(is_string($name) ? $name : null, is_string($uri) ? $uri : null);
    }

    /**
     * 디코딩된 경로 판정 — 순수 함수. 정규화(연속 슬래시 → 하나, 앞뒤 슬래시 제거) 뒤 접두와 같거나 그 아래.
     */
    public static function forPath(string $decodedPath): bool
    {
        $path = self::normalize($decodedPath);

        return $path === self::PATH_PREFIX || str_starts_with($path, self::PATH_PREFIX.'/');
    }

    /**
     * 매칭된 라우트 판정 — 순수 함수(이름 접두 또는 URI 접두).
     */
    public static function forRoute(?string $name, ?string $uri): bool
    {
        if ($name !== null && str_starts_with($name, self::ROUTE_NAME_PREFIX)) {
            return true;
        }

        return $uri !== null && self::forPath($uri);
    }

    /**
     * An uploaded icon or image file sent by its public route (status 200 only). An icon's name is made from its stored
     * content and an image's name is random and never written over, so the same address always means the same bytes:
     * it may be stored by anyone for a long time. Every other answer of those routes (404, 429) keeps the no-store headers.
     *
     * @param  object  $request  Laravel request (`route()`)
     */
    public static function isIconFile(object $request, mixed $response): bool
    {
        $route = method_exists($request, 'route') ? $request->route() : null;
        $name = is_object($route) && method_exists($route, 'getName') ? $route->getName() : null;
        $status = is_object($response) && method_exists($response, 'getStatusCode') ? (int) $response->getStatusCode() : 0;

        return ($name === self::ICON_ROUTE || $name === self::IMAGE_ROUTE) && $status === 200;
    }

    public static function applyIcon(mixed $response): void
    {
        if (is_object($response) && isset($response->headers) && is_object($response->headers)) {
            $response->headers->set('Cache-Control', self::ICON_CACHE);
        }
    }

    public static function normalize(string $path): string
    {
        return trim((string) preg_replace('#/{2,}#', '/', $path), '/');
    }

    /**
     * 응답 헤더를 고친다(헤더 묶음이 있는 응답만 — Symfony Response).
     */
    public static function apply(mixed $response): void
    {
        if (is_object($response) && isset($response->headers) && is_object($response->headers)) {
            $response->headers->set('Cache-Control', self::CACHE_CONTROL);
            $response->headers->set('Vary', self::varyWith($response->headers->get('Vary')));
        }
    }

    /**
     * 기존 `Vary` 값에 `Authorization` 을 더한다(이미 있으면 그대로, 대소문자 무시) — 순수 함수.
     */
    public static function varyWith(?string $current): string
    {
        $tokens = [];
        foreach (explode(',', (string) $current) as $token) {
            $token = trim($token);
            if ($token !== '') {
                $tokens[strtolower($token)] = $token;
            }
        }
        $tokens[strtolower(self::VARY)] ??= self::VARY;

        return implode(', ', array_values($tokens));
    }
}
