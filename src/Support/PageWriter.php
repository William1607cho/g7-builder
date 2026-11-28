<?php

namespace Plugins\G7\Builder\Support;

use Illuminate\Support\Facades\DB;
use Plugins\G7\Builder\Schema\SchemaMigrator;
use Plugins\G7\Builder\Store\PageStore;

/**
 * artisan 쓰기 경로(넣기·게시·지우기) — 저장 뒤 캐시를 무효화한다({@see Invalidator}).
 *
 * 관리자 화면 쓰기 경로는 {@see PageEditor} 다. 둘 다 정제기를 지난 구성만 저장한다.
 */
final class PageWriter
{
    public function __construct(
        private readonly PageStore $store,
        private readonly Invalidator $invalidator,
    ) {}

    /**
     * @param  array<string, mixed>  $config  정제된 구성
     * @return int 게시했으면 새 판 번호, 초안만 넣었으면 0
     */
    public function import(string $pageKey, array $config, bool $publish, ?int $userId): int
    {
        $revision = DB::transaction(function () use ($pageKey, $config, $publish, $userId): int {
            $this->store->saveDraft($pageKey, $config, SchemaMigrator::CURRENT, $userId);

            return $publish ? $this->store->publish($pageKey, $config, SchemaMigrator::CURRENT, $userId) : 0;
        });

        $publish ? $this->invalidator->published($pageKey) : $this->invalidator->draftChanged($pageKey);

        return $revision;
    }

    /**
     * @return int 지운 줄 수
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
