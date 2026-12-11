<?php

namespace Plugins\G7\Builder\Store;

/**
 * Which history entries to keep — a pure function: the latest {@see PageStore::HISTORY_TOTAL} of a page, of every kind
 * together. The latest have the highest ids (the order they were put in).
 */
final class HistoryPolicy
{
    /**
     * The entries to delete.
     *
     * @param  list<int>  $ids  history ids of one page, in any order
     * @param  int  $keep  how many to keep (0 or more)
     * @return list<int> ids to delete: all but the `$keep` highest, highest first
     */
    public static function stale(array $ids, int $keep): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        rsort($ids);

        return array_slice($ids, max(0, $keep));
    }
}
