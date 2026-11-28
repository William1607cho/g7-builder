<?php

use Modules\Sirsoft\Board\Models\Post;
use Plugins\G7\Builder\Data\CoreScopeFacts;

/*
 * 1e-2 검토 F2 처리(1e-3) 시험.
 * 가짜 코어·도우미는 ScopeCacheTest·ScopeExemptTest 와 같다.
 */

function g7b_console_reset(): void
{
    G7bApp::$console = false;
    G7bApp::$throw = false;
    g7b_scope_reset();
}

T::case('F2 처리 — 사례 1', function (): void {
    g7b_console_reset();
    G7bApp::$console = true;
    g7b_new_request();
    Post::$scopes = g7b_core_scopes();
    Post::$made = 0;
    T::same(false, CoreScopeFacts::postScopedOnce(), '코어 스코프만 → 없음');
    Post::$scopes = g7b_core_scopes() + ['tenant' => static fn () => null];
    T::same(true, CoreScopeFacts::postScopedOnce(), '같은 요청 객체에서 스코프가 붙으면 → 있음(다시 판정)');
    T::same(true, CoreScopeFacts::listened(), 'listened() 도 있음');
    T::same(3, Post::$made, '부를 때마다 판정(3회)');
    g7b_console_reset();
});

T::case('F2 처리 — 사례 2', function (): void {
    foreach (['ㄱ' => static function (): void {
        G7bApp::$throw = true;
    }, 'ㄴ' => static function (): void {
        G7bApp::$console = null;
    }, 'ㄷ' => static function (): void {
        G7bApp::$console = '0';
    }] as $why => $arm) {
        g7b_console_reset();
        $arm();
        g7b_new_request();
        Post::$scopes = g7b_core_scopes();
        Post::$made = 0;
        CoreScopeFacts::postScopedOnce();
        CoreScopeFacts::postScopedOnce();
        T::same(2, Post::$made, "{$why}: 매번 판정(2회)");
    }
    g7b_console_reset();
});

T::case('F2 처리 — 사례 3', function (): void {
    g7b_console_reset();
    g7b_new_request();
    Post::$scopes = g7b_core_scopes();
    Post::$made = 0;
    CoreScopeFacts::postScopedOnce();
    Post::$scopes = g7b_core_scopes() + ['tenant' => static fn () => null];
    T::same(false, CoreScopeFacts::postScopedOnce(), '같은 요청 안에서는 처음 판정');
    T::same(1, Post::$made, '같은 요청 판정 1회');
    g7b_new_request();
    T::same(true, CoreScopeFacts::postScopedOnce(), '새 요청 → 새 판정(있음)');
    g7b_console_reset();
});
