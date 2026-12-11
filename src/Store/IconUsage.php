<?php

namespace Plugins\G7\Builder\Store;

use Plugins\G7\Builder\Schema\IconRef;

/**
 * Where uploaded icons are used — read only ({@see RefUsage} with the icon address collector).
 *
 * - current: a published layout, a draft or a preset slot names the icon
 * - history: only a history row names it
 * - unused: nothing names it
 * Layouts are read as stored and searched for icon addresses anywhere ({@see IconRef::collect()}).
 */
final class IconUsage
{
    public const CURRENT = RefUsage::CURRENT;

    public const HISTORY = RefUsage::HISTORY;

    public const UNUSED = RefUsage::UNUSED;

    /**
     * @param  list<string>  $names
     * @param  array{current: list<mixed>, history: list<mixed>}|null  $layouts  {@see RefUsage::layouts()} read before (default: read now)
     * @return array<string, string> name => current · history · unused
     */
    public function of(array $names, ?array $layouts = null): array
    {
        return (new RefUsage)->of($names, IconRef::collect(...), $layouts);
    }
}
