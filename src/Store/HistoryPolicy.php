<?php

namespace Plugins\G7\Builder\Store;

/**
 * 이력 보관 규칙 — 순수 함수(DB 없음).
 *
 * 페이지마다 최근 {@see PageStore::HISTORY_TOTAL}개만 남긴다(종류와 관계없이 합). 「최근」은 id 가 큰 쪽이다(넣은 순서).
 */
final class HistoryPolicy
{
    /**
     * 지울 이력 id 목록을 고른다.
     *
     * @param  list<int>  $ids  한 페이지의 이력 id(순서 무관)
     * @param  int  $keep  남길 개수(0 이상)
     * @return list<int> 지울 id(큰 것부터 keep 개를 뺀 나머지, 큰 순)
     */
    public static function stale(array $ids, int $keep): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        rsort($ids);

        return array_slice($ids, max(0, $keep));
    }
}
