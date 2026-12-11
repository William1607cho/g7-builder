<?php

use App\Contracts\Repositories\PluginRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Data\Blocks\GalleryData;
use Plugins\G7\Builder\Data\Blocks\HtmlData;
use Plugins\G7\Builder\Data\Blocks\PopularData;
use Plugins\G7\Builder\Data\Blocks\RecentData;
use Plugins\G7\Builder\Data\Blocks\TickerData;
use Plugins\G7\Builder\Data\Blocks\WebzineData;
use Plugins\G7\Builder\Data\BoardGallerySource;
use Plugins\G7\Builder\Data\BoardPostsSource;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\PageViewBuilder;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostService;

/*
 * Bot path + signed in + no builder cache → per-user lists are empty (no core call, no cache write).
 *
 * The real builder sources (BoardPostsSource, BoardGallerySource), block data cache and providers run on a fake core
 * (tests/stubs/BoardCoreStubs.php). The fake extension hook (G7bCore::$expand) adds posts (id 9xx) for signed-in users
 * only — values that must never reach the shared SEO cache.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/HookListenerInterface.php';
require_once dirname(__DIR__).'/stubs/BoardCoreStubs.php';

final class G7bLoginPlugins implements PluginRepositoryInterface
{
    public function findActiveByIdentifier(string $identifier): mixed
    {
        return $identifier === ExtensionContract::WEBZINE ? (object) ['id' => 1] : null;
    }
}

/** A layout holding all 12 block types */
function g7b_login_view(): array
{
    $all = ['mode' => 'all', 'ids' => []];
    $btn = ['label' => '가기', 'href' => '/', 'new_tab' => false, 'style' => 'fill', 'size' => 'md', 'icon' => '', 'icon_pos' => 'before'];
    $doc = ['_meta' => ['version' => 1], 'sections' => [['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [
        ['id' => 't', 'type' => 'text', 'props' => ['title' => '제목', 'body' => '본문']],
        ['id' => 'r', 'type' => 'recent', 'props' => ['boards' => $all]],
        ['id' => 'p', 'type' => 'popular', 'props' => ['boards' => $all]],
        ['id' => 'k', 'type' => 'ticker', 'props' => ['boards' => $all]],
        ['id' => 'g', 'type' => 'gallery', 'props' => ['boards' => $all]],
        ['id' => 'w', 'type' => 'webzine', 'props' => ['boards' => $all]],
        ['id' => 'h', 'type' => 'html', 'props' => ['html' => '']],
        ['id' => 'sp', 'type' => 'spacer', 'props' => []],
        ['id' => 'b', 'type' => 'button', 'props' => ['buttons' => [$btn]]],
        ['id' => 'i', 'type' => 'image', 'props' => ['src' => '/storage/a.png', 'alt' => '그림']],
        ['id' => 'gr', 'type' => 'grid', 'props' => ['items' => [['icon' => 'bolt', 'title' => '하나', 'body' => '설명', 'href' => '']]]],
        ['id' => 'he', 'type' => 'hero', 'props' => ['title' => '큰 제목', 'buttons' => [$btn]]],
    ]]]]]];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);

    return (new PageViewBuilder(BlockRegistry::defaults()))->build($r->config, 3);
}

/** The block data service over the fake core board services (ScopeCacheTest builds on it) */
function g7b_login_service(?BlockDataCache $cache = null): BlockDataService
{
    $cache ??= new BlockDataCache;
    $boards = new BoardPostsSource(new BoardService, $cache);
    $gallery = new BoardGallerySource(new BoardService, new PostService, $cache);
    $contracts = new ExtensionContract(new G7bLoginPlugins);
    $providers = [
        RecentData::class => new RecentData($boards),
        PopularData::class => new PopularData($boards),
        TickerData::class => new TickerData($boards),
        GalleryData::class => new GalleryData($gallery),
        WebzineData::class => new WebzineData($gallery, $contracts, $cache),
        HtmlData::class => new HtmlData,
    ];

    return new BlockDataService(BlockRegistry::defaults(), $boards, $contracts, $cache, static fn (string $class) => $providers[$class]);
}

