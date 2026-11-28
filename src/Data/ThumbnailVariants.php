<?php

namespace Plugins\G7\Builder\Data;

/**
 * 갤러리·웹진 블록 썸네일을 image-delivery 변환본으로 바꾼다 — 순수 함수 모음.
 * 원본: g7-home-widgets v0.5.0 src/Home/ThumbnailVariants.php(0.4.2 방식). 규칙(`applyItem`)은 그대로 복사했고,
 * 모으기·입히기는 섹션·칸 대신 빌더의 「블록 데이터 목록」(`[{type, items}]`)을 돈다.
 *
 * 조회는 응답 전체에서 한 번이다 — {@see self::urls()} 로 모든 블록의 썸네일 주소를 모아 계약을 한 번 부르고,
 * {@see self::apply()} 로 결과를 입힌다. 캐시 뒤에서 요청마다 하므로 변환본이 생기면 다음 요청부터 바로 쓰인다.
 *
 * 규칙
 * - 기본 `thumbnail` = 240 변환본(없으면 있는 것 중 가장 작은 것). `thumbnail_srcset` = 240·960 중 있는 것.
 *   960 이 없고(원본이 960 이하) 원본이 240 보다 넓은 JPEG·WebP 면 원본을 제 폭으로 후보에 더한다.
 * - 변환본이 없으면 값을 그대로 둔다 — 원본 주소, `thumbnail_srcset` 없음.
 * - 비밀글·썸네일 없는 글(`thumbnail` null)과 웹진 대체 이미지(`fallback_image`)는 건드리지 않는다.
 */
final class ThumbnailVariants
{
    /** 변환본을 입히는 블록 종류 */
    public const TYPES = ['gallery', 'webzine'];

    public const BASE_WIDTH = 240;

    public const SRCSET_WIDTHS = [240, 960];

    public const ORIGINAL_MIMES = ['image/jpeg', 'image/webp'];

    /**
     * @param  array<array-key, array<string, mixed>>  $blocks  블록 데이터(`type`·`items`)
     * @return array<int, string>
     */
    public static function urls(array $blocks): array
    {
        $urls = [];
        foreach ($blocks as $block) {
            if (! self::applies($block)) {
                continue;
            }
            foreach ($block['items'] as $item) {
                $url = self::target($item);
                if ($url !== null) {
                    $urls[$url] = true;
                }
            }
        }

        return array_keys($urls);
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $found  주소 => 계약 결과
     * @return array<array-key, array<string, mixed>>
     */
    public static function apply(array $blocks, array $found): array
    {
        foreach ($blocks as $k => $block) {
            if (! self::applies($block)) {
                continue;
            }
            foreach ($block['items'] as $i => $item) {
                $blocks[$k]['items'][$i] = self::applyItem($item, $found);
            }
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $found
     * @return array<string, mixed>
     */
    public static function applyItem(array $item, array $found): array
    {
        $item['thumbnail_srcset'] = null;
        $url = self::target($item);
        $hit = $url !== null && is_array($found[$url] ?? null) ? $found[$url] : null;
        $variants = is_array($hit['variants'] ?? null) && ! empty($hit['available']) ? $hit['variants'] : [];
        $variants = array_filter($variants, static fn ($v): bool => is_array($v) && is_string($v['url'] ?? null) && $v['url'] !== '');
        if ($variants === []) {
            return $item;
        }
        ksort($variants);

        $base = $variants[self::BASE_WIDTH] ?? reset($variants);
        $candidates = [];
        foreach (self::SRCSET_WIDTHS as $w) {
            if (isset($variants[$w])) {
                $candidates[] = $variants[$w]['url'].' '.((int) $variants[$w]['width'] ?: $w).'w';
            }
        }
        $source = is_array($hit['source'] ?? null) ? $hit['source'] : [];
        $srcWidth = (int) ($source['width'] ?? 0);
        if (! isset($variants[960]) && $srcWidth > self::BASE_WIDTH
            && in_array(strtolower((string) ($source['mime'] ?? '')), self::ORIGINAL_MIMES, true)) {
            $candidates[] = $url.' '.$srcWidth.'w';
        }

        $item['thumbnail'] = $base['url'];
        $item['thumbnail_srcset'] = count($candidates) > 1 ? implode(', ', $candidates) : null;

        return $item;
    }

    /**
     * @param  mixed  $block
     */
    private static function applies(mixed $block): bool
    {
        return is_array($block) && in_array($block['type'] ?? null, self::TYPES, true) && is_array($block['items'] ?? null);
    }

    private static function target(mixed $item): ?string
    {
        if (! is_array($item) || ! empty($item['is_secret'])) {
            return null;
        }
        $url = $item['thumbnail'] ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }
}
