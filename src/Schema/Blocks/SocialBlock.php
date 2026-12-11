<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * `social` — social links: 1–12 items, each a name (40), a link (https or mailto only, {@see LinkUrl::SOCIAL}) and an
 * uploaded icon ({@see IconRef}).
 *
 * - No brand logos are bundled: every picture is an uploaded icon. An item without one shows its name as text.
 * - Block fields: display (icon only · icon and name), new window (on by default — `rel="noopener noreferrer"`; a mail
 *   link always stays in the same window), size (small · medium · large), border (circle · square · none), alignment.
 *   Colours are neutral, or the section background tone on a coloured section.
 * - Every link is named by the item name (`aria-label`). Where the name is not drawn (icon only), it is also the link
 *   `title` and the picture's `alt`; next to a drawn name the picture is decoration (`alt` empty).
 * Items without a name or a valid link are not drawn (the link is checked again here). Item keys that are not fields
 * (stored by earlier unreleased builds: a bundled icon, a per-item new window) are dropped when saved and ignored here.
 */
final class SocialBlock implements BlockType
{
    public const MIN = 1;

    public const MAX = 12;

    public const DISPLAY = ['icon', 'icon_label'];

    private const SIZE = ['sm' => 'gbuilder:size-8', 'md' => 'gbuilder:size-10', 'lg' => 'gbuilder:size-12'];

    private const HEIGHT = ['sm' => 'gbuilder:h-8 gbuilder:px-3 gbuilder:text-xs', 'md' => 'gbuilder:h-10 gbuilder:px-4 gbuilder:text-sm', 'lg' => 'gbuilder:h-12 gbuilder:px-5 gbuilder:text-base'];

    /** icon and name side by side: same height as the others, less padding on the icon side */
    private const PAIR = ['sm' => 'gbuilder:h-8 gbuilder:gap-1.5 gbuilder:pl-1.5 gbuilder:pr-3 gbuilder:text-xs', 'md' => 'gbuilder:h-10 gbuilder:gap-2 gbuilder:pl-2 gbuilder:pr-4 gbuilder:text-sm', 'lg' => 'gbuilder:h-12 gbuilder:gap-2 gbuilder:pl-2 gbuilder:pr-5 gbuilder:text-base'];

    /** the icon next to a name */
    private const PAIR_IMG = ['sm' => 'gbuilder:size-5', 'md' => 'gbuilder:size-6', 'lg' => 'gbuilder:size-8'];

    /** Pixel sizes of the classes above — the icon's width/height attributes (the row does not move while it loads) */
    private const BOX_PX = ['sm' => 32, 'md' => 40, 'lg' => 48];

    private const PAIR_PX = ['sm' => 20, 'md' => 24, 'lg' => 32];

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
        ];
        $empty = ['label' => '', 'href' => '', 'image' => ''];

        return [
            // `row`: how the editor draws an item (icon box, then name over link — see the admin generator)
            'items' => ['kind' => 'list', 'item' => $item, 'min' => self::MIN, 'max' => self::MAX, 'default' => [$empty, $empty], 'row' => 'icon_tile'],
            // `row: settings`: the editor draws these five together — names on one line, dropdowns on the next.
            // `as: choice`: a two-way dropdown (new window · same window) for a value stored as true/false;
            // `hint`: the name's hover text and the dropdown's description
            'display' => ['kind' => 'enum', 'values' => self::DISPLAY, 'default' => 'icon', 'row' => 'settings'],
            'new_tab' => ['kind' => 'bool', 'default' => true, 'row' => 'settings', 'as' => 'choice', 'hint' => 'social_new_tab_note'],
            'size' => ['kind' => 'enum', 'values' => array_keys(self::SIZE), 'default' => 'md', 'row' => 'settings'],
            'shape' => ['kind' => 'enum', 'values' => array_keys(self::SHAPE), 'default' => 'circle', 'row' => 'settings'],
            'align' => ['kind' => 'enum', 'values' => array_keys(self::ALIGN), 'default' => 'left', 'row' => 'settings'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $size = isset(self::SIZE[$props['size'] ?? '']) ? $props['size'] : 'md';
        $shape = isset(self::SHAPE[$props['shape'] ?? '']) ? $props['shape'] : 'circle';
        $align = isset(self::ALIGN[$props['align'] ?? '']) ? $props['align'] : 'left';
        $withName = ($props['display'] ?? 'icon') === 'icon_label';
        $openNew = ! (($props['new_tab'] ?? true) === false);
        $toneKey = isset(self::TONE[$tone ?? '']) ? (string) $tone : '';
        $colour = self::TONE[$toneKey].($shape === 'none' ? '' : ' '.self::BORDER[$toneKey]);
        $base = trim(self::LINK.' '.self::SHAPE[$shape]).' '.$colour;
        // a picture item is a square box; a name item keeps the same height and is as wide as its name
        $boxClass = $base.' '.self::SIZE[$size];
        $textClass = $base.' '.self::HEIGHT[$size];
        $pairClass = $base.' '.self::PAIR[$size];
        $pairImg = trim(self::PAIR_IMG[$size].' gbuilder:shrink-0 gbuilder:object-cover '.self::SHAPE[$shape]);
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
            $hasImage = $image !== '';
            $showLabel = ! $hasImage || $withName;
            // a mail link opens the mail program, never an empty window
            $newTab = $openNew && ! str_starts_with(strtolower($href), 'mailto:');
            $px = $withName ? self::PAIR_PX[$size] : self::BOX_PX[$size];
            $items[] = [
                'label' => $label, 'aria' => $label, 'title' => $showLabel ? '' : $label, 'href' => $href,
                'target' => $newTab ? '_blank' : '_self',
                'rel' => $newTab ? 'noopener noreferrer' : '',
                'image' => $image, 'has_image' => $hasImage, 'show_label' => $showLabel,
                'class' => ! $hasImage ? $textClass : ($withName ? $pairClass : $boxClass),
                'img_class' => $withName ? $pairImg : 'gbuilder:size-full gbuilder:object-cover',
                'img_alt' => $showLabel ? '' : $label,
            ] + ($hasImage ? ['img_w' => $px, 'img_h' => $px] : []);
        }

        return [
            'wrap_class' => 'gbuilder:w-full',
            'has_items' => $items !== [],
            'items' => $items,
            'list_class' => 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-3 '.self::ALIGN[$align],
        ];
    }
}