/** @param ?string $role null for a guest request */
function g7b_login_fill(?string $role, Audience $audience): array
{
    Auth::$user = $role === null ? null : (object) ['id' => ['member' => 5, 'operator' => 6, 'admin' => 1][$role], 'role' => $role];
    $out = g7b_login_service()->fill(g7b_login_view(), 'home', 3, false, $audience);
    Auth::$user = null;

    return $out;
}

/** block id => data list summary (post ids) */
function g7b_login_ids(array $view): array
{
    $out = [];
    foreach ($view['sections'][0]['cols'][0]['blocks'] as $b) {
        $ids = array_column($b['items'] ?? [], 'id');
        foreach ($b['periods'] ?? [] as $p) {
            $ids = [...$ids, ...array_column($p['items'] ?? [], 'id')];
        }
        $out[$b['id']] = $ids;
    }

    return $out;
}

function g7b_login_expand(): void
{
    G7bCore::$expand = static fn (object $user): array => [
        ['board_id' => 2, 'id' => 900 + (int) $user->id, 'title' => 'u'.$user->id, 'created_at' => '2026-11-26 10:00:00', 'is_secret' => false, 'category' => null, 'thumbnail' => '/storage/u.png'],
    ];
}

T::case('4-1(1d-2) 가짜가 의미 있다 — 호출자 기준 로그인이면 회원 글·훅으로 늘린 글이 보인다', function (): void {
    Cache::$store = [];
    G7bCore::reset();
    g7b_login_expand();
    $ids = array_merge(...array_values(g7b_login_ids(g7b_login_fill('admin', Audience::caller()))));
    T::true(in_array(31, $ids, true), '회원 전용 글 31 보임(사람 화면·admin)');
    T::true(in_array(901, $ids, true), '훅이 늘린 글 901 보임(사람 화면·admin)');
});

T::case('4-1(1d-2) 로그인 + 봇 + 캐시 없음 → 사용자 기준 블록은 빈 목록, 코어 호출 0, 캐시 쓰기 0(블록 12종)', function (): void {
    foreach (['member', 'operator', 'admin'] as $role) {
        Cache::$store = [];
        G7bCore::reset();
        g7b_login_expand();
        $before = Cache::$store;
        $bot = g7b_login_fill($role, Audience::guest());
        $ids = g7b_login_ids($bot);
        foreach (['r', 'p', 'k', 'g', 'w'] as $id) {
            T::same([], $ids[$id], "{$role}: 블록 {$id} 빈 목록");
        }
        T::same(0, (G7bCore::$calls['recent'] ?? 0) + (G7bCore::$calls['popular'] ?? 0) + (G7bCore::$calls['posts'] ?? 0), "{$role}: 사용자 기준 코어 호출 0");
        T::same($before, Cache::$store, "{$role}: 캐시 쓰기 0");
        $types = array_column($bot['sections'][0]['cols'][0]['blocks'], 'type');
        T::same(['text', 'recent', 'popular', 'ticker', 'gallery', 'webzine', 'html', 'spacer', 'button', 'image', 'grid', 'hero'], $types, "{$role}: 블록 12종 모두 그려짐(빈 목록 포함)");
    }
});

