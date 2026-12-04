<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * `social` — social links: 1–12 items, each a name (40), a link (https or mailto only, {@see LinkUrl::SOCIAL}), an
 * uploaded icon ({@see IconRef}) or one of the bundled icons, and "new window" (on by default — `rel="noopener noreferrer"`).
 *
 * - No brand logos are bundled. The picture is the uploaded icon when there is one, else the bundled icon, else the
 *   item shows its name as text. Every link is named by the item name (`aria-label`); an uploaded icon's `alt` is the
 *   name too, and a bundled icon (drawn by script) carries the name as hidden text for pages without scripts.
 * - Block fields: size (small · medium · large), border (circle · square · none), alignment. Colours are neutral, or the
 *   section background tone on a coloured section.
 * Items without a name or a valid link are not drawn (the link is checked again here).
 */
final class SocialBlock implements BlockType
{
    public const MIN = 1;

    public const MAX = 12;

    private const SIZE = ['sm' => 'gbuilder:size-8', 'md' => 'gbuilder:size-10', 'lg' => 'gbuilder:size-12'];

    private const HEIGHT = ['sm' => 'gbuilder:h-8 gbuilder:px-3 gbuilder:text-xs', 'md' => 'gbuilder:h-10 gbuilder:px-4 gbuilder:text-sm', 'lg' => 'gbuilder:h-12 gbuilder:px-5 gbuilder:text-base'];

    private const GLYPH = ['sm' => 'gbuilder:size-4', 'md' => 'gbuilder:size-5', 'lg' => 'gbuilder:size-6'];

    private const SHAPE = [
        'circle' => 'gbuilder:rounded-full',
        'square' => 'gbuilder:rounded-md',
        'none' => '',
    ];

    private const ALIGN = ['left' => 'gbuilder:justify-start', 'center' => 'gbuilder:justify-center', 'right' => 'gbuilder:justify-end'];

    /** link colours — '' = no background */
    private const TONE = [
        '' => 'gbuilder:bg-white gbuilder:text-gray-800 gbuilder:hover:bg-gray-100 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100 gbuilder:dark:hover:bg-gray-700',
        Contrast::ON_DARK => 'gbuilder:bg-transparent gbuilder:text-white gbuilder:hover:bg-black/20',
        Contrast::ON_LIGHT => 'gbuilder:bg-transparent gbuilder:text-black gbuilder:hover:bg-black/5',
    ];

    /** border colours, only for the circle and square borders */
    private const BORDER = [
        '' => 'gbuilder:border gbuilder:border-gray-300 gbuilder:dark:border-gray-600',
        Contrast::ON_DARK => 'gbuilder:border gbuilder:border-white',
        Contrast::ON_LIGHT => 'gbuilder:border gbuilder:border-gray-900',
    ];

    private const LINK = 'gbuilder:inline-flex gbuilder:shrink-0 gbuilder:items-center gbuilder:justify-center gbuilder:overflow-hidden gbuilder:font-semibold gbuilder:no-underline gbuilder:transition-colors gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-[color:var(--color-primary-500,#3b82f6)]';

    public function type(): string
    {
        return 'social';
    }

    public function fields(): array
    {
        $item = [
            'label' => ['kind' => 'text', 'max' => 40, 'default' => ''],
            'href' => ['kind' => 'social_link', 'default' => ''],
            'image' => ['kind' => 'upload_icon', 'default' => ''],
            'icon' => ['kind' => 'icon', 'default' => ''],
            'new_tab' => ['kind' => 'bool', 'default' => true],
        ];
        $empty = ['label' => '', 'href' => '', 'image' => '', 'icon' => '', 'new_tab' => true];

        return [
            'items' => ['kind' => 'list', 'item' => $item, 'min' => self::MIN, 'max' => self::MAX, 'default' => [$empty, $empty]],
            'size' => ['kind' => 'enum', 'values' => array_keys(self::SIZE), 'default' => 'md'],
            'shape' => ['kind' => 'enum', 'values' => array_keys(self::SHAPE), 'default' => 'circle'],
            'align' => ['kind' => 'enum', 'values' => array_keys(self::ALIGN), 'default' => 'left'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $size = isset(self::SIZE[$props['size'] ?? '']) ? $props['size'] : 'md';
        $shape = isset(self::SHAPE[$props['shape'] ?? '']) ? $props['shape'] : 'circle';
        $align = isset(self::ALIGN[$props['align'] ?? '']) ? $props['align'] : 'left';
        $toneKey = isset(self::TONE[$tone ?? '']) ? (string) $tone : '';
        $colour = self::TONE[$toneKey].($shape === 'none' ? '' : ' '.self::BORDER[$toneKey]);
        $items = [];

        foreach (is_array($props['items'] ?? null) ? $props['items'] : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $label = is_string($item['label'] ?? null) ? $item['label'] : '';
            $href = LinkUrl::clean($item['href'] ?? '', LinkUrl::SOCIAL);
            if ($label === '' || $href === '') {
                continue;
            }
            $image = IconRef::clean($item['image'] ?? '');
            $icon = $image === '' && is_string($item['icon'] ?? null) ? $item['icon'] : '';
            // a mail link opens the mail program, never an empty window
            $newTab = ($item['new_tab'] ?? true) === true && ! str_starts_with(strtolower($href), 'mailto:');
            $items[] = [
                'label' => $label, 'aria' => $label, 'href' => $href,
                'target' => $newTab ? '_blank' : '_self',
                'rel' => $newTab ? 'noopener noreferrer' : '',
                'image' => $image, 'has_image' => $image !== '',
                'icon' => $icon, 'has_icon' => $icon !== '',
                'has_text' => $image === '' && $icon === '',
            ];
        }

        $base = trim(self::LINK.' '.self::SHAPE[$shape]).' '.$colour;

        return [
            'wrap_class' => 'gbuilder:w-full',
            'has_items' => $items !== [],
            'items' => $items,
            'list_class' => 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-3 '.self::ALIGN[$align],
            // a picture item is a square box; a name item keeps the same height and is as wide as its name
            'link_class' => $base.' '.self::SIZE[$size],
            'text_link_class' => $base.' '.self::HEIGHT[$size],
            'img_class' => 'gbuilder:size-full gbuilder:object-cover',
            'glyph_class' => self::GLYPH[$size].' gbuilder:shrink-0',
        ];
    }
}
