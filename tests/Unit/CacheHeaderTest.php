<?php

use Plugins\G7\Builder\Http\Middleware\NoStoreResponse;

/*
 * No-cache headers on builder API answers.
 * Header setting runs on a fake header bag (set/get), without Symfony. Real answers are checked on a running site (a
 * route middleware missed the header on a failed-login 401, so it moved to the end-of-request event).
 */

final class G7bFakeHeaders
{
    /** @var array<string, string> */
    public array $h = [];

    public function set(string $k, string $v): void
    {
        $this->h[strtolower($k)] = $v;
    }

    public function get(string $k, ?string $d = null): ?string
    {
        return $this->h[strtolower($k)] ?? $d;
    }
}

function g7b_resp(array $headers = []): object
{
    $r = new stdClass;
    $r->headers = new G7bFakeHeaders;
    foreach ($headers as $k => $v) {
        $r->headers->set($k, $v);
    }

    return $r;
}

T::case('4-2 캐시 헤더 — private, no-store + Vary: Authorization(성공·오류 응답 모두)', function (): void {
    foreach ([200, 401, 403, 404, 405, 422, 429, 500] as $status) {
        $resp = g7b_resp(['Cache-Control' => 'no-cache, private', 'Vary' => 'Accept-Encoding']);
        $resp->status = $status;
        NoStoreResponse::apply($resp);
        T::same('private, no-store', $resp->headers->get('Cache-Control'), "{$status}: Cache-Control 덮어씀");
        T::same('Accept-Encoding, Authorization', $resp->headers->get('Vary'), "{$status}: 기존 Vary 유지 + Authorization");
    }
    T::same('Accept-Encoding, authorization', NoStoreResponse::varyWith('Accept-Encoding, authorization'), '이미 있으면(대소문자 무시) 그대로');
    T::same('Authorization', NoStoreResponse::varyWith(null), '없으면 Authorization 만');
    NoStoreResponse::apply('x');
    T::true(true, '응답 객체가 아니면 손대지 않음(예외 없음)');
});

T::case('4-2 붙이는 경로 — 빌더 API 경로 전부, 다른 경로는 아님', function (): void {
    foreach (['api/plugins/g7-builder/pages/home', 'api/plugins/g7-builder/pages/nope', 'api/plugins/g7-builder/admin/boards',
        'api/plugins/g7-builder/admin/pages/home/draft', '/api/plugins/g7-builder/pages/home', 'api/plugins/g7-builder'] as $p) {
        T::same(true, NoStoreResponse::forPath($p), '붙임: '.$p);
    }
    foreach (['', '/', 'api/plugins/g7-builderx/pages/home', 'api/plugins/g7-home-widgets/home', 'api/layouts/wc-community/home.json',
        'plugins/g7-builder/pages/home', 'api/plugins/assets/g7-builder/dist/css/plugin.css'] as $p) {
        T::same(false, NoStoreResponse::forPath($p), '안 붙임: '.json_encode($p));
    }
});

/** Fake request — takes the raw (undecoded) address and gives decodedPath() (rawurldecode) and route() like Laravel */
function g7b_req(string $raw, ?string $routeName = null, ?string $routeUri = null): object
{
    return new class($raw, $routeName, $routeUri) {
        public function __construct(private string $raw, private ?string $name, private ?string $uri) {}

        public function path(): string
        {
            $p = trim(explode('?', $this->raw, 2)[0], '/');

            return $p === '' ? '/' : $p;
        }

        public function decodedPath(): string
        {
            return rawurldecode($this->path());
        }

        public function route(): ?object
        {
            if ($this->name === null && $this->uri === null) {
                return null;
            }

            return new class($this->name, $this->uri) {
                public function __construct(private ?string $n, private ?string $u) {}

                public function getName(): ?string
                {
                    return $this->n;
                }

                public function uri(): ?string
                {
                    return $this->u;
                }
            };
        }
    };
}

T::case('4-2(1d-2) 디코딩된 경로로 판정 — 인코딩·슬래시 변형(라우트 정보 없음)', function (): void {
    foreach (['/api/plugins/g7-builder/pages/home', '/api/plugins/g7%2Dbuilder/pages/home', '/api/plugins/g7%2dbuilder/pages/home',
        '/api/plugins/%67%37-builder/pages/home', '/api//plugins/g7-builder/pages/home', '/api/plugins//g7-builder/pages/home',
        '/api/plugins/g7-builder', '/api/plugins/g7-builder/', '//api/plugins/g7-builder//admin/boards', '/api/plugins/g7-builder/pages/home?draft=1',
        '/%61pi/plugins/g7-builder/pages/home'] as $raw) {
        T::same(true, NoStoreResponse::forRequest(g7b_req($raw)), '붙임: '.$raw);
    }
    foreach (['/api/plugins/g7-builderx/pages/home', '/api/plugins/other/pages/home', '/', '/api/plugins/g7%2Dbuilderx/x',
        '/api/plugins/assets/g7-builder/dist/css/plugin.css', '/plugins/g7-builder/pages/home', '/api/plugins/g7-builde'] as $raw) {
        T::same(false, NoStoreResponse::forRequest(g7b_req($raw)), '안 붙임: '.$raw);
    }
    T::same('api/plugins/g7-builder/x', NoStoreResponse::normalize('//api///plugins/g7-builder/x//'), '정규화: 연속 슬래시 하나·앞뒤 제거');
});

T::case('4-2(1d-2) 매칭된 라우트로도 판정(OR)', function (): void {
    T::same(true, NoStoreResponse::forRequest(g7b_req('/weird', 'api.plugins.g7-builder.pages.show', 'api/plugins/g7-builder/pages/{page}')), '라우트 이름 접두');
    T::same(true, NoStoreResponse::forRequest(g7b_req('/weird', null, 'api/plugins/g7-builder/admin/boards')), '라우트 URI 접두');
    T::same(false, NoStoreResponse::forRequest(g7b_req('/weird', 'api.plugins.g7-home-widgets.home', 'api/plugins/g7-home-widgets/home')), '다른 플러그인 라우트');
    T::same(false, NoStoreResponse::forRoute('api.plugins.g7-builderx.x', 'api/plugins/g7-builderx/x'), '접두 겹침 이름(g7-builderx) 아님');
    T::same(true, NoStoreResponse::forRequest(g7b_req('/api/plugins/g7-builder/nope', 'api.public.fallback', null)), '경로만 맞아도 붙임');
    T::same(false, NoStoreResponse::forRequest(new stdClass), '요청 모양이 아니면 붙이지 않음(예외 없음)');
});

T::case('4-2 연결 — 서비스 제공자 boot 가 요청 처리 끝 이벤트에 건다(라우트 미들웨어 아님)', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Providers/BuilderServiceProvider.php');
    T::true(str_contains($src, 'listen(RequestHandled::class'), 'RequestHandled 듣기');
    T::true(str_contains($src, 'NoStoreResponse::forRequest($event->request)') && str_contains($src, 'NoStoreResponse::apply($event->response)'), '요청 판정 후 헤더 붙임');
    T::same(0, substr_count($src, '->path()'), '디코딩 전 경로(path())로 판정하지 않음');
    T::true(str_contains($src, 'parent::boot();'), '기반 boot 먼저');
    $routes = (string) file_get_contents(dirname(__DIR__, 2).'/src/routes/api.php');
    T::same(0, substr_count($routes, 'NoStoreResponse::class'), '라우트 미들웨어로는 걸지 않음(정렬로 인증 미들웨어 뒤로 밀림)');
});
