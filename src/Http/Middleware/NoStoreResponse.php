<?php

namespace Plugins\G7\Builder\Http\Middleware;

/**
 * No-cache headers for builder API answers — `Cache-Control: private, no-store` + `Vary: Authorization`.
 *
 * Public data API answers carry post lists as seen by the caller, and `?draft=1` gives the draft to those allowed. If a
 * front layer (proxy, CDN) were set to cache `/api` JSON, such an answer could reach someone else, so storing is refused.
 *
 * Where: the end-of-request event `RequestHandled` ({@see \Plugins\G7\Builder\Providers\BuilderServiceProvider::boot()}).
 * A middleware at the head of the route group missed the 401 of a failed login: the framework sorts route middleware by
 * its priority list, which moves `auth:sanctum` and `throttle` ahead of it. The event fires for every finished answer —
 * after middleware, exception rendering and route misses (404) — so none is left out.
 *
 * Match: the **decoded path** (`Request::decodedPath()`, the value the router matches) or the **matched route** (name
 * prefix `api.plugins.g7-builder.` or URI prefix `api/plugins/g7-builder`) — either one is enough (OR). Before the check
 * repeated slashes become one and leading/trailing slashes are removed; `api/plugins/g7-builder` itself or anything below
 * it (`…/`) matches. The undecoded path (`path()`) would miss encoded variants such as `g7%2Dbuilder`.
 *
 * Bot HTML answers (core SEO render) are not on this path and are left alone.
 *
 * Exception: a found uploaded icon or image file ({@see isPublicFile()}) gets {@see PUBLIC_FILE_CACHE} instead; every
 * other answer of those routes keeps the no-store headers.
 */
final class NoStoreResponse
{
    public const CACHE_CONTROL = 'private, no-store';

    public const VARY = 'Authorization';

    /** Builder API path prefix (in normalised decoded-path form — no leading or trailing slash) */
    public const PATH_PREFIX = 'api/plugins/g7-builder';

    /** Plugin route name prefix (core PluginRouteServiceProvider: `api.plugins.<id>.`) */
    public const ROUTE_NAME_PREFIX = 'api.plugins.g7-builder.';

    /** public uploaded icon route — its found files may be cached ({@see isPublicFile()}) */
    public const ICON_ROUTE = self::ROUTE_NAME_PREFIX.'icons.show';

    /** public uploaded image route — the same: a stored copy has a random name that is never given to other bytes */
    public const IMAGE_ROUTE = self::ROUTE_NAME_PREFIX.'images.show';

    /** Cache header of a found uploaded icon or image file */
    public const PUBLIC_FILE_CACHE = 'public, max-age=31536000, immutable';

    /**
     * Whether this request's answer gets the headers — decoded path OR matched route.
     *
     * @param  object  $request  Laravel request (`decodedPath()`, `route()`)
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
     * Decoded path check — pure. After normalising (repeated slashes → one, leading/trailing slashes removed) the path
     * equals the prefix or lies below it.
     */
    public static function forPath(string $decodedPath): bool
    {
        $path = self::normalize($decodedPath);

        return $path === self::PATH_PREFIX || str_starts_with($path, self::PATH_PREFIX.'/');
    }

    /**
     * Matched route check — pure (name prefix or URI prefix).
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
    public static function isPublicFile(object $request, mixed $response): bool
    {
        $route = method_exists($request, 'route') ? $request->route() : null;
        $name = is_object($route) && method_exists($route, 'getName') ? $route->getName() : null;
        $status = is_object($response) && method_exists($response, 'getStatusCode') ? (int) $response->getStatusCode() : 0;

        return ($name === self::ICON_ROUTE || $name === self::IMAGE_ROUTE) && $status === 200;
    }

    public static function applyPublicFile(mixed $response): void
    {
        if (is_object($response) && isset($response->headers) && is_object($response->headers)) {
            $response->headers->set('Cache-Control', self::PUBLIC_FILE_CACHE);
        }
    }

    public static function normalize(string $path): string
    {
        return trim((string) preg_replace('#/{2,}#', '/', $path), '/');
    }

    /**
     * Sets the answer headers (only answers with a header bag — Symfony Response).
     */
    public static function apply(mixed $response): void
    {
        if (is_object($response) && isset($response->headers) && is_object($response->headers)) {
            $response->headers->set('Cache-Control', self::CACHE_CONTROL);
            $response->headers->set('Vary', self::varyWith($response->headers->get('Vary')));
        }
    }

    /**
     * Adds `Authorization` to the current `Vary` value (kept as is when already there, case-insensitive) — pure.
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
