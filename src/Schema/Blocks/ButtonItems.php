<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * Button items — the buttons block and the hero share the same field declaration, checks and screen data.
 *
 * Item fields: label (40 chars), link (checked), new tab, style (fill, outline, text only), size (small, medium,
 * large), icon (optional) and icon place (before, after).
 * Screen data: the link is checked once more (double check) and a button with an empty link or label is dropped. A new
 * tab gets `rel="noopener noreferrer"`.
 * Colours are only the template accent variable (no background) or the background contrast tone (white, black) —
 * there is no manual text colour field.
 */
final class ButtonItems
{
    public const LABEL_MAX = 40;

    private const BASE = 'gbuilder:inline-flex gbuilder:items-center gbuilder:justify-center gbuilder:gap-2 gbuilder:rounded-lg gbuilder:border gbuilder:font-semibold gbuilder:no-underline gbuilder:transition-colors';

    private const SIZE = [
        'sm' => 'gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm',
        'md' => 'gbuilder:px-4 gbuilder:py-2 gbuilder:text-base',
        'lg' => 'gbuilder:px-6 gbuilder:py-3 gbuilder:text-lg',
    ];

    private const ICON_SIZE = [
        'sm' => 'gbuilder:size-4 gbuilder:shrink-0',
        'md' => 'gbuilder:size-5 gbuilder:shrink-0',
        'lg' => 'gbuilder:size-5 gbuilder:shrink-0',
    ];

    /** style × tone ('' = no background; dark via the neutral marker variant) */
    private const STYLE = [
        '' => [
            'fill' => 'gbuilder:border-transparent gbuilder:bg-[color:var(--color-primary-700,#1d4ed8)] gbuilder:text-white gbuilder:hover:bg-[color:var(--color-primary-800,#1e40af)]',
            'outline' => 'gbuilder:border-[color:var(--color-primary-700,#1d4ed8)] gbuilder:bg-transparent gbuilder:text-[color:var(--color-primary-700,#1d4ed8)] gbuilder:hover:bg-[color:var(--color-primary-50,#eff6ff)] gbuilder:dark:border-[color:var(--color-primary-400,#60a5fa)] gbuilder:dark:text-[color:var(--color-primary-300,#93c5fd)] gbuilder:dark:hover:bg-gray-800',
            'text' => 'gbuilder:border-transparent gbuilder:bg-transparent gbuilder:text-[color:var(--color-primary-700,#1d4ed8)] gbuilder:underline-offset-4 gbuilder:hover:underline gbuilder:dark:text-[color:var(--color-primary-300,#93c5fd)]',
        ],
        Contrast::ON_DARK => [
            'fill' => 'gbuilder:border-transparent gbuilder:bg-white gbuilder:text-gray-900 gbuilder:hover:bg-gray-100',
            // hover darkens the background (lightening it would drop white text over a white photo below 4.5:1)
            'outline' => 'gbuilder:border-white gbuilder:bg-transparent gbuilder:text-white gbuilder:hover:bg-black/20',
            'text' => 'gbuilder:border-transparent gbuilder:bg-transparent gbuilder:text-white gbuilder:underline-offset-4 gbuilder:hover:underline',
        ],
        Contrast::ON_LIGHT => [
            'fill' => 'gbuilder:border-transparent gbuilder:bg-gray-900 gbuilder:text-white gbuilder:hover:bg-gray-800',
            // tone text is plain black (the colour the server tone check uses — 4.5:1 or more even on borderline backgrounds)
            'outline' => 'gbuilder:border-gray-900 gbuilder:bg-transparent gbuilder:text-black gbuilder:hover:bg-black/5',
            'text' => 'gbuilder:border-transparent gbuilder:bg-transparent gbuilder:text-black gbuilder:underline-offset-4 gbuilder:hover:underline',
        ],
    ];

    /**
     * Item field declaration.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function itemFields(): array
    {
        return [
            'label' => ['kind' => 'text', 'max' => self::LABEL_MAX, 'default' => ''],
            'href' => ['kind' => 'link', 'default' => ''],
            'new_tab' => ['kind' => 'bool', 'default' => false],
            'style' => ['kind' => 'enum', 'values' => ['fill', 'outline', 'text'], 'default' => 'fill'],
            'size' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md'],
            'icon' => ['kind' => 'icon', 'default' => ''],
            'icon_pos' => ['kind' => 'enum', 'values' => ['before', 'after'], 'default' => 'before'],
        ];
    }

    /**
     * Button list field declaration (the server and the admin screen read the same lower and upper counts).
     *
     * @return array<string, mixed>
     */
    public static function listField(int $min, int $max): array
    {
        return ['kind' => 'list', 'item' => self::itemFields(), 'min' => $min, 'max' => $max, 'default' => array_fill(0, $min, self::defaultItem())];
    }

    /**
     * One empty button with the field defaults.
     *
     * @return array<string, mixed>
     */
    public static function defaultItem(): array
    {
        $out = [];
        foreach (self::itemFields() as $name => $f) {
            $out[$name] = $f['default'];
        }

        return $out;
    }

    /**
     * Screen data — only the buttons to draw (those with a link and a label).
     *
     * @param  mixed  $items  cleaned item list
     * @param  string|null  $tone  text tone over the background ({@see Contrast}); null without a background
     * @return list<array{label: string, href: string, target: string, rel: string, cls: string, icon: string, icon_before: bool, icon_after: bool, icon_cls: string}>
     */
    public static function view(mixed $items, ?string $tone): array
    {
        $palette = self::STYLE[$tone ?? ''] ?? self::STYLE[''];
        $out = [];

        foreach (is_array($items) ? $items : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $href = LinkUrl::clean($item['href'] ?? '', LinkUrl::LINK);
            $label = is_string($item['label'] ?? null) ? $item['label'] : '';
            if ($href === '' || $label === '') {
                continue;
            }
            $style = isset($palette[$item['style'] ?? '']) ? $item['style'] : 'fill';
            $size = isset(self::SIZE[$item['size'] ?? '']) ? $item['size'] : 'md';
            $icon = is_string($item['icon'] ?? null) ? $item['icon'] : '';
            $after = ($item['icon_pos'] ?? 'before') === 'after';
            $newTab = ($item['new_tab'] ?? false) === true;

            $out[] = [
                'label' => $label,
                'href' => $href,
                'target' => $newTab ? '_blank' : '_self',
                'rel' => $newTab ? 'noopener noreferrer' : '',
                'cls' => self::BASE.' '.self::SIZE[$size].' '.$palette[$style],
                'icon' => $icon,
                'icon_before' => $icon !== '' && ! $after,
                'icon_after' => $icon !== '' && $after,
                'icon_cls' => self::ICON_SIZE[$size],
            ];
        }

        return $out;
    }
}
