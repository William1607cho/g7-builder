<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Listeners\SeoHomeContextListener;

/*
 * A bot request carrying a signed-in session + no builder guest slot (`g`) → the empty block render is added to the
 * core request attribute `seo_render_degraded`, which keeps it out of the shared SEO cache (for that answer only).
 * Uses the BotLoggedInTest helpers.
 */

final class G7bAttrBag
{
    public array $values = [];

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }
}

/** Like g7b_login_service() of BotLoggedInTest but takes the cache instance (imitates a per-request scoped binding) */
function g7b_login_service_with(BlockDataCache $cache): \Plugins\G7\Builder\View\BlockDataService
{
    $boards = new \Plugins\G7\Builder\Data\BoardPostsSource(new \Modules\Sirsoft\Board\Services\BoardService, $cache);
    $gallery = new \Plugins\G7\Builder\Data\BoardGallerySource(new \Modules\Sirsoft\Board\Services\BoardService, new \Modules\Sirsoft\Board\Services\PostService, $cache);
    $contracts = new \Plugins\G7\Builder\Data\ExtensionContract(new G7bLoginPlugins);
    $providers = [
        \Plugins\G7\Builder\Data\Blocks\RecentData::class => new \Plugins\G7\Builder\Data\Blocks\RecentData($boards),
        \Plugins\G7\Builder\Data\Blocks\PopularData::class => new \Plugins\G7\Builder\Data\Blocks\PopularData($boards),
        \Plugins\G7\Builder\Data\Blocks\TickerData::class => new \Plugins\G7\Builder\Data\Blocks\TickerData($boards),
        \Plugins\G7\Builder\Data\Blocks\GalleryData::class => new \Plugins\G7\Builder\Data\Blocks\GalleryData($gallery),
        \Plugins\G7\Builder\Data\Blocks\WebzineData::class => new \Plugins\G7\Builder\Data\Blocks\WebzineData($gallery, $contracts, $cache),
        \Plugins\G7\Builder\Data\Blocks\HtmlData::class => new \Plugins\G7\Builder\Data\Blocks\HtmlData,
    ];

    return new \Plugins\G7\Builder\View\BlockDataService(\Plugins\G7\Builder\Schema\BlockRegistry::defaults(), $boards, $contracts, $cache, static fn (string $class) => $providers[$class]);
}

T::case('4-5 빈 칸 표시 — 로그인 봇 + g 없음이면 참, 그 밖은 거짓', function (): void {
    foreach ([['로그인 봇 g 없음', true, Audience::guest(), false, true],
        ['로그인 봇 g 있음', true, Audience::guest(), true, false],
        ['비회원 봇', false, Audience::guest(), false, false],
        ['로그인 사람 화면', true, Audience::caller(), false, false]] as [$what, $auth, $aud, $seed, $expect]) {
        Cache::$store = [];
        $c = new BlockDataCache(static fn (): bool => $auth, static fn (): ?array => null, static fn (): bool => false);
        $c->scope('home', 3, false, BlockDataCache::NO_PRESET, $aud);
        if ($seed) {
            Cache::$store[$c->key('recent:1:20')] = [];
        }
        $c->userBound('recent:1:20', static fn (): array => [], true, 1);
        T::same($expect, $c->guestMissed(), $what);
        $c->scope('home', 3, false, BlockDataCache::NO_PRESET, $aud);
        T::same(false, $c->guestMissed(), $what.': 새 범위에서 초기화');
    }
});

T::case('4-5 블록 12종 실제 채우기 — 로그인 봇 + 캐시 없음 → 표시, 비회원이 채운 뒤 → 표시 없음', function (): void {
    Cache::$store = [];
    G7bCore::reset();
    Auth::$user = (object) ['id' => 5, 'role' => 'member'];
    $cache = new BlockDataCache;
    $GLOBALS['g7b_app'][BlockDataCache::class] = $cache;
    g7b_login_service_with($cache)->fill(g7b_login_view(), 'home', 3, false, Audience::guest());
    T::same(true, $cache->guestMissed(), '캐시 없음 → 빈 칸 표시');
    Auth::$user = null;
    g7b_login_service_with($cache)->fill(g7b_login_view(), 'home', 3, false, Audience::guest());
    T::same(false, $cache->guestMissed(), '비회원 봇은 표시 없음(g 를 채움)');
    Auth::$user = (object) ['id' => 5, 'role' => 'member'];
    g7b_login_service_with($cache)->fill(g7b_login_view(), 'home', 3, false, Audience::guest());
    T::same(false, $cache->guestMissed(), 'g 가 있으면 로그인 봇도 표시 없음');
    Auth::$user = null;
    unset($GLOBALS['g7b_app'][BlockDataCache::class]);
});

T::case('4-5 코어 요청 속성에 더함 — 코어 값은 지우지 않고, 겹치지 않고, 속성이 없으면 아무 일 없음', function (): void {
    $req = new class
    {
        public G7bAttrBag $attributes;

        public function __construct()
        {
            $this->attributes = new G7bAttrBag;
        }
    };
    SeoHomeContextListener::markDegraded($req);
    T::same(['gbuilder_page'], $req->attributes->get('seo_render_degraded'), '빈 값 → 빌더 id 하나');
    $req->attributes->set('seo_render_degraded', ['core_ds']);
    SeoHomeContextListener::markDegraded($req);
    SeoHomeContextListener::markDegraded($req);
    T::same(['core_ds', 'gbuilder_page'], $req->attributes->get('seo_render_degraded'), '코어 값 유지·겹침 없음');
    $req->attributes->set('seo_render_degraded', 'x');
    SeoHomeContextListener::markDegraded($req);
    T::same(['gbuilder_page'], $req->attributes->get('seo_render_degraded'), '배열이 아니면 빌더 id 하나로');
    SeoHomeContextListener::markDegraded(new class {});
    T::true(true, '속성 없음 → 예외 없음');
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Listeners/SeoHomeContextListener.php');
    T::same(1, substr_count($src, 'if (app(BlockDataCache::class)->guestMissed() || $service->blocksFailed())'), '리스너는 빈 칸(g 없음·블록 예외)일 때만 표시');
});

