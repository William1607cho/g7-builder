<?php

use App\Extension\HookManager;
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
use Plugins\G7\Builder\Data\CoreScopeFacts;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Data\ScopeFingerprint;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\View\BlockDataService;
use Modules\Sirsoft\Board\Services\BoardService;
use Modules\Sirsoft\Board\Services\PostService;

/*
 * 1d-3 명령서 4-2 — 로그인 사용자 블록 데이터 캐시를 권한 범위 지문(`s:<지문>`)별로 나눈다.
 *
 * 실제 빌더 원천·캐시·제공자를 권한 범위가 사용자마다 다른 가짜 코어(tests/stubs/ScopeStubs.php) 위에서 돌린다.
 * 블록 12종 구성은 BotLoggedInTest 의 `g7b_login_view()`(같은 실행기에서 먼저 읽힌다).
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/HookListenerInterface.php';
require_once dirname(__DIR__).'/stubs/BoardCoreStubs.php';

/** @return array{0: BlockDataService, 1: BlockDataCache} */
function g7b_scope_service(?BlockDataCache $cache = null): array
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

    return [new BlockDataService(BlockRegistry::defaults(), $boards, $contracts, $cache, static fn (string $class) => $providers[$class]), $cache];
}

/** 사람 화면(호출자 기준) 채우기 */
function g7b_scope_fill(?object $user, ?BlockDataCache $cache = null, ?Audience $audience = null): array
{
    Auth::$user = $user;
    [$service] = g7b_scope_service($cache);
    $out = $service->fill(g7b_login_view(), 'home', 3, false, $audience ?? Audience::caller());
    Auth::$user = null;

    return $out;
}

/** @return array<string, object|null> */
function g7b_scope_users(): array
{
    return [
        'guest' => null,
        'member' => new G7bUser(5, 'member'),
        'member2' => new G7bUser(7, 'member'),
        'member3' => new G7bUser(8, 'member'),
        'operator' => new G7bUser(6, 'operator'),
        'operator2' => new G7bUser(9, 'operator'),
        'admin' => new G7bUser(1, 'admin'),
    ];
}

function g7b_scope_on(): void
{
    Cache::$store = [];
    Cache::$fail = null;
    G7bCore::reset();
    G7bScope::$on = true;
}

/** 지금 저장된 로그인 칸 키 */
function g7b_scope_keys(): array
{
    return array_values(array_filter(array_keys(Cache::$store), static fn (string $k): bool => str_contains($k, ':s:')));
}

/** 로그인 칸 키(블록 하나의 접미사) — 그 사용자로 */
function g7b_scope_key(?object $user, string $suffix, ?int $boardId = null): ?string
{
    Auth::$user = $user;
    $cache = new BlockDataCache;
    $cache->scope('home', 3, false, BlockDataCache::NO_PRESET, Audience::caller());
    $cache->readable((new BoardPostsSource(new BoardService, $cache))->readableBoards(Audience::caller()));
    $key = $cache->memberKey($suffix, $boardId);
    Auth::$user = null;

    return $key;
}

T::case('4-2 넓은 범위(admin)가 먼저 → 좁은 범위(회원): 회원 출력에 admin 전용 게시판 글 0, 남의 「본인 범위」 글 0, 비밀글은 제목만', function (): void {
    foreach ([['admin', 'member'], ['member', 'admin']] as [$first, $second]) {
        g7b_scope_on();
        $users = g7b_scope_users();
        g7b_scope_fill($users[$first]);
        $out = g7b_login_ids(g7b_scope_fill($users['member']));
        $admin = g7b_login_ids(g7b_scope_fill($users['admin']));
        $label = "{$first} 먼저";
        T::same([53, 51, 32, 31, 22, 21, 11], $out['r'], "{$label}: 회원 최근글 = 회원 범위(41·52 없음)");
        T::same([53, 52, 51, 41, 32, 31, 22, 21, 11], $admin['r'], "{$label}: admin 최근글 = admin 범위");
        foreach (['r', 'p', 'k', 'g', 'w'] as $b) {
            T::same([], array_values(array_intersect($out[$b], [41, 52])), "{$label}: 회원 블록 {$b} 에 admin 전용·남의 본인 범위 글 0");
        }
        Auth::$user = null;
    }

    g7b_scope_on();
    g7b_scope_fill(g7b_scope_users()['admin']);
    $view = g7b_scope_fill(g7b_scope_users()['member']);
    $blocks = array_column($view['sections'][0]['cols'][0]['blocks'], null, 'id');
    $secret = array_values(array_filter($blocks['r']['items'], static fn (array $i): bool => $i['is_secret'] === true));
    T::same([53, 22], array_column($secret, 'id'), '비밀글은 최근글에 자물쇠 + 제목으로 나온다');
    T::same(RecentData::ITEM_KEYS, array_keys($secret[0]), '비밀글 항목 칸 = 최근글 칸뿐(본문 없음)');
    $gallerySecret = array_values(array_filter($blocks['g']['items'], static fn (array $i): bool => $i['is_secret'] === true));
    T::same([null, null], array_column($gallerySecret, 'thumbnail'), '갤러리 비밀글은 썸네일 없음');
    T::same([], array_values(array_filter(array_column($blocks['k']['items'], 'id'), static fn (int $id): bool => in_array($id, [22, 53], true))), '티커는 비밀글을 뺀다');
});

