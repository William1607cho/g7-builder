<?php

namespace Plugins\G7\Builder\Support;

/**
 * 0.8.0 step 3: edit mode of the admin edit view — "direct" (save straight into the published layout) or
 * "draft" (save the draft, publish later). The address value is user input: only the two exact strings count;
 * anything else is the default — draft edit when a saved draft exists, direct edit otherwise.
 * The admin layout applies the same rule to the address (`_computed.gbMode`).
 */
final class EditMode
{
    public const DIRECT = 'direct';

    public const DRAFT = 'draft';

    public static function resolve(mixed $requested, bool $hasDraft): string
    {
        if ($requested === self::DIRECT || $requested === self::DRAFT) {
            return $requested;
        }

        return $hasDraft ? self::DRAFT : self::DIRECT;
    }
}
