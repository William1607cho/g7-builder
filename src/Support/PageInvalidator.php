<?php

namespace Plugins\G7\Builder\Support;

use App\Seo\Contracts\SeoCacheManagerInterface;
use Plugins\G7\Builder\View\PageCache;

/**
 * 캐시 무효화 — 데이터 캐시 포인터와 봇 홈 캐시(`invalidateByLayout('home')`, 페이지 모듈 `SeoPageCacheListener` 방식).
 */
final class PageInvalidator implements Invalidator
{
    public function __construct(private readonly PageCache $cache) {}

    public function published(string $pageKey): void
    {
        $this->cache->forget($pageKey);

        try {
            app(SeoCacheManagerInterface::class)->invalidateByLayout('home');
        } catch (\Throwable $e) {
            SafeLog::warning('bot home cache invalidation failed', $e);
        }
    }

    public function draftChanged(string $pageKey): void
    {
        // 초안은 캐시하지 않는다(공개 경로는 게시본만 캐시). 포인터만 지워 다음 공개 요청이 게시본을 다시 확인하게 한다.
        $this->cache->forget($pageKey);
    }
}
