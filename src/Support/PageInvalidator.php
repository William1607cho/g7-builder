<?php

namespace Plugins\G7\Builder\Support;

use App\Seo\Contracts\SeoCacheManagerInterface;
use Plugins\G7\Builder\View\PageCache;

/**
 * 캐시 무효화 — 데이터 캐시 포인터와 봇 홈 캐시(`invalidateByLayout('home')`, 페이지 모듈 `SeoPageCacheListener` 방식).
 *
 * 2a: 봇 홈 캐시는 홈 게시본이 바뀔 때만 비운다(묶음은 홈에 그려지지 않는다).
 * 2b: 묶음 게시본이 바뀌면(게시·게시본 지우기) 묶음이 들어갈 일반 페이지 봇 캐시를 비운다({@see PageShowCache} — 커밋 뒤).
 */
final class PageInvalidator implements Invalidator
{
    public function __construct(private readonly PageCache $cache) {}

    public function published(string $pageKey): void
    {
        $this->cache->forget($pageKey);

        if (PageKeys::isEmbed($pageKey)) {
            PageShowCache::invalidate();

            return;
        }

        if (! PageKeys::isHome($pageKey)) {
            return;
        }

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