T::case('4-2 같은 권한의 회원 2명은 같은 키를 공유한다(캐시 적중) — 「본인 범위」 게시판만 매번 코어', function (): void {
    g7b_scope_on();
    $users = g7b_scope_users();
    T::same(g7b_scope_key($users['member'], 'recent:1:20', 1), g7b_scope_key($users['member3'], 'recent:1:20', 1), '회원 5·8 같은 키');
    T::true(is_string(g7b_scope_key($users['member'], 'recent:1:20', 1)), '키 있음');
    g7b_scope_fill($users['member']);
    G7bCore::$calls = [];
    $out = g7b_login_ids(g7b_scope_fill($users['member3']));
    T::same(0, (G7bCore::$calls['recent:1'] ?? 0) + (G7bCore::$calls['recent:2'] ?? 0) + (G7bCore::$calls['recent:3'] ?? 0), '두 번째 회원: 게시판 1·2·3 최근글은 캐시 적중(코어 0)');
    T::true((G7bCore::$calls['recent:5'] ?? 0) > 0, '두 번째 회원: 「본인 범위」 diary 는 매번 코어');
    T::same([32, 31, 22, 21, 11], $out['r'], '회원 8 은 diary 글이 없다(회원 5 의 본인 글이 섞이지 않음)');
    T::same(null, g7b_scope_key($users['member'], 'recent:5:20', 5), '「본인 범위」 게시판은 로그인 칸 키 없음');
    $diaryKeys = array_filter(g7b_scope_keys(), static fn (string $k): bool => str_contains($k, ':recent:5:'));
    T::same([], array_values($diaryKeys), '「본인 범위」 게시판 최근글은 캐시에 쓰지 않음');
});

T::case('4-2 권한이 다른 회원 2명은 다른 키, 권한을 바꾸면 새 지문(옛 캐시를 안 씀)', function (): void {
    g7b_scope_on();
    $users = g7b_scope_users();
    $member = g7b_scope_key($users['member'], 'recent:1:20', 1);
    T::true($member !== g7b_scope_key($users['admin'], 'recent:1:20', 1), '회원 ≠ admin');
    T::true($member !== g7b_scope_key($users['operator'], 'recent:1:20', 1), '회원 ≠ operator(소유역할 범위)');
    T::same(g7b_scope_key($users['operator'], 'recent:1:20', 1), g7b_scope_key($users['operator2'], 'recent:1:20', 1), 'operator 6·9(같은 역할·권한) 같은 키');
    g7b_scope_fill($users['member']);
    G7bScope::$grantStaff[5] = true;
    $changed = g7b_scope_key($users['member'], 'recent:1:20', 1);
    T::true($changed !== null && $changed !== $member, '권한을 바꾼 뒤 지문이 바뀜');
    G7bCore::$calls = [];
    $out = g7b_login_ids(g7b_scope_fill($users['member']));
    T::true((G7bCore::$calls['recent:1'] ?? 0) > 0, '바뀐 지문이라 옛 칸을 읽지 않고 코어를 다시 부름');
    T::true(in_array(41, $out['r'], true), '새 권한(staff) 글이 보임');
});

