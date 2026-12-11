<?php

namespace Plugins\G7\Builder\Data;

/**
 * Puts the addon's card values (summary, thumbnail) into webzine block items — pure functions.
 * Taken from the g7-home-widgets v0.5.0 webzine item helpers (copied; only the namespace changed).
 *
 * Secret posts get an empty summary, thumbnail and stand-in image whatever the addon says — always a lock on screen.
 * An ordinary post without a thumbnail gets the addon's stand-in image when one is set, else null (the screen draws a
 * stand-in frame).
 */
final class WebzineItems
{
    /**
     * Input handed to the addon (public contract input keys only).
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
     * @param  array<int, mixed>  $cards  id => addon card values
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
