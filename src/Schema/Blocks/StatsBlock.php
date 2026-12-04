<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * `stats` — number highlights: 1–6 items, each a whole number (0–999,999,999), a prefix and suffix (8 characters each,
 * e.g. "+" and "%"), a label (80) and an optional icon. Laid out like the feature grid ({@see GridBlock}): columns
 * follow the block's own width, card or flat look, flat items take the section background tone.
 *
 * The number is written out by the server with thousands separators and is always in the page — screen readers, bots and
 * visitors who ask for reduced motion read it as is. With "animate" on, a decorative layer on top counts up from 0 once
 * when the page loads (CSS only: a registered integer property and a counter, see `resources/css/main.css`); it is
 * hidden from assistive technology and the real number shows when it ends.
 * An item whose number is 0 with no prefix, suffix or label is not drawn.
 */
final class StatsBlock implements BlockType
{
    public const MIN = 1;

    public const MAX = 6;

    public const VALUE_MAX = 999999999;

    private const COLS = [
        '2' => 'gbuilder:grid-cols-1 gbuilder:@xs:grid-cols-2',
        '3' => 'gbuilder:grid-cols-1 gbuilder:@xs:grid-cols-2 gbuilder:@xl:grid-cols-3',
        '4' => 'gbuilder:grid-cols-1 gbuilder:@xs:grid-cols-2 gbuilder:@xl:grid-cols-3 gbuilder:@3xl:grid-cols-4',
    ];

    private const COLS_MOBILE = ['1' => 'gbuilder:grid-cols-1', '2' => 'gbuilder:grid-cols-2'];

    private const ITEM = 'gbuilder:flex gbuilder:min-w-0 gbuilder:flex-col gbuilder:items-center gbuilder:gap-2 gbuilder:text-center';

    private const CARD = 'gbuilder:rounded-xl gbuilder:border gbuilder:border-gray-100 gbuilder:bg-white gbuilder:p-5 gbuilder:shadow-sm gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    /** [number, label, icon] letter tone — '' = no background (or a card) */
    private const TONE = [
        '' => [
            'gbuilder:text-[color:var(--color-primary-700,#1d4ed8)] gbuilder:dark:text-[color:var(--color-primary-400,#60a5fa)]',
            'gbuilder:text-gray-600 gbuilder:dark:text-gray-300',
            'gbuilder:text-[color:var(--color-primary-600,#2563eb)] gbuilder:dark:text-[color:var(--color-primary-400,#60a5fa)]',
        ],
        Contrast::ON_DARK => ['gbuilder:text-white', 'gbuilder:text-white', 'gbuilder:text-white'],
        Contrast::ON_LIGHT => ['gbuilder:text-black', 'gbuilder:text-black', 'gbuilder:text-black'],
    ];

    public function type(): string
    {
        return 'stats';
    }

    public function fields(): array
    {
        $item = [
            'value' => ['kind' => 'int', 'min' => 0, 'max' => self::VALUE_MAX, 'default' => 0],
            'prefix' => ['kind' => 'text', 'max' => 8, 'default' => ''],
            'suffix' => ['kind' => 'text', 'max' => 8, 'default' => ''],
            'label' => ['kind' => 'text', 'max' => 80, 'default' => ''],
            'icon' => ['kind' => 'icon', 'default' => ''],
        ];

        return [
            'items' => ['kind' => 'list', 'item' => $item, 'min' => self::MIN, 'max' => self::MAX,
                'default' => array_fill(0, 3, ['value' => 0, 'prefix' => '', 'suffix' => '', 'label' => '', 'icon' => ''])],
            'cols' => ['kind' => 'enum', 'values' => array_map('strval', array_keys(self::COLS)), 'default' => '3'],
            'cols_mobile' => ['kind' => 'enum', 'values' => array_map('strval', array_keys(self::COLS_MOBILE)), 'default' => '2'],
            'style' => ['kind' => 'enum', 'values' => ['flat', 'card'], 'default' => 'flat'],
            'animate' => ['kind' => 'bool', 'default' => true, 'note' => 'stats_animate_note'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $card = ($props['style'] ?? 'flat') === 'card';
        [$valueTone, $labelTone, $iconTone] = self::TONE[$card ? '' : ($tone ?? '')] ?? self::TONE[''];
        $anim = ($props['animate'] ?? true) === true;
        $items = [];

        foreach (is_array($props['items'] ?? null) ? $props['items'] : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $value = is_int($item['value'] ?? null) && $item['value'] >= 0 && $item['value'] <= self::VALUE_MAX ? $item['value'] : 0;
            $prefix = is_string($item['prefix'] ?? null) ? $item['prefix'] : '';
            $suffix = is_string($item['suffix'] ?? null) ? $item['suffix'] : '';
            $label = is_string($item['label'] ?? null) ? $item['label'] : '';
            if ($value === 0 && $prefix === '' && $suffix === '' && $label === '') {
                continue;
            }
            $icon = is_string($item['icon'] ?? null) ? $item['icon'] : '';
            $items[] = [
                'num' => number_format($value), 'n' => (string) $value,
                'prefix' => $prefix, 'has_prefix' => $prefix !== '',
                'suffix' => $suffix, 'has_suffix' => $suffix !== '',
                'label' => $label, 'has_label' => $label !== '',
                'icon' => $icon, 'has_icon' => $icon !== '',
            ];
        }

        // when some items have an icon, the others keep an empty space of the same size so the numbers line up
        $anyIcon = in_array(true, array_column($items, 'has_icon'), true);
        foreach ($items as $i => $it) {
            $items[$i]['icon_space'] = $anyIcon && ! $it['has_icon'];
        }

        $cols = self::COLS[(string) ($props['cols'] ?? '')] ?? self::COLS['3'];
        $colsMobile = self::COLS_MOBILE[(string) ($props['cols_mobile'] ?? '')] ?? self::COLS_MOBILE['2'];

        return [
            'wrap_class' => 'gbuilder:w-full gbuilder:@container',
            'has_items' => $items !== [],
            'items' => $items,
            'grid_class' => 'gbuilder:grid gbuilder:gap-6 '.$cols,
            'grid_mobile_class' => 'gbuilder:grid gbuilder:gap-4 '.$colsMobile,
            'is_card' => $card,
            'card_class' => self::ITEM.($card ? ' '.self::CARD : ''),
            'icon_class' => 'gbuilder:size-7 gbuilder:shrink-0 '.$iconTone,
            'icon_space_class' => 'gbuilder:size-7 gbuilder:shrink-0',
            'value_class' => 'gbuilder:m-0 gbuilder:text-4xl gbuilder:font-bold gbuilder:leading-none gbuilder:tabular-nums '.$valueTone,
            'num_class' => 'gbuilder:relative gbuilder:inline-block',
            'real_class' => $anim ? 'gbuilder-stat-real' : '',
            'deco_class' => 'gbuilder-stat-deco gbuilder:absolute gbuilder:inset-y-0 gbuilder:right-0',
            'has_anim' => $anim,
            'label_class' => 'gbuilder:m-0 gbuilder:text-sm gbuilder:leading-snug '.$labelTone,
        ];
    }
}