T::case('4-2 대상 훅에 다른 리스너가 있으면 로그인 사용자 캐시 읽기·쓰기 0(블록 12종)', function (): void {
    foreach (['member', 'operator', 'admin'] as $who) {
        g7b_scope_on();
        HookManager::$filters[CoreScopeFacts::HOOKS[0]] = [20 => [static fn (array $c): array => $c]];
        $seen = [];
        Cache::$fail = static function (string $op, string $key) use (&$seen): void {
            $seen[] = $op.' '.$key;
        };
        $out = g7b_scope_fill(g7b_scope_users()[$who]);
        Cache::$fail = null;
        $member = array_values(array_filter($seen, static fn (string $s): bool => str_contains($s, ':s:') || str_contains($s, ':u:')));
        T::same([], $member, "{$who}: 로그인 칸 읽기·쓰기 0");
        T::same([], g7b_scope_keys(), "{$who}: 로그인 칸 저장 0");
        g7b_scope_on();
        T::same($out, g7b_scope_fill(g7b_scope_users()[$who]), "{$who}: 출력은 리스너 없을 때와 같음(가짜 리스너는 조건을 더하지 않음)");
    }
    g7b_scope_on();
    HookManager::$filters[CoreScopeFacts::HOOKS[0]] = [20 => []];
    T::same(false, CoreScopeFacts::listened(), '빈 우선순위 묶음만 남으면 리스너 없음(코어 판정과 같음)');
    HookManager::$filters[CoreScopeFacts::HOOKS[0]][10] = ['strval'];
    T::same(true, CoreScopeFacts::listened(), '콜백 하나면 리스너 있음');
});

T::case('4-2 블록 12종 × 비회원·회원·operator·admin — 캐시 경유 출력 = 캐시 없이 그린 출력(순서를 바꿔 섞어도)', function (): void {
    $users = g7b_scope_users();
    $fresh = [];
    foreach ($users as $name => $user) {
        g7b_scope_on();
        $fresh[$name] = g7b_scope_fill($user);
    }
    foreach ([array_keys($users), array_reverse(array_keys($users))] as $n => $order) {
        g7b_scope_on();
        foreach ([1, 2] as $round) {
            foreach ($order as $name) {
                T::same($fresh[$name], g7b_scope_fill($users[$name]), "순서 {$n}·{$round}회차: {$name} 캐시 경유 = 캐시 없이");
            }
        }
    }
    $types = array_column($fresh['member']['sections'][0]['cols'][0]['blocks'], 'type');
    T::same(['text', 'recent', 'popular', 'ticker', 'gallery', 'webzine', 'html', 'spacer', 'button', 'image', 'grid', 'hero'], $types, '블록 12종');
    T::true(count(g7b_scope_keys()) > 0, '로그인 칸이 실제로 쓰였다(리스너 없음)');
});

T::case('4-2 비회원 g 키·봇 경로 출력은 1d-2 와 같다', function (): void {
    g7b_scope_on();
    G7bScope::$on = false;
    $guest = g7b_login_ids(g7b_scope_fill(null));
    T::same([22, 21, 11], $guest['r'], '비회원 최근글(1d-2 기대 그대로)');
    T::same([21, 11], $guest['k'], '비회원 티커');
    T::true(count(array_filter(array_keys(Cache::$store), static fn (string $k): bool => str_contains($k, ':home:3:-:p:g:recent:1:20'))) === 1, 'g 키 모양 그대로');
    $bot = g7b_login_ids(g7b_scope_fill(g7b_scope_users()['admin'], null, Audience::guest()));
    T::same($guest, $bot, '로그인 봇 = 비회원 출력(g 읽기만)');
    T::same([], g7b_scope_keys(), '봇 경로는 로그인 칸을 쓰지 않음');
    g7b_scope_on();
    $bot = g7b_login_ids(g7b_scope_fill(g7b_scope_users()['admin'], null, Audience::guest()));
    T::same([], $bot['r'], '로그인 봇 + g 캐시 없음 → 빈 목록(1d-2 그대로)');
});

T::case('4-2 지문을 못 만들거나 캐시에서 예외가 나면 캐시 없이 그린다', function (): void {
    $users = g7b_scope_users();
    g7b_scope_on();
    $expected = g7b_scope_fill($users['member']);
    g7b_scope_on();
    $cache = new BlockDataCache(null, static fn (array $r): ?array => throw new RuntimeException('권한 조회 실패'));
    T::same($expected, g7b_scope_fill($users['member'], $cache), '지문 입력 예외 → 출력 같음');
    T::same([], g7b_scope_keys(), '지문 입력 예외 → 로그인 칸 0');
    g7b_scope_on();
    $cache = new BlockDataCache(null, static fn (array $r): ?array => null);
    T::same($expected, g7b_scope_fill($users['member'], $cache), '지문 입력 없음(null) → 출력 같음');
    T::same([], g7b_scope_keys(), '지문 입력 없음 → 로그인 칸 0');
    g7b_scope_on();
    $cache = new BlockDataCache(null, null, static fn (): bool => throw new RuntimeException('훅 목록 실패'));
    T::same($expected, g7b_scope_fill($users['member'], $cache), '훅 판정 예외 → 건너뜀, 출력 같음');
    T::same([], g7b_scope_keys(), '훅 판정 예외 → 로그인 칸 0');
    foreach (['get', 'put'] as $op) {
        g7b_scope_on();
        Cache::$fail = static function (string $o, string $key) use ($op): void {
            if ($o === $op && str_contains($key, ':s:')) {
                throw new RuntimeException('캐시 실패');
            }
        };
        T::same($expected, g7b_scope_fill($users['member']), "캐시 {$op} 예외 → 출력 같음");
        Cache::$fail = null;
    }
    g7b_scope_on();
    $facts = new BlockDataCache(null, static fn (array $r): ?array => ['list' => [1]] + array_fill_keys(ScopeFingerprint::FIELDS, ['x']));
    T::same($expected, g7b_scope_fill($users['member'], $facts), '지문 입력이 정수 목록이 아님 → 건너뜀');
    T::same([], g7b_scope_keys(), '잘못된 입력 → 로그인 칸 0');
});

