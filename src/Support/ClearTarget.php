<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Store\PageStore;

/**
 * Which status `page-clear` deletes — pure functions (`--published-only`).
 *
 * `--published-only` resolves only to the published layout (`published`). Together with `--status=draft` it is
 * refused (null), so it can never turn into a way of deleting the draft or history.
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
