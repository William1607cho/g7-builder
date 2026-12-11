<?php

use App\Extension\HookManager;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Cache;
use Laravel\Scout\SearchableScope;
use Modules\Sirsoft\Board\Models\Post;
use Plugins\G7\Builder\Data\CoreScopeFacts;

/*
 * The signed-in cache check does not count the framework scopes of the core Post (SoftDeletes, Scout). A scope is left
 * out only when registered name = real class name = a listed value. Checked once per request (tied to the request
 * object). The fake core and helpers are those of ScopeCacheTest.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/HookListenerInterface.php';
require_once dirname(__DIR__).'/stubs/BoardCoreStubs.php';

/** The two scopes the core 7.2.0 Post always has (registered under their class names, as Laravel does) */
function g7b_core_scopes(): array
{
    return [SoftDeletingScope::class => new SoftDeletingScope, SearchableScope::class => new SearchableScope];
}

/** Opens a new request (sets a new request object) */
function g7b_new_request(): void
{
    G7bRequest::$current = new G7bRequest;
}

function g7b_scope_reset(): void
{
    Post::$scopes = [];
    Post::$scopesFail = false;
    G7bRequest::$current = null;
    HookManager::$filters = [];
    Cache::$fail = null;
}

final class G7bTenantScope {}

class G7bSoftChild extends SoftDeletingScope {}

T::case('4-1 제외 목록 — 정확히 두 클래스 이름(SoftDeletingScope·SearchableScope)', function (): void {
    T::same(['Illuminate\\Database\\Eloquent\\SoftDeletingScope', 'Laravel\\Scout\\SearchableScope'], CoreScopeFacts::EXEMPT_SCOPES, '목록');
});

T::case('4-1 판정 — 제외 목록 밖의 스코프가 하나라도 있으면 있음', function (): void {
    $model = static fn (mixed $scopes): object => new class($scopes)
    {
        public function __construct(private mixed $scopes) {}

        public function getGlobalScopes(): mixed
        {
            return $this->scopes;
        }
    };
    T::same(false, CoreScopeFacts::postScoped($model([])), '없음 → 없음');
    T::same(false, CoreScopeFacts::postScoped($model([SoftDeletingScope::class => new SoftDeletingScope])), 'SoftDeletes 만 → 없음');
    T::same(false, CoreScopeFacts::postScoped($model(g7b_core_scopes())), 'SoftDeletes + Scout → 없음(코어 7.2.0 Post 모양)');
    T::same(true, CoreScopeFacts::postScoped($model(g7b_core_scopes() + [G7bTenantScope::class => new G7bTenantScope])), '+ 확장 스코프 클래스 → 있음');
    T::same(true, CoreScopeFacts::postScoped($model(g7b_core_scopes() + ['tenant' => static fn () => null])), '+ 클로저(이름 문자열) → 있음');
    T::same(true, CoreScopeFacts::postScoped($model(g7b_core_scopes() + ['0000abcd' => static fn () => null])), '+ 클로저(객체 해시 이름) → 있음');
    T::same(true, CoreScopeFacts::postScoped($model([SoftDeletingScope::class => static fn () => null])), '제외 이름 + 클로저 → 있음(이름만으로 빼지 않음)');
    T::same(true, CoreScopeFacts::postScoped($model([SoftDeletingScope::class => new G7bTenantScope])), '제외 이름 + 다른 클래스 객체 → 있음');
    T::same(true, CoreScopeFacts::postScoped($model([SoftDeletingScope::class => new G7bSoftChild])), '제외 이름 + 상속 클래스 객체 → 있음');
    T::same(true, CoreScopeFacts::postScoped($model([G7bSoftChild::class => new G7bSoftChild])), '상속 클래스(제 이름) → 있음');
    T::same(true, CoreScopeFacts::postScoped($model([SoftDeletingScope::class => new class extends SoftDeletingScope {}])), '제외 이름 + 익명 상속 → 있음');
    T::same(true, CoreScopeFacts::postScoped($model(['\\'.SoftDeletingScope::class => new SoftDeletingScope])), '앞 역슬래시 붙은 이름 → 있음(글자 그대로 비교)');
    T::same(true, CoreScopeFacts::postScoped($model([strtolower(SoftDeletingScope::class) => new SoftDeletingScope])), '대소문자 다른 이름 → 있음');
    T::same(true, CoreScopeFacts::postScoped($model([0 => new SoftDeletingScope])), '정수 이름 → 있음');
    T::same(true, CoreScopeFacts::postScoped($model('x')), '목록이 배열 아님 → 있음');
    T::same(true, CoreScopeFacts::postScoped(new class {}), '판정 메서드 없음 → 있음');
    Post::$scopesFail = true;
    T::same(true, CoreScopeFacts::postScoped(), '스코프 목록 조회 예외 → 있음');
    g7b_scope_reset();
});

