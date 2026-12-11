<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageKeys;

/**
 * Screen data of the public path — published layouts only.
 *
 * Shared by the public API and the bot context filter. With a cached value the DB is not read. Only without one is the
 * published row (`status = published`) read, sanitized again (defensive) and drawn into screen data.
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

        // read before the database: a publish in between keeps its pointer
        $epoch = $this->cache->epoch($pageKey);
        $row = $this->store->find($pageKey, PageStore::STATUS_PUBLISHED);

        if ($row === null) {
            $this->cache->putIfCurrent($pageKey, $epoch, 0, PageViewBuilder::empty());

            return PageViewBuilder::empty();
        }

        $result = $this->sanitizer->sanitize($row['config'], $pageKey);
        $view = $result->ok && $result->config !== null
            ? $this->builder->build($result->config, $row['revision'], PageKeys::isEmbed($pageKey))
            : PageViewBuilder::empty();

        $this->cache->putIfCurrent($pageKey, $epoch, $result->ok ? $row['revision'] : 0, $view);

        return $view;
    }
}
