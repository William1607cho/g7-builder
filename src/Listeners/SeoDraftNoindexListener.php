<?php

namespace Plugins\G7\Builder\Listeners;

use App\Contracts\Extension\HookListenerInterface;

/**
 * 봇 홈 요청에 `draft` 쿼리가 있으면 noindex 를 붙인다 — `core.seo.filter_view_data` 필터.
 *
 * 봇은 비회원이라 늘 게시본을 받는다. 그래도 `/?draft=…` 주소가 색인되면 같은 내용의 중복 주소가 생기므로
 * 그 주소만 `robots: noindex, nofollow` 로 표시한다(1125 조사 B3). 봇 캐시 키는 쿼리를 포함하므로 `/` 의 캐시에는 섞이지 않는다.
 *
 * 1d-2(명령서 4-5): `preset` 쿼리가 있어도 같은 방식으로 붙인다(값이 허용 목록 밖이어도 — 게시본과 같은 내용의 중복 주소다).
 * 사람 화면(SPA 셸)에는 붙이지 못한다 — 이 필터는 코어 봇 렌더(`SeoRenderer`)에서만 발행된다(REPORT 6절).
 */
class SeoDraftNoindexListener implements HookListenerInterface
{
    public const TAG = '<meta name="robots" content="noindex, nofollow">';

    public static function getSubscribedHooks(): array
    {
        return [
            'core.seo.filter_view_data' => [
                'method' => 'noindex',
                'type' => 'filter',
                'priority' => 30,
            ],
        ];
    }

    public function handle(...$args): void {}

    /**
     * @param  array<string, mixed>  $viewData  봇 HTML 블레이드 변수
     * @param  array<string, mixed>  $meta  layoutName 등
     * @return array<string, mixed>
     */
    public function noindex(array $viewData, array $meta = []): array
    {
        return self::apply($viewData, $meta, request()->query->has('draft') || request()->query->has('preset'));
    }

    /**
     * 순수 판정(단위 테스트용).
     *
     * @param  array<string, mixed>  $viewData
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function apply(array $viewData, array $meta, bool $hasDraftQuery): array
    {
        if (! $hasDraftQuery || ($meta['layoutName'] ?? null) !== 'home') {
            return $viewData;
        }

        $extra = is_string($viewData['extraHeadTags'] ?? null) ? $viewData['extraHeadTags'] : '';

        if (! str_contains($extra, self::TAG)) {
            $viewData['extraHeadTags'] = $extra.self::TAG."\n";
        }

        return $viewData;
    }
}
