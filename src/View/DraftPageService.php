<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;

/**
 * Screen data of the draft preview — only for a request that passed the check ({@see \Plugins\G7\Builder\Support\DraftGate}).
 *
 * - The draft is sanitized once more and built like the published layout, with `is_draft: true` added.
 * - It is **never put into the data cache** (the shared cache holds the published layout only).
 * - Without a draft: the published layout's screen data.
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
