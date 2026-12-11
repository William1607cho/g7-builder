<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Store\PageHistory;
use Throwable;

/**
 * The history list as the admin screen shows it — the editor's display name, times in the site's time zone.
 *
 * - Editor: the name only, from the core's display name resolver (`App\DisplayName\DisplayNameResolver::resolveMany`); the
 *   users are read with the columns of `User::displayColumns()`, and no other field (an email address, say) goes into
 *   the answer. A user who is gone, or a name that cannot be worked out, is null ("Unknown" on the screen). A layout
 *   put in by artisan has no editor.
 * - Times: the stored value (the app's time zone) through the core's `TimezoneHelper::toSiteDateTimeString`.
 *
 * {@see self::format()} is a pure function, {@see self::present()} asks the core.
 */
final class HistoryPresenter
{
    /**
     * @param  list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null}>  $rows
     * @param  array<int|string, string|null>  $names  user id => display name
     * @param  callable(string|null): (string|null)  $toSite  stored time → text in the site's time zone
     * @return list<array{id: int, revision: int, updated_by: int|null, updated_by_name: string|null, published_at: string|null, archived_at: string|null}>
     */
    public static function format(array $rows, array $names, callable $toSite): array
    {
        $out = [];

        foreach ($rows as $row) {
            $by = $row['updated_by'] ?? null;
            $name = $by !== null ? ($names[$by] ?? null) : null;
            // every kind but `publish` is a backup; an unknown kind reads as `publish` (the store's own reading)
            $kind = PageHistory::kindOf($row['kind'] ?? null);
            $out[] = [
                'id' => (int) $row['id'],
                'revision' => (int) $row['revision'],
                'updated_by' => $by,
                'updated_by_name' => is_string($name) && $name !== '' ? $name : null,
                'published_at' => $toSite($row['published_at'] ?? null),
                'archived_at' => $toSite($row['archived_at'] ?? null),
                'kind' => $kind,
                'is_backup' => $kind !== 'publish',
                'preset' => $kind !== 'publish' && is_string($row['preset'] ?? null) ? $row['preset'] : null,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null}>  $rows
     * @return list<array<string, mixed>>
     */
    public function present(array $rows): array
    {
        return self::format($rows, $this->names($rows), fn (?string $at): ?string => $this->toSite($at));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<int|string, string|null>
     */
    private function names(array $rows): array
    {
        $ids = array_values(array_unique(array_filter(array_column($rows, 'updated_by'), static fn ($v): bool => is_int($v))));

        if ($ids === []) {
            return [];
        }

        try {
            $user = 'App\\Models\\User';
            $users = $user::query()->whereIn('id', $ids)->get(explode(',', $user::displayColumns()));

            return app('App\\DisplayName\\DisplayNameResolver')->resolveMany($users);
        } catch (Throwable $e) {
            SafeLog::error('history display names failed', $e);

            return [];
        }
    }

    /** A stored time as text in the site's time zone (the template list's last publish time) */
    public function siteTime(?string $at): ?string
    {
        return $this->toSite($at);
    }

    private function toSite(?string $at): ?string
    {
        if ($at === null || $at === '') {
            return null;
        }

        try {
            $carbon = \Illuminate\Support\Carbon::parse($at, (string) config('app.timezone', 'UTC'));

            return \App\Helpers\TimezoneHelper::toSiteDateTimeString($carbon);
        } catch (Throwable) {
            return $at;
        }
    }
}
