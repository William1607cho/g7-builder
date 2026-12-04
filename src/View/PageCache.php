<?php

namespace Plugins\G7\Builder\View;

use Illuminate\Support\Facades\Cache;

/**
 * 화면 데이터 캐시 — 페이지 키 + 게시 판 번호.
 *
 * - 포인터 `gbuilder:page:<페이지>:current` → 지금 게시 판 번호(게시본이 없으면 0)
 * - 데이터 `gbuilder:page:<페이지>:w4:rev:<판>` → 그 판의 화면 데이터(`w4` = 화면 데이터 모양 표식, 0.9.0 폭 체계)
 *
 * 게시·넣기·지우기 때 포인터를 지운다({@see forget()}). 판 번호는 늘 커지므로 옛 판의 데이터 키는 다시 읽히지 않고 TTL 로 사라진다.
 * 담는 것은 사용자와 무관한 게시본 화면 데이터뿐이다.
 */
final class PageCache
{
    public const TTL_SECONDS = 86400;

    /**
     * Screen data shape marker in the data key — bump it when the same layout draws differently.
     * w2: the 0.9.0 widths; w3: full-width sections without inner width classes, with the block gutter;
     * w4: image captions in full-width sections keep the gutter; w5: the "hide the title of linked pages" section mark.
     */
    public const VIEW_SCHEME = 'w5';

    /**
     * @return int|null 포인터(없으면 null)
     */
    public function pointer(string $pageKey): ?int
    {
        $value = Cache::get($this->pointerKey($pageKey));

        return is_int($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function data(string $pageKey, int $revision): ?array
    {
        $value = Cache::get($this->dataKey($pageKey, $revision));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $view
     */
    public function put(string $pageKey, int $revision, array $view): void
    {
        if ($revision > 0) {
            Cache::put($this->dataKey($pageKey, $revision), $view, self::TTL_SECONDS);
        }

        Cache::put($this->pointerKey($pageKey), $revision, self::TTL_SECONDS);
    }

    public function forget(string $pageKey): void
    {
        Cache::forget($this->pointerKey($pageKey));
    }

    public function pointerKey(string $pageKey): string
    {
        return 'gbuilder:page:'.$pageKey.':current';
    }

    public function dataKey(string $pageKey, int $revision): string
    {
        // the width scheme marker — screen data cached by an older version under the same revision is not reused
        return 'gbuilder:page:'.$pageKey.':'.self::VIEW_SCHEME.':rev:'.$revision;
    }
}
