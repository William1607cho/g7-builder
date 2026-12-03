<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageKeys;

/**
 * 공개 경로의 화면 데이터 — 게시본만 돌려준다.
 *
 * 공개 API 와 봇 컨텍스트 필터가 함께 쓴다. 캐시가 있으면 DB 를 읽지 않는다. 캐시가 없을 때만
 * 게시본 한 줄(`status = published`)을 읽어 다시 정제(방어)하고 화면 데이터를 만든다.
 */
final class PublishedPageService
{
    public function __construct(
        private readonly PageStore $store,
        private readonly PageCache $cache,
        private readonly PageSanitizer $sanitizer,
        private readonly PageViewBuilder $builder,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function view(string $pageKey): array
    {
        $pointer = $this->cache->pointer($pageKey);

        if ($pointer === 0) {
            return PageViewBuilder::empty();
        }

        if ($pointer !== null) {
            $cached = $this->cache->data($pageKey, $pointer);

            if ($cached !== null) {
                return $cached;
            }
        }

        $row = $this->store->find($pageKey, PageStore::STATUS_PUBLISHED);

        if ($row === null) {
            $this->cache->put($pageKey, 0, PageViewBuilder::empty());

            return PageViewBuilder::empty();
        }

        $result = $this->sanitizer->sanitize($row['config'], $pageKey);
        $view = $result->ok && $result->config !== null
            ? $this->builder->build($result->config, $row['revision'], PageKeys::isEmbed($pageKey))
            : PageViewBuilder::empty();

        $this->cache->put($pageKey, $result->ok ? $row['revision'] : 0, $view);

        return $view;
    }
}
