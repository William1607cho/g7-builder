<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;

/**
 * 초안 미리보기 화면 데이터 — 권한 판정을 통과한 요청에만 쓴다({@see \Plugins\G7\Builder\Support\DraftGate}).
 *
 * - 초안 한 줄을 다시 정제(방어)해 게시본과 같은 모양으로 만든다. `is_draft: true` 를 덧붙인다.
 * - **데이터 캐시에 넣지 않는다**(공용 캐시는 사용자와 무관한 게시본만 담는다).
 * - 초안이 없으면 게시본 화면 데이터를 준다.
 */
final class DraftPageService
{
    public function __construct(
        private readonly PageStore $store,
        private readonly PageSanitizer $sanitizer,
        private readonly PageViewBuilder $builder,
        private readonly PublishedPageService $published,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function view(string $pageKey): array
    {
        $row = $this->store->find($pageKey, PageStore::STATUS_DRAFT);

        if ($row === null) {
            return $this->published->view($pageKey) + ['is_draft' => false];
        }

        $result = $this->sanitizer->sanitize($row['config'], $pageKey);

        if (! $result->ok || $result->config === null) {
            return $this->published->view($pageKey) + ['is_draft' => false];
        }

        return $this->builder->build($result->config, 0) + ['is_draft' => true];
    }
}
