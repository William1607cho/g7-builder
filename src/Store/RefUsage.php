<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;

/**
 * Where uploaded files are used — read only, for any kind of reference found in stored layouts.
 *
 * - current: a published layout, a draft or a preset slot names the file (`builder_pages`, status draft · published · preset)
 * - history: only a history row names it (`builder_page_history`)
 * - unused: nothing names it
 * Layouts are read as stored and searched with the collector given (a pure function: layout → names).
 */
final class RefUsage
{
    public const CURRENT = 'current';

    public const HISTORY = 'history';

    public const UNUSED = 'unused';

    private const PAGES = 'builder_pages';

    private const LIVE_STATUSES = ['draft', 'published', 'preset'];

    /**
     * @param  list<string>  $names
     * @param  callable(mixed): list<string>  $collect  names found in one decoded layout
     * @return array<string, string> name => current · history · unused
     */
    public function of(array $names, callable $collect): array
    {
        $current = self::found(DB::table(self::PAGES)->whereIn('status', self::LIVE_STATUSES)->pluck('config')->all(), $collect);
        $history = self::found(DB::table(PageHistory::TABLE)->pluck('config')->all(), $collect);

        return self::classify($names, $current, $history);
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, true>  $current
     * @param  array<string, true>  $history
     * @return array<string, string>
     */
    public static function classify(array $names, array $current, array $history): array
    {
        $out = [];
        foreach ($names as $name) {
            $out[$name] = isset($current[$name]) ? self::CURRENT : (isset($history[$name]) ? self::HISTORY : self::UNUSED);
        }

        return $out;
    }

    /**
     * @param  list<mixed>  $configs  stored layout JSON strings
     * @param  callable(mixed): list<string>  $collect
     * @return array<string, true>
     */
    public static function found(array $configs, callable $collect): array
    {
        $found = [];
        foreach ($configs as $json) {
            $config = is_string($json) ? json_decode($json, true) : null;
            foreach ($collect($config) as $name) {
                $found[$name] = true;
            }
        }

        return $found;
    }
}