T::case('4-2 지문 — 순수 함수(16진 32자, 순서 무관, 칸 누락·형식 오류는 null)', function (): void {
    $facts = array_fill_keys(ScopeFingerprint::FIELDS, []);
    $facts['list'] = [3, 1, 2];
    $facts['read'] = [2, 3, 1];
    $fp = ScopeFingerprint::of($facts);
    T::true(is_string($fp) && preg_match('/^[0-9a-f]{32}$/', $fp) === 1, '16진 32자');
    $same = $facts;
    $same['list'] = [1, 2, 3, 3];
    $same['read'] = [1, 2, 3];
    T::same($fp, ScopeFingerprint::of($same), '정렬·중복 무관');
    $other = $facts;
    $other['manager'] = [1];
    T::true($fp !== ScopeFingerprint::of($other), '칸 하나가 다르면 다른 지문');
    $moved = $facts;
    $moved['read_role'] = [1];
    $movedSelf = $facts;
    $movedSelf['read_self'] = [1];
    T::true(ScopeFingerprint::of($moved) !== ScopeFingerprint::of($movedSelf), '같은 id 라도 칸이 다르면 다른 지문');
    $missing = $facts;
    unset($missing['manager']);
    T::same(null, ScopeFingerprint::of($missing), '칸 누락 → null');
    $bad = $facts;
    $bad['read'] = ['1'];
    T::same(null, ScopeFingerprint::of($bad), '문자열 id → null');
    $bad['read'] = [0];
    T::same(null, ScopeFingerprint::of($bad), '0 → null');
    T::same([5 => true], ScopeFingerprint::selfBoards(['read_self' => [5]]), '「본인 범위」 게시판');
    T::same([], ScopeFingerprint::selfBoards(null), '입력 없음 → 빈 목록');
});

T::case('4-2 지문 입력은 게시판 id·역할 id 뿐(사용자 id 없음), 역할은 소유역할 범위가 있을 때만', function (): void {
    g7b_scope_on();
    $readable = [['id' => 1, 'slug' => 'notice'], ['id' => 2, 'slug' => 'free'], ['id' => 3, 'slug' => 'members'], ['id' => 5, 'slug' => 'diary']];
    Auth::$user = new G7bUser(6, 'operator');
    $op = (new CoreScopeFacts)->collect($readable);
    Auth::$user = new G7bUser(5, 'member');
    $member = (new CoreScopeFacts)->collect($readable);
    Auth::$user = new G7bUser(1, 'admin');
    $admin = (new CoreScopeFacts)->collect($readable);
    Auth::$user = null;
    T::same(ScopeFingerprint::FIELDS, array_keys($op), '칸 = 정해진 칸뿐');
    T::same([3], $op['read_role'], 'operator 소유역할 범위 = members');
    T::same([5], $op['read_self'], 'operator 본인 범위 = diary');
    T::same([2], $op['roles'], 'operator 역할 id(소유역할 범위가 있어서)');
    T::same([2], $op['secret_role'], 'operator 비밀글 열람 = free(소유역할)');
    T::same([], $member['roles'], '회원은 소유역할 범위가 없어 역할 id 를 넣지 않음');
    T::same([1, 2, 3, 5], $admin['secret_all'], 'admin 비밀글 전체');
    T::same([1, 2, 3, 5], $admin['manager'], 'admin 게시판 관리자');
    T::same(null, (new CoreScopeFacts)->collect($readable), '비회원 → null');
    foreach ([$op, $member, $admin] as $facts) {
        T::same(false, str_contains((string) ScopeFingerprint::canonical($facts), '"id"'), '원문에 사용자 칸 없음');
    }
});
