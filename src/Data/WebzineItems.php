<?php

namespace Plugins\G7\Builder\Data;

/**
 * 웹진 블록 항목에 애드온 카드 값(요약·썸네일)을 입힌다 — 순수 함수 모음.
 * 원본: g7-home-widgets v0.5.0 src/Home/WebzineItems.php(복사·이름공간만 바꿈).
 *
 * 비밀글은 애드온 결과와 무관하게 요약·썸네일·대체 이미지를 비운다 — 화면은 항상 자물쇠.
 * 썸네일이 없는 일반 글은 애드온 설정의 대체 이미지가 있으면 그것, 없으면 null(화면이 대체 틀을 그린다).
 */
final class WebzineItems
{
    /**
     * 애드온에 넘길 입력(공개 계약 입력 키만).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array{id: int, is_secret: bool, status: string, deleted_at: null, thumbnail: ?string}>
     */
    public static function contractInput(array $items): array
    {
        return array_map(static fn (array $item): array => [
            'id' => (int) ($item['id'] ?? 0),
            'is_secret' => ! empty($item['is_secret']),
            'status' => 'published',
            'deleted_at' => null,
            'thumbnail' => ! empty($item['is_secret']) ? null : self::str($item['thumbnail'] ?? null),
        ], $items);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, mixed>  $cards  id => 애드온 카드 값
     * @return array<int, array<string, mixed>>
     */
    public static function apply(array $items, array $cards): array
    {
        foreach ($items as $i => $item) {
            $card = $cards[(int) ($item['id'] ?? 0)] ?? null;
            $card = is_array($card) ? $card : [];
            $summary = null;
            $thumbnail = null;
            $fallback = null;
            if (empty($item['is_secret'])) {
                $summary = self::str($card['summary'] ?? null);
                $thumbnail = array_key_exists('thumbnail', $card) ? self::str($card['thumbnail']) : self::str($item['thumbnail'] ?? null);
                $fallback = $thumbnail === null ? self::str($card['fallback_image'] ?? null) : null;
            }
            $items[$i]['summary'] = $summary;
            $items[$i]['thumbnail'] = $thumbnail;
            $items[$i]['has_thumbnail'] = $thumbnail !== null;
            $items[$i]['fallback_image'] = $fallback;
        }

        return $items;
    }

    private static function str(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
