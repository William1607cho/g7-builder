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
     * `$before` 를 주면 같은 트랜잭션의 맨 앞에서 부른다(새 묶음 만들기) — false 면 아무것도 쓰지 않고 false.
     * 캐시 무효화는 늘 트랜잭션이 끝난 **뒤**에 한다(커밋 전 무효화는 옛 게시본으로 캐시가 다시 채워질 틈을 만든다).
     *
     * @param  array<string, mixed>  $config  정제된 구성
     * @param  (\Closure(): bool)|null  $before
     * @return int|false 게시했으면 새 판 번호, 초안만 넣었으면 0, `$before` 가 막았으면 false
     */
    public function import(string $pageKey, array $config, bool $publish, ?int $userId, ?\Closure $before = null): int|false
    {
        $revision = DB::transaction(function () use ($pageKey, $config, $publish, $userId, $before): int|false {
            if ($before !== null && $before() === false) {
                return false;
            }

            // 0.8.0: an import replaces the draft — it is based on the published revision at this moment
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
