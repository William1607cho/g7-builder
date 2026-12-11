<?php

namespace Plugins\G7\Builder\Support;

use Illuminate\Support\Facades\DB;
use Plugins\G7\Builder\Schema\SchemaMigrator;
use Plugins\G7\Builder\Store\PageStore;

/**
 * The artisan commands' writes (import, publish, clear), with the caches cleared after them ({@see Invalidator}). The
 * admin screen writes through {@see PageEditor}. Both store sanitized layouts only.
 */
final class PageWriter
{
    public function __construct(
        private readonly PageStore $store,
        private readonly Invalidator $invalidator,
    ) {}

    /**
     * `$before` is called first in the same transaction (making a new template); when it says false nothing is written.
     * The caches are cleared **after** the transaction: before the commit a reader could fill them with the old layout
     * again.
     *
     * @param  array<string, mixed>  $config  sanitized layout
     * @param  (\Closure(): bool)|null  $before
     * @return int|false the new published revision, 0 when only the draft was written, false when `$before` refused
     */
    public function import(string $pageKey, array $config, bool $publish, ?int $userId, ?\Closure $before = null): int|false
    {
        $revision = DB::transaction(function () use ($pageKey, $config, $publish, $userId, $before): int|false {
            if ($before !== null && $before() === false) {
                return false;
            }

            // an import replaces the draft — it is based on the published revision at this moment
            $this->store->replaceDraft($pageKey, $config, SchemaMigrator::CURRENT, $userId);

            return $publish ? $this->store->publish($pageKey, $config, SchemaMigrator::CURRENT, $userId) : 0;
        });

        if ($revision === false) {
            return false;
        }

        $publish ? $this->invalidator->published($pageKey) : $this->invalidator->draftChanged($pageKey);

        return $revision;
    }

    /**
     * @return int rows deleted
     */
    public function clear(string $pageKey, string $status): int
    {
        $deleted = $this->store->clear($pageKey, $status);

        if ($status === PageStore::STATUS_PUBLISHED && $deleted > 0) {
            $this->invalidator->published($pageKey);
        } else {
            $this->invalidator->draftChanged($pageKey);
        }

        return $deleted;
    }
}
