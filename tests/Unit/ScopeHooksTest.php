<?php

use App\Extension\HookManager;
use Illuminate\Support\Facades\Cache;
use Modules\Sirsoft\Board\Models\Post;
use Plugins\G7\Builder\Data\CoreScopeFacts;

/*
 * What makes the signed-in cache step aside: the two watched hooks plus global query scopes on the post model.
 * Uses the helpers (g7b_scope_*) and fake core of ScopeCacheTest as they are; the hook list is restored after the test.
 */

T::case('4-7 대상 훅 — list_query_extensions 와 filter_list_cache_variant 둘 다', function (): void {
    T::same(['sirsoft-board.post.list_query_extensions', 'sirsoft-board.post.filter_list_cache_variant'], CoreScopeFacts::HOOKS, '훅 2개');
    $saved = HookManager::$filters;
    Post::$scopes = [];
    HookManager::$filters = [];
    T::same(false, CoreScopeFacts::listened(), '둘 다 비면 리스너 없음');
    HookManager::$filters = [CoreScopeFacts::HOOKS[1] => [10 => ['strval']]];
    T::same(true, CoreScopeFacts::listened(), '캐시 변형 훅에 리스너 → 있음');
    HookManager::$filters = [CoreScopeFacts::HOOKS[1] => [10 => []]];
    T::same(false, CoreScopeFacts::listened(), '빈 우선순위 묶음만 → 없음(코어 판정과 같은 식)');
    HookManager::$filters = $saved;
});

T::case('4-7 게시글 모델 전역 쿼리 스코프 — 있으면(또는 판정 못 하면) 건너뜀', function (): void {
    T::same(false, CoreScopeFacts::postScoped(new class
    {
        public function getGlobalScopes(): array
        {
            return [];
        }
    }), '스코프 없음 → 없음');
    T::same(true, CoreScopeFacts::postScoped(new class
    {
        public function getGlobalScopes(): array
        {
            return ['x' => static fn () => null];
        }
    }), '스코프 있음 → 있음');
    T::same(true, CoreScopeFacts::postScoped(new class {}), '판정 메서드 없음 → 있음(안전 쪽)');
    T::same(true, CoreScopeFacts::postScoped(new class
    {
        public function getGlobalScopes(): array
        {
            throw new RuntimeException('x');
        }
    }), '예외 → 있음');
    $saved = HookManager::$filters;
    HookManager::$filters = [];
    Post::$scopes = ['tenant' => static fn () => null];
    T::same(true, CoreScopeFacts::listened(), '훅 없어도 전역 스코프가 있으면 건너뜀');
    Post::$scopes = [];
    T::same(false, CoreScopeFacts::listened(), '둘 다 없으면 캐시 씀');
    HookManager::$filters = $saved;
});

T::case('4-7 캐시 변형 훅·전역 스코프가 있으면 로그인 사용자 칸 읽기·쓰기 0, 출력은 같음', function (): void {
    $saved = HookManager::$filters;
    foreach (['hook' => static function (): void {
        HookManager::$filters = [CoreScopeFacts::HOOKS[1] => [20 => ['strval']]];
    }, 'scope' => static function (): void {
        HookManager::$filters = [];
        Post::$scopes = ['x' => static fn () => null];
    }] as $why => $arm) {
        g7b_scope_on();
        HookManager::$filters = [];
        Post::$scopes = [];
        $plain = g7b_scope_fill(g7b_scope_users()['member']);
        T::true(g7b_scope_keys() !== [], "{$why}: 대조 — 리스너·스코프 없으면 로그인 칸에 씀");
        g7b_scope_on();
        $arm();
        $out = g7b_scope_fill(g7b_scope_users()['member']);
        T::same([], g7b_scope_keys(), "{$why}: 로그인 칸 저장 0");
        T::same($plain, $out, "{$why}: 출력 같음");
        Post::$scopes = [];
    }
    HookManager::$filters = $saved;
    Cache::$store = [];
});
