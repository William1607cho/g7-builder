<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Store\PageStore;

/**
 * `page-clear` 가 지울 상태 판정 — 순수 함수(1e, 명령서 4-2 `--published-only`).
 *
 * `--published-only` 는 게시본(`published`)으로만 풀린다. `--status=draft` 와 함께 오면 거부(null)한다 — 초안·이력을 지우는
 * 길로 잘못 풀리지 않게.
 */
final class ClearTarget
{
    public static function status(mixed $status, bool $publishedOnly): ?string
    {
        $status = is_string($status) ? $status : '';

        if ($publishedOnly) {
            return $status === '' || $status === PageStore::STATUS_PUBLISHED ? PageStore::STATUS_PUBLISHED : null;
        }

        return $status === PageStore::STATUS_PUBLISHED || $status === PageStore::STATUS_DRAFT ? $status : null;
    }
}
