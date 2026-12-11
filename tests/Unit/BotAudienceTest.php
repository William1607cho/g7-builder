<?php

use App\Contracts\Repositories\PluginRepositoryInterface;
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
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Data\GallerySource;
use Plugins\G7\Builder\Listeners\SeoHomeContextListener;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PublishedPageService;

/*
 * The bot path is forced to the guest view.
 *
 * The fake source imitates "whoever is signed in now" (a role): as the caller, the role may open the members-only
 * board (id 3 `members`) and the popular pool comes filtered for the current user, as in the core. As a guest only
 * guest boards are open, whatever the role. If any path fails to pass the context on, members-only posts (31, 32, 33)
 * mix into the output and the test catches it.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/HookListenerInterface.php';

final class G7bFakeBoards implements BoardSource
{
    public ?string $role = null;

    public function readableBoards(Audience $audience): array
    {
        $guest = [['id' => 1, 'slug' => 'notice', 'name' => '공지'], ['id' => 2, 'slug' => 'free', 'name' => '자유']];

        return $audience->isGuest() || $this->role === null ? $guest : [...$guest, ['id' => 3, 'slug' => 'members', 'name' => '회원']];
    }

    public function recentOfBoard(int $boardId): array
    {
        return [
            1 => [['id' => 11, 'title' => 'n', 'created_at' => '2026-11-20 10:00:00', 'is_secret' => false]],
            2 => [['id' => 21, 'title' => 'f', 'created_at' => '2026-11-21 10:00:00', 'is_secret' => false],
                ['id' => 22, 'title' => 's', 'created_at' => '2026-11-22 10:00:00', 'is_secret' => true]],
            3 => [['id' => 31, 'title' => 'm', 'created_at' => '2026-11-23 10:00:00', 'is_secret' => false]],
        ][$boardId] ?? [];
    }

    public function popular(string $period, int $limit): array
    {
        $free = ['id' => 21, 'board_slug' => 'free', 'board_name' => '자유', 'title' => 'f', 'created_at' => 'a'];

        return $this->role === null ? [$free] : [['id' => 33, 'board_slug' => 'members', 'board_name' => '회원', 'title' => 'm', 'created_at' => 'b'], $free];
    }

    public function categoriesOf(array $ids): array
    {
        return [];
    }
}

final class G7bFakeGallery implements GallerySource
{
    public function ofBoard(array $board, Audience $audience): array
    {
        return [
            2 => [['id' => 22, 'title' => 's', 'is_secret' => true, 'thumbnail' => null, 'created_at' => '2026-11-22 10:00:00'],
                ['id' => 23, 'title' => 'g', 'is_secret' => false, 'thumbnail' => '/storage/t.png', 'created_at' => '2026-11-21 09:00:00']],
            3 => [['id' => 32, 'title' => 'm', 'is_secret' => false, 'thumbnail' => '/storage/m.png', 'created_at' => '2026-11-23 09:00:00']],
        ][$board['id']] ?? [];
    }
}

final class G7bFakePlugins implements PluginRepositoryInterface
{
    public function findActiveByIdentifier(string $identifier): mixed
    {
        return $identifier === ExtensionContract::WEBZINE ? (object) ['id' => 1] : null;
    }
}

/** Test layout — all six board block types on "all boards" */
function g7b_bot_view(): array
{
    $all = ['mode' => 'all', 'ids' => []];
    $doc = ['_meta' => ['version' => 1], 'sections' => [['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [
        ['id' => 'r', 'type' => 'recent', 'props' => ['boards' => $all]],
        ['id' => 'p', 'type' => 'popular', 'props' => ['boards' => $all]],
        ['id' => 'k', 'type' => 'ticker', 'props' => ['boards' => $all]],
        ['id' => 'g', 'type' => 'gallery', 'props' => ['boards' => $all]],
        ['id' => 'w', 'type' => 'webzine', 'props' => ['boards' => $all]],
        ['id' => 'h', 'type' => 'html', 'props' => ['html' => '']],
    ]]]]]];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);

    return (new PageViewBuilder(BlockRegistry::defaults()))->build($r->config, 3);
}

/** @return array{0: BlockDataService, 1: G7bFakeBoards} */
function g7b_bot_service(): array
{
    $boards = new G7bFakeBoards;
    $gallery = new G7bFakeGallery;
    $cache = new BlockDataCache;
    $contracts = new ExtensionContract(new G7bFakePlugins);
    $providers = [
        RecentData::class => new RecentData($boards),
        PopularData::class => new PopularData($boards),
        TickerData::class => new TickerData($boards),
        GalleryData::class => new GalleryData($gallery),
        WebzineData::class => new WebzineData($gallery, $contracts, $cache),
        HtmlData::class => new HtmlData,
    ];
    $service = new BlockDataService(BlockRegistry::defaults(), $boards, $contracts, $cache, static fn (string $class) => $providers[$class]);

    return [$service, $boards];
}

/** Every post id in the output (lists and period tabs) */
function g7b_post_ids(array $view): array
{
    $ids = [];
    foreach ($view['sections'] ?? [] as $s) {
        foreach ($s['cols'] ?? [] as $c) {
            foreach ($c['blocks'] ?? [] as $b) {
                foreach ($b['items'] ?? [] as $it) {
                    $ids[] = $it['id'];
                }
                foreach ($b['periods'] ?? [] as $p) {
                    foreach ($p['items'] ?? [] as $it) {
                        $ids[] = $it['id'];
                    }
                }
            }
        }
    }
    sort($ids);

    return $ids;
}