T::case('4-1(1d-2) 로그인 + 봇 + 캐시 있음 → 비회원 출력과 같다, 회원 글·훅 글 0, 쓰기 0', function (): void {
    foreach (['member', 'operator', 'admin'] as $role) {
        Cache::$store = [];
        G7bCore::reset();
        g7b_login_expand();
        $guest = g7b_login_fill(null, Audience::guest());
        $afterGuest = Cache::$store;
        T::true(count(array_filter(array_keys($afterGuest), static fn (string $k): bool => str_contains($k, ':g:'))) >= 5, "{$role}: 비회원 요청이 g 칸을 채움");
        G7bCore::reset();
        g7b_login_expand();
        $bot = g7b_login_fill($role, Audience::guest());
        T::same($guest, $bot, "{$role}: 봇(로그인) = 비회원 출력");
        T::same($afterGuest, Cache::$store, "{$role}: 캐시 쓰기 0");
        T::same(0, (G7bCore::$calls['recent'] ?? 0) + (G7bCore::$calls['popular'] ?? 0) + (G7bCore::$calls['posts'] ?? 0), "{$role}: 사용자 기준 코어 호출 0");
        $all = array_merge(...array_values(g7b_login_ids($bot)));
        T::same([], array_values(array_intersect($all, [31, 905, 906, 901])), "{$role}: 회원 전용·훅 글 0");
    }
});

T::case('4-1(1d-2·1d-3) 사람 화면(로그인)이 만든 캐시는 봇 경로에 쓰이지 않는다(s:<지문> 칸)', function (): void {
    Cache::$store = [];
    G7bCore::reset();
    g7b_login_expand();
    g7b_login_fill('admin', Audience::caller());
    $keys = array_keys(Cache::$store);
    T::same(0, count(array_filter($keys, static fn (string $k): bool => str_contains($k, ':g:'))), '로그인 사람 화면은 g 칸에 쓰지 않음');
    T::true(count(array_filter($keys, static fn (string $k): bool => preg_match('/:s:[0-9a-f]{32}:recent:/', $k) === 1)) > 0, '최근글은 s:<지문> 칸(1d-3)');
    T::same(0, count(array_filter($keys, static fn (string $k): bool => str_contains($k, ':u:'))), '1d-2 의 u 칸은 쓰지 않음(1d-3)');
    $bot = g7b_login_fill('member', Audience::guest());
    foreach (['r', 'p', 'k', 'g', 'w'] as $id) {
        T::same([], g7b_login_ids($bot)[$id], "s 칸만 있으면 봇은 빈 목록: {$id}");
    }
});

T::case('4-1(1d-2) 비회원 요청의 봇 경로는 지금처럼 정상 조회', function (): void {
    Cache::$store = [];
    G7bCore::reset();
    g7b_login_expand();
    $ids = g7b_login_ids(g7b_login_fill(null, Audience::guest()));
    T::same([22, 21, 11], $ids['r'], '최근글: 비회원 게시판 글(비밀글 표시 포함)');
    T::same([21, 11], $ids['k'], '티커: 비밀글 뺌');
    T::same([22, 21, 11], $ids['g'], '갤러리: 비회원 게시판 글(비밀글은 썸네일 없이)');
    T::true((G7bCore::$calls['recent'] ?? 0) > 0, '코어 최근글 호출 있음');
});

T::case('4-1(1d-2) 캐시 판정 — 순수 함수', function (): void {
    T::same(BlockDataCache::GUEST_READ_WRITE, BlockDataCache::policy(false, false, true), '비회원(사람)');
    T::same(BlockDataCache::GUEST_READ_WRITE, BlockDataCache::policy(false, true, false), '비회원(봇)');
    T::same(BlockDataCache::GUEST_READ_ONLY, BlockDataCache::policy(true, true, true), '로그인 봇 — 최근글');
    T::same(BlockDataCache::GUEST_READ_ONLY, BlockDataCache::policy(true, true, false), '로그인 봇 — 갤러리·인기글');
    T::same(BlockDataCache::MEMBER_READ_WRITE, BlockDataCache::policy(true, false, true), '로그인 사람 — 최근글 s:<지문> 칸');
    T::same(BlockDataCache::NO_CACHE, BlockDataCache::policy(true, false, false), '로그인 사람 — 갤러리·인기글 매번');
    $c = new BlockDataCache(static fn (): bool => false);
    $c->scope('home', 3, false);
    T::true(str_contains($c->key('x'), ':home:3:-:p:g:x'), '키에 만든 쪽 g');
    T::same(null, $c->memberKey('x'), '열람 게시판을 모르면 로그인 칸 키 없음(1d-3)');
});
