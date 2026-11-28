<?php

namespace Plugins\G7\Builder\Support;

use Throwable;

/**
 * 게시 이력 목록 표시값(1c, 관리자 다듬기) — 수정자 표시 이름·사이트 시간대 시각.
 *
 * - 수정자: 코어 표시 이름 계산기(`App\DisplayName\DisplayNameResolver::resolveMany`, 영역 core:site)로 이름만 싣는다.
 *   회원은 `User::displayColumns()` 열로 읽는다(코어 권장 방식). 이메일 등 다른 칸은 응답에 싣지 않는다.
 *   없는 회원·이름 계산 실패는 null(화면 「알 수 없음」). artisan 으로 넣은 판은 수정자가 없다.
 * - 시각: 저장 값(앱 시간대)을 코어 `TimezoneHelper::toSiteDateTimeString`(사이트 기본 시간대, `Y-m-d H:i:s`)으로 바꾼다.
 *
 * {@see self::format()} 은 순수 함수(시험용), {@see self::present()} 가 코어를 부른다.
 */
final class HistoryPresenter
{
    /**
     * @param  list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null}>  $rows
     * @param  array<int|string, string|null>  $names  회원 id => 표시 이름
     * @param  callable(string|null): (string|null)  $toSite  저장 시각 → 사이트 시간대 문자열
     * @return list<array{id: int, revision: int, updated_by: int|null, updated_by_name: string|null, published_at: string|null, archived_at: string|null}>
     */
    public static function format(array $rows, array $names, callable $toSite): array
    {
        $out = [];

        foreach ($rows as $row) {
            $by = $row['updated_by'] ?? null;
            $name = $by !== null ? ($names[$by] ?? null) : null;
            // 1e: 「가져오기 전 백업」(import_backup)도 백업 줄이다. 모르는 종류는 게시 이력.
            $kind = in_array($row['kind'] ?? null, ['preset_backup', 'import_backup'], true) ? $row['kind'] : 'publish';
            $out[] = [
                'id' => (int) $row['id'],
                'revision' => (int) $row['revision'],
                'updated_by' => $by,
                'updated_by_name' => is_string($name) && $name !== '' ? $name : null,
                'published_at' => $toSite($row['published_at'] ?? null),
                'archived_at' => $toSite($row['archived_at'] ?? null),
                // 1d-2: 「프리셋 적용 전 백업」 구분(목록에 따로 보인다)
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

    /** 2a: 저장 시각 → 사이트 시간대 문자열(묶음 목록의 마지막 게시 시각) */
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