function g7b_fill(?string $role, Audience $audience): array
{
    Cache::$store = [];
    [$service, $boards] = g7b_bot_service();
    $boards->role = $role;

    return $service->fill(g7b_bot_view(), 'home', 3, false, $audience);
}

T::case('4-1 봇 경로 — 가짜가 의미 있다(호출자 기준이면 회원 글이 보인다)', function (): void {
    T::true(in_array(31, g7b_post_ids(g7b_fill('member', Audience::caller())), true), '회원 호출자 기준: 회원 전용 글 31 보임');
    T::same(false, in_array(31, g7b_post_ids(g7b_fill(null, Audience::caller())), true), '비회원 호출자: 31 없음');
});

T::case('4-1 봇 경로 — 회원·operator·admin 으로 인증돼 있어도 비회원 출력과 같다(블록 6종)', function (): void {
    $anon = g7b_fill(null, Audience::caller());
    $anonBot = g7b_fill(null, Audience::guest());
    T::same($anon, $anonBot, '비회원 요청: 사람 경로 = 봇 경로');
    foreach (['member', 'operator', 'admin'] as $role) {
        $bot = g7b_fill($role, Audience::guest());
        T::same($anon, $bot, "{$role}: 봇 경로 출력 = 비회원 출력");
        T::same([], array_values(array_intersect([31, 32, 33], g7b_post_ids($bot))), "{$role}: 회원 전용 게시판 글 0");
    }
});

T::case('4-1 봇 경로 — 비밀글은 제목만(최근글 자물쇠·갤러리 썸네일 없음·티커 뺌)', function (): void {
    $bot = g7b_fill('admin', Audience::guest());
    $blocks = array_column($bot['sections'][0]['cols'][0]['blocks'], null, 'id');
    $recent = array_column($blocks['r']['items'], null, 'id');
    T::same(true, $recent[22]['is_secret'], '최근글: 비밀글 표시');
    T::same('s', $recent[22]['title'], '최근글: 비밀글 제목은 있음');
    T::same(false, in_array(22, array_column($blocks['k']['items'], 'id'), true), '티커: 비밀글 뺌');
    $gallery = array_column($blocks['g']['items'], null, 'id');
    T::same(null, $gallery[22]['thumbnail'], '갤러리: 비밀글 썸네일 없음');
    T::same(false, $gallery[22]['has_thumbnail'], '갤러리: 자물쇠 자리');
    $webzine = array_column($blocks['w']['items'], null, 'id');
    T::same(null, $webzine[22]['thumbnail'], '웹진: 비밀글 썸네일 없음');
    T::same(false, isset($bot['sections'][0]['cols'][0]['blocks'][0]['_data']), '_data 지움');
});

T::case('4-1 봇 리스너 — 로그인(admin) 요청이어도 비회원 기준으로 채운다', function (): void {
    Cache::$store = [];
    [$service, $boards] = g7b_bot_service();
    $boards->role = 'admin';
    $GLOBALS['g7b_app'][BlockDataService::class] = $service;
    $GLOBALS['g7b_app'][PublishedPageService::class] = new class {
        public function view(string $page): array
        {
            return g7b_bot_view();
        }
    };
    $ctx = (new SeoHomeContextListener)->fill([], ['layoutName' => 'home']);
    T::same(true, $ctx['gbuilder_page']['success'] ?? null, '컨텍스트 키');
    T::same(g7b_post_ids(g7b_fill(null, Audience::caller())), g7b_post_ids($ctx['gbuilder_page']['data']), '봇 컨텍스트 글 = 비회원 글');
    T::same([], array_values(array_intersect([31, 32, 33], g7b_post_ids($ctx['gbuilder_page']['data']))), '회원 전용 글 0');
    T::same([], (new SeoHomeContextListener)->fill([], ['layoutName' => 'board']), '홈이 아니면 그대로');
    unset($GLOBALS['g7b_app'][BlockDataService::class], $GLOBALS['g7b_app'][PublishedPageService::class]);
});

T::case('4-1 비회원 기준 게시판 — 코어 비회원 판정만으로 거른다(순서 유지)', function (): void {
    $active = [['id' => 5, 'slug' => 'b', 'name' => 'B'], ['id' => 3, 'slug' => 'members', 'name' => 'M'], ['id' => 1, 'slug' => 'a', 'name' => 'A']];
    $out = BoardPostsSource::guestReadable($active, static fn (string $slug): bool => $slug !== 'members');
    T::same([5, 1], array_column($out, 'id'), '비회원 권한 없는 게시판 뺌·순서 유지');
    T::same([], BoardPostsSource::guestReadable($active, static fn (string $slug): bool => false), '비회원 권한 없으면 빈 목록');
    T::same([], BoardPostsSource::guestReadable($active, static fn (string $slug): mixed => 1), '참(true)만 허용(느슨한 참 거부)');
});

T::case('4-1 갤러리·웹진 캐시 — 공용 캐시에는 실제 비회원 요청이 만든 목록만(1d-2: BlockDataCache::policy 로 옮김)', function (): void {
    T::same(BlockDataCache::GUEST_READ_WRITE, BlockDataCache::policy(false, false, false), '비회원 요청(사람): 읽기·쓰기');
    T::same(BlockDataCache::GUEST_READ_WRITE, BlockDataCache::policy(false, true, false), '비회원 요청(봇): 읽기·쓰기');
    T::same(BlockDataCache::NO_CACHE, BlockDataCache::policy(true, false, false), '로그인 요청(사람): 매번 조회');
    T::same(BlockDataCache::GUEST_READ_ONLY, BlockDataCache::policy(true, true, false), '로그인 요청(봇): 비회원 캐시 읽기만·없으면 빈 목록');
});