T::case('4-1 SoftDeletes(+Scout)만, 리스너 없음 → 로그인 사용자 칸에 쓰고 두 번째 요청은 캐시 적중(캐시를 쓰는 블록 전부)', function (): void {
    $users = g7b_scope_users();
    foreach (['SoftDeletes 만' => [SoftDeletingScope::class => new SoftDeletingScope], 'SoftDeletes + Scout' => g7b_core_scopes()] as $label => $scopes) {
        g7b_scope_reset();
        g7b_scope_on();
        $plainOut = g7b_scope_fill($users['member']);
        g7b_scope_on();
        Post::$scopes = $scopes;
        g7b_new_request();
        $first = g7b_scope_fill($users['member']);
        $written = g7b_scope_keys();
        T::true($written !== [], "{$label}: 첫 요청이 로그인 칸에 씀");
        $kinds = array_values(array_unique(array_map(static fn (string $k): string => explode(':', explode(':s:', $k)[1])[1], $written)));
        sort($kinds);
        T::same(['cat', 'recent', 'webzine'], $kinds, "{$label}: 로그인 칸을 쓰는 블록 종류(최근글·티커 = recent, 분류 = cat, 웹진 카드 = webzine)");
        T::same($plainOut, $first, "{$label}: 출력 = 스코프 없을 때");

        g7b_new_request();
        $ops = [];
        Cache::$fail = static function (string $op, string $key) use (&$ops): void {
            if (str_contains($key, ':s:')) {
                $ops[] = [$op, $key, array_key_exists($key, Cache::$store)];
            }
        };
        G7bCore::$calls = [];
        $second = g7b_scope_fill($users['member']);
        Cache::$fail = null;
        $gets = array_values(array_filter($ops, static fn (array $o): bool => $o[0] === 'get'));
        $puts = array_values(array_filter($ops, static fn (array $o): bool => $o[0] === 'put'));
        T::same([], $puts, "{$label}: 두 번째 요청 로그인 칸 쓰기 0");
        T::true($gets !== [] && array_filter($gets, static fn (array $o): bool => $o[2] === false) === [], "{$label}: 두 번째 요청 로그인 칸 읽기는 모두 적중");
        $read = array_values(array_unique(array_column($gets, 1)));
        sort($read);
        $expected = $written;
        sort($expected);
        T::same($expected, $read, "{$label}: 첫 요청이 쓴 칸을 모두 읽음(블록마다 적중)");
        T::same(0, (G7bCore::$calls['recent:1'] ?? 0) + (G7bCore::$calls['recent:2'] ?? 0) + (G7bCore::$calls['recent:3'] ?? 0), "{$label}: 최근글·티커 코어 호출 0(「본인 범위」 diary 빼고)");
        T::same($first, $second, "{$label}: 두 번째 출력 = 첫 출력");
    }
    g7b_scope_reset();
    Cache::$store = [];
});

T::case('4-1 SoftDeletes + 확장 스코프(클래스·클로저)·목록 조회 예외 → 로그인 칸 읽기·쓰기 0, 출력 같음', function (): void {
    $users = g7b_scope_users();
    g7b_scope_reset();
    g7b_scope_on();
    $plain = g7b_scope_fill($users['member']);
    foreach (['확장 스코프 클래스' => static function (): void {
        Post::$scopes = g7b_core_scopes() + [G7bTenantScope::class => new G7bTenantScope];
    }, '클로저 스코프' => static function (): void {
        Post::$scopes = g7b_core_scopes() + ['tenant' => static fn () => null];
    }, '목록 조회 예외' => static function (): void {
        Post::$scopes = g7b_core_scopes();
        Post::$scopesFail = true;
    }] as $why => $arm) {
        g7b_scope_reset();
        g7b_scope_on();
        $arm();
        g7b_new_request();
        $seen = [];
        Cache::$fail = static function (string $op, string $key) use (&$seen): void {
            if (str_contains($key, ':s:')) {
                $seen[] = $op;
            }
        };
        $out = g7b_scope_fill($users['member']);
        Cache::$fail = null;
        T::same([], $seen, "{$why}: 로그인 칸 읽기·쓰기 0");
        T::same([], g7b_scope_keys(), "{$why}: 로그인 칸 저장 0");
        T::same($plain, $out, "{$why}: 출력 같음");
    }
    g7b_scope_reset();
    Cache::$store = [];
});

