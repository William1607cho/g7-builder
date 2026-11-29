<?php

namespace Plugins\G7\Builder\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Plugins\G7\Builder\Support\PageShowCache;

/**
 * 일반 페이지 변경 → 일반 페이지 봇 SEO 캐시 비우기(2b).
 *
 * 페이지 만들기·수정·지우기·공개 전환(단건·일괄)·**버전 복원**(`after_restore` — 저장과 다른 훅이다)마다
 * `page/show` 를 비운다({@see PageShowCache} — 커밋 뒤, 실패는 경고만). 페이지 모듈이 그 페이지의 봇 캐시를 이미 비우지만,
 * 본문에 묶음 코드를 넣거나 뺀 변경이 빌더 쪽에서도 확실히 반영되게 같은 이벤트에서 한 번 더 비운다.
 * 페이지 모듈 SEO 캐시 리스너와 같이 동기 실행이다(`sync`).
 */
class PageShowCacheListener implements HookListenerInterface
{
    public const PAGE_HOOKS = [
        'sirsoft-page.page.after_create',
        'sirsoft-page.page.after_update',
        'sirsoft-page.page.after_delete',
        'sirsoft-page.page.after_publish',
        'sirsoft-page.page.after_restore',
    ];

    public static function getSubscribedHooks(): array
    {
        $hooks = [];
        foreach (self::PAGE_HOOKS as $hook) {
            $hooks[$hook] = ['method' => 'onPageChanged', 'priority' => 30, 'sync' => true];
        }

        return $hooks;
    }

    public function handle(...$args): void {}

    public function onPageChanged(mixed ...$args): void
    {
        PageShowCache::invalidate();
    }
}
