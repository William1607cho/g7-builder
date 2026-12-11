<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Section setting field declarations and screen classes — background, padding, width, hide on phones (schema version 2),
 * and the optional block border group.
 *
 * - background: `#rrggbb` or none (''). Anything else is none. On screen it is passed as the CSS variable
 *   `--gbuilder-accent` of the column area node.
 * - padding: none · sm · md · lg
 * - width: content (body width, at most 896px) · outer (wide, at most 1216px) · full (window width — the blocks
 *   in the section reach the window edges too)
 * - hide on phones: bool
 *
 * Older width values (narrow · normal · wide) are off the allow list and become the default content when cleaned. So
 * the stored value of the new wide width is `outer`, not `wide`. Version 1 home content is read as outer
 * ({@see WidthScheme}).
 *
 * The admin form generator (`scripts/build-admin.php`) reads these declarations too.
 */
final class SectionSettings
{
    /** Padding step → section class */
    public const PADDING = [
        'none' => 'gbuilder:py-0',
        'sm' => 'gbuilder:py-4',
        'md' => 'gbuilder:py-8',
        'lg' => 'gbuilder:py-12',
    ];

    /**
     * Width step → section row class (base, phone and tablet ranges).
     *
     * - content (body width): at most 896px
     * - outer (wide): at most 1216px — the same as inside the home frame (the old home body width)
     * - full (full width): the window width (without the scrollbar)
     * The theme's `main_content` inner padding is 1rem (px-4) by default and 2rem (px-8) on desktop, so the ranges are split
     * by the same range name (`desktop`).
     */
    public const WIDTH = [
        // order = the editor's choices, widest first
        'full' => 'gbuilder-w gbuilder-w-full',
        'outer' => 'gbuilder-w gbuilder-w-outer',
        'content' => 'gbuilder-w gbuilder-w-content',
    ];

    /**
     * Width step → section row class of the desktop range: the builder's own CSS (`resources/css/main.css`) — the
     * real width is min(maximum width, window − scrollbar − side gutters), centred in the (centring) parent. The side
     * gutters equal the theme's outer frame (`main_content`): 1rem by default, 2rem on desktop (`gbuilder-w-desk`). No
     * theme classes are used.
     */
    public const WIDTH_DESKTOP = [
        'full' => 'gbuilder-w gbuilder-w-desk gbuilder-w-full',
        'outer' => 'gbuilder-w gbuilder-w-desk gbuilder-w-outer',
        'content' => 'gbuilder-w gbuilder-w-desk gbuilder-w-content',
    ];

    /**
     * Retired fields: layouts saved before they were removed may still hold them. They are not read and not kept
     * (the sanitizer leaves them out) and, unlike unknown keys, they add no "removed" note.
     * `inner_width` — not a setting; ignored without a note if a layout holds it (full width sections are always
     * edge to edge).
     */
    public const RETIRED = ['inner_width'];

    /**
     * Block card border (every block card of the section, outside only). Drawn only when a colour is set; values go
     * to the screen as CSS variables (`--gbuilder-bc`·`--gbuilder-bw`·`--gbuilder-br`), so bot pages — which do not
     * send style objects — keep the class fallbacks: no border (decoration is not sent to bots, text is).
     */
    public const BORDER_WIDTHS = ['1', '2', '4'];

    public const BORDER_STYLES = ['solid', 'dotted', 'dashed'];

    public const BORDER_RADII = ['0', '4', '8', '16'];

    /** Border line style → class (width/colour/radius come from the variables, with "none" fallbacks) */
    public const BORDER_STYLE_CLASS = [
        'solid' => 'gbuilder:border-solid!',
        'dotted' => 'gbuilder:border-dotted!',
        'dashed' => 'gbuilder:border-dashed!',
    ];

    public const BORDER_BASE_CLASS = 'gbuilder:border-[length:var(--gbuilder-bw,0)]! gbuilder:border-[color:var(--gbuilder-bc,transparent)]!';

    /**
     * Only when a radius is picked — "none" leaves each block's own corners as they are. Not drawn in a full-width
     * section (blocks are square there); the stored value stays.
     */
    public const BORDER_RADIUS_CLASS = 'gbuilder:rounded-[var(--gbuilder-br,0)]!';

    public const DEFAULT_PADDING = 'md';

    public const DEFAULT_WIDTH = 'content';

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function fields(): array
    {
        return [
            'background' => ['kind' => 'color', 'default' => ''],
            // block card border group — `off_if_empty` (admin form only): width/style/radius are dimmed (kept) while the
            // colour is "none". Optional (the same field flag blocks use): kept only when given — the sanitizer does not
            // add them, so stored layouts without them stay byte for byte
            'border_color' => ['kind' => 'color', 'default' => '', 'optional' => true],
            'border_width' => ['kind' => 'enum', 'values' => self::BORDER_WIDTHS, 'default' => '1', 'off_if_empty' => 'border_color', 'optional' => true],
            'border_style' => ['kind' => 'enum', 'values' => self::BORDER_STYLES, 'default' => 'solid', 'off_if_empty' => 'border_color', 'optional' => true],
            // not used in a full-width section either (blocks are square there) — dimmed, value kept
            'border_radius' => ['kind' => 'enum', 'values' => self::BORDER_RADII, 'default' => '0', 'off_if_empty' => 'border_color', 'off_if' => ['width', 'full'], 'optional' => true],
            'padding' => ['kind' => 'enum', 'values' => array_keys(self::PADDING), 'default' => self::DEFAULT_PADDING],
            'width' => ['kind' => 'enum', 'values' => array_keys(self::WIDTH), 'default' => self::DEFAULT_WIDTH],
            'hide_mobile' => ['kind' => 'bool', 'default' => false],
        ];
    }
}