T::case('4-1 판정은 요청당 1회 — 같은 요청은 다시 쓰고, 새 요청은 새로 판정(요청 사이 공유 없음)', function (): void {
    $users = g7b_scope_users();
    g7b_scope_reset();
    g7b_scope_on();
    Post::$scopes = g7b_core_scopes();
    g7b_new_request();
    Post::$made = 0;
    g7b_scope_fill($users['member']);
    T::same(1, Post::$made, '한 요청(블록 12종 채우기) 안 판정 = 1회');
    CoreScopeFacts::listened();
    CoreScopeFacts::postScopedOnce();
    T::same(1, Post::$made, '같은 요청에서 다시 물어도 1회');
    T::true(g7b_scope_keys() !== [], '그 요청은 로그인 칸에 씀');

    Post::$scopes = g7b_core_scopes() + ['tenant' => static fn () => null];
    T::same(false, CoreScopeFacts::postScopedOnce(), '같은 요청 안에서는 처음 판정을 그대로 씀(요청 안 재사용)');
    g7b_new_request();
    g7b_scope_on();
    Post::$made = 0;
    g7b_scope_fill($users['member3']);
    T::same(1, Post::$made, '새 요청(다른 사용자) — 새로 판정 1회');
    T::same([], g7b_scope_keys(), '새 요청은 새 판정(확장 클로저 있음)대로 로그인 칸 0 — 앞 요청 결과를 쓰지 않음');

    G7bRequest::$current = null;
    Post::$made = 0;
    CoreScopeFacts::postScopedOnce();
    CoreScopeFacts::postScopedOnce();
    T::same(2, Post::$made, '요청 객체가 매번 다르면 매번 판정 — 묶을 요청이 없으면 다시 쓰지 않음(콘솔은 ScopeMemoConsoleTest)');
    g7b_scope_reset();
    Cache::$store = [];
});

T::case('4-1 SoftDeletes + Scout 에서 1d-3 지문 섞임 0 — 순서쌍(먼저 → 다음)마다 다음 사용자 출력 = 그 사용자 단독 출력', function (): void {
    $users = g7b_scope_users();
    // really fill the second user of each ordered pair ($second) and compare with that user's output on an empty cache
    $alone = [];
    foreach (['admin', 'member', 'operator'] as $who) {
        g7b_scope_reset();
        g7b_scope_on();
        Post::$scopes = g7b_core_scopes();
        g7b_new_request();
        $alone[$who] = g7b_login_ids(g7b_scope_fill($users[$who]));
    }
    T::same([53, 51, 32, 31, 22, 21, 11], $alone['member']['r'], '회원 단독 최근글 = 회원 범위');
    T::same([53, 52, 51, 41, 32, 31, 22, 21, 11], $alone['admin']['r'], 'admin 단독 최근글 = admin 범위');
    T::true($alone['operator'] !== $alone['member'] && $alone['admin'] !== $alone['member'], '전제: 세 사용자의 단독 출력이 서로 다름(순서가 섞이면 드러남)');
    foreach ([['admin', 'member'], ['member', 'admin'], ['operator', 'member'], ['member', 'operator'], ['admin', 'operator'], ['operator', 'admin']] as [$first, $second]) {
        g7b_scope_reset();
        g7b_scope_on();
        Post::$scopes = g7b_core_scopes();
        g7b_new_request();
        g7b_scope_fill($users[$first]);
        T::true(g7b_scope_keys() !== [], "{$first} 먼저: 로그인 칸이 실제로 쓰임");
        g7b_new_request();
        $out = g7b_login_ids(g7b_scope_fill($users[$second]));
        T::same($alone[$second], $out, "{$first} → {$second}: {$second} 출력 = {$second} 단독 출력(모든 블록)");
        if ($second === 'member') {
            foreach (['r', 'p', 'k', 'g', 'w'] as $b) {
                T::same([], array_values(array_intersect($out[$b], [41, 52])), "{$first} → 회원: 회원 블록 {$b} 에 admin 전용·남의 본인 범위 글 0");
            }
        }
    }
    g7b_scope_reset();
    Cache::$store = [];
});
