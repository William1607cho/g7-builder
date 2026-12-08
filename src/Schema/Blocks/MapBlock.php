<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\MapEmbed;

/**
 * `map` — one Google map.
 *
 * - Map code: the "embed a map" iframe from Google Maps, or its address ({@see MapEmbed}). Only the address put
 *   together again from the checked part is stored; the pasted code is not. A code that is not taken draws nothing.
 * - The frame is made by the page script with `loading="lazy"`: it is fetched when the map comes near the screen.
 * - Height in pixels ({@see HEIGHT_MIN}–{@see HEIGHT_MAX}, default {@see HEIGHT_DEFAULT}); the width is the column's.
 *   On a full-width section the map spans the window with square corners, like an image.
 * - Title: the name of the frame (empty: a default from the language file).
 * - Bots get a link to the map and the caption — no frame.
 */
final class MapBlock implements BlockType
{
    public const TEXT_MAX = 120;

    public const TITLE_MAX = 100;

    public const HEIGHT_MIN = 200;

    public const HEIGHT_MAX = 800;

    public const HEIGHT_DEFAULT = 400;

    private const RADIUS = [
        'none' => 'gbuilder:rounded-none',
        'sm' => 'gbuilder:rounded',
        'md' => 'gbuilder:rounded-lg',
        'lg' => 'gbuilder:rounded-2xl',
    ];

    private const CAPTION = [
        Contrast::ON_DARK => 'gbuilder:text-gray-200',
        Contrast::ON_LIGHT => 'gbuilder:text-gray-700',
        '' => 'gbuilder:text-gray-600 gbuilder:dark:text-gray-300',
    ];

    public function type(): string
    {
        return 'map';
    }

    public function fields(): array
    {
        return [
            'code' => ['kind' => 'map_code', 'default' => ''],
            'height' => ['kind' => 'int', 'min' => self::HEIGHT_MIN, 'max' => self::HEIGHT_MAX, 'default' => self::HEIGHT_DEFAULT],
            'radius' => ['kind' => 'enum', 'values' => array_keys(self::RADIUS), 'default' => 'md'],
            'title' => ['kind' => 'text', 'max' => self::TITLE_MAX, 'default' => ''],
            'caption' => ['kind' => 'text', 'max' => self::TEXT_MAX, 'default' => ''],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $str = static fn (string $k): string => is_string($props[$k] ?? null) ? $props[$k] : '';
        // read again on the way out: what reaches the page is the address put together here
        $src = MapEmbed::clean($props['code'] ?? null);
        if ($src === '') {
            return ['wrap_class' => 'gbuilder:w-full', 'has_map' => false];
        }
        $height = is_int($props['height'] ?? null) && $props['height'] >= self::HEIGHT_MIN && $props['height'] <= self::HEIGHT_MAX ? $props['height'] : self::HEIGHT_DEFAULT;

        return [
            'wrap_class' => 'gbuilder:w-full',
            'has_map' => true,
            'src' => $src,
            'frame_title' => $str('title'),
            // the words of the link a bot gets: the title, or the service's own name (the same in every language)
            'link_text' => $str('title') !== '' ? $str('title') : 'Google Maps',
            'height_px' => $height.'px',
            // `card_class`: the outer corners turn square on a full-width section
            'card_class' => 'gbuilder:relative gbuilder:block gbuilder:w-full gbuilder:overflow-hidden gbuilder:bg-gray-100 gbuilder:dark:bg-gray-800 gbuilder:h-[var(--gbuilder-map-h,400px)] '.(self::RADIUS[$str('radius')] ?? self::RADIUS['md']),
            'player_class' => 'gbuilder:absolute gbuilder:inset-0 gbuilder:size-full gbuilder:border-0',
            'link_class' => 'gbuilder:flex gbuilder:size-full gbuilder:items-center gbuilder:justify-center gbuilder:p-3 gbuilder:text-sm gbuilder:underline',
            'caption' => $str('caption'), 'has_caption' => $str('caption') !== '',
            'caption_class' => 'gbuilder:m-0 gbuilder:mt-2 gbuilder:text-center gbuilder:text-sm '.(self::CAPTION[$tone ?? ''] ?? self::CAPTION['']),
        ];
    }
}