/** Runs the bot listener — takes request attributes (one core value set beforehand) and the services to swap in */
function g7b_degraded_run(object $published, object $service): array
{
    $req = new G7bRequest;
    $req->attributes = new G7bAttrBag;
    $req->attributes->set('seo_render_degraded', ['core_ds']);
    G7bRequest::$current = $req;
    $GLOBALS['g7b_app'][\Plugins\G7\Builder\View\PublishedPageService::class] = $published;
    $GLOBALS['g7b_app'][\Plugins\G7\Builder\View\BlockDataService::class] = $service;
    $GLOBALS['g7b_app'][BlockDataCache::class] = new BlockDataCache(static fn (): bool => false, static fn (): ?array => null, static fn (): bool => false);
    $ctx = (new SeoHomeContextListener)->fill(['keep' => 1], ['layoutName' => 'home']);
    $marks = $req->attributes->get('seo_render_degraded');
    G7bRequest::$current = null;
    unset($GLOBALS['g7b_app'][\Plugins\G7\Builder\View\PublishedPageService::class], $GLOBALS['g7b_app'][\Plugins\G7\Builder\View\BlockDataService::class], $GLOBALS['g7b_app'][BlockDataCache::class]);

    return [$ctx, $marks];
}

T::case('4-4 #5 봇 경로 채우기가 예외로 끝나면(빌더 칸 없음) 이 렌더를 표시 — 코어 값 보존·겹침 없음', function (): void {
    $published = new class {
        public function view(string $page): array
        {
            return g7b_login_view();
        }
    };
    $throwing = new class {
        public function fill(array $view, string $page, int $rev, bool $draft, Audience $aud, string $preset = '-'): array
        {
            throw new RuntimeException('채우기 실패');
        }
    };
    [$ctx, $marks] = g7b_degraded_run($published, $throwing);
    T::same(['keep' => 1], $ctx, '빌더 칸 없이 그림(컨텍스트 그대로)');
    T::same(['core_ds', 'gbuilder_page'], $marks, '채우기 예외 → 표시(코어 값 유지)');
    $failingPage = new class {
        public function view(string $page): array
        {
            throw new RuntimeException('게시본 읽기 실패');
        }
    };
    [, $marks] = g7b_degraded_run($failingPage, $throwing);
    T::same(['core_ds', 'gbuilder_page'], $marks, '게시본 읽기 예외도 표시');
});

T::case('4-4 #5 블록 하나가 예외로 빈 블록이 되면 표시, 모두 채워지면 표시 없음(비회원 봇)', function (): void {
    $published = new class {
        public function view(string $page): array
        {
            return g7b_login_view();
        }
    };
    Cache::$store = [];
    G7bCore::reset();
    Auth::$user = null;
    $cache = new BlockDataCache;
    $ok = g7b_login_service_with($cache);
    [$ctx, $marks] = g7b_degraded_run($published, $ok);
    T::same(true, $ctx['gbuilder_page']['success'] ?? null, '대조: 빌더 칸 있음');
    T::same(false, $ok->blocksFailed(), '대조: 블록 예외 없음');
    T::same(['core_ds'], $marks, '모두 채움 → 표시 없음(코어 값 그대로)');

    Cache::$store = [];
    $boards = new \Plugins\G7\Builder\Data\BoardPostsSource(new \Modules\Sirsoft\Board\Services\BoardService, $cache);
    $contracts = new \Plugins\G7\Builder\Data\ExtensionContract(new G7bLoginPlugins);
    $providers = [
        \Plugins\G7\Builder\Data\Blocks\PopularData::class => new \Plugins\G7\Builder\Data\Blocks\PopularData($boards),
        \Plugins\G7\Builder\Data\Blocks\TickerData::class => new \Plugins\G7\Builder\Data\Blocks\TickerData($boards),
        \Plugins\G7\Builder\Data\Blocks\HtmlData::class => new \Plugins\G7\Builder\Data\Blocks\HtmlData,
    ];
    // the recent, gallery and webzine providers throw (block fill fails) — the rest are the real providers
    $failing = new \Plugins\G7\Builder\View\BlockDataService(\Plugins\G7\Builder\Schema\BlockRegistry::defaults(), $boards, $contracts, $cache,
        static function (string $class) use ($providers) {
            return $providers[$class] ?? throw new RuntimeException('제공자 실패: '.$class);
        });
    [$ctx, $marks] = g7b_degraded_run($published, $failing);
    T::same(true, $ctx['gbuilder_page']['success'] ?? null, '블록 하나 실패해도 빌더 칸은 그림');
    T::same(true, $failing->blocksFailed(), '블록 예외 표시');
    T::same(['core_ds', 'gbuilder_page'], $marks, '빈 블록 → 렌더 표시(코어 값 유지)');
    $failing->fill(['has_sections' => false], 'home', 3, false, Audience::guest());
    T::same(false, $failing->blocksFailed(), '다음 채우기에서 초기화');
    Cache::$store = [];
});
