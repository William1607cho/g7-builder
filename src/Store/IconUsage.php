<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;
use Plugins\G7\Builder\Schema\IconRef;

/**
 * Where uploaded icons are used — read only.
 *
 * - current: a published layout, a draft or a preset slot names the icon (`builder_pages`, status draft · published · preset)
 * - history: only a history row names it (`builder_page_history`)
 * - unused: nothing names it
 * Layouts are read as stored and searched for icon addresses anywhere ({@see IconRef::collect()}).
 */
final class IconUsage
{
    public const CURRENT = 'current';

    public const HISTORY = 'history';

    public const UNUSED = 'unused';

    private const PAGES = 'builder_pages';

    private const LIVE_STATUSES = ['draft', 'published', 'preset'];

    /**
     * @param  list<string>  $names
     * @return array<string, string> name => current · history · unused
     */
    public function of(array $names): array
    {
        $current = $this->collect(DB::table(self::PAGES)->whereIn('status', self::LIVE_STATUSES)->pluck('config')->all());
        $history = $this->collect(DB::table(PageHistory::TABLE)->pluck('config')->all());
        $out = [];

        foreach ($names as $name) {
            $out[$name] = isset($current[$name]) ? self::CURRENT : (isset($history[$name]) ? self::HISTORY : self::UNUSED);
        }

        return $out;
    }

    /**
     * @param  list<mixed>  $configs  stored layout JSON strings
     * @return array<string, true>
     */
    private function collect(array $configs): array
    {
        $found = [];
        foreach ($configs as $json) {
            $config = is_string($json) ? json_decode($json, true) : null;
            foreach (IconRef::collect($config) as $name) {
                $found[$name] = true;
            }
        }

        return $found;
    }
}
