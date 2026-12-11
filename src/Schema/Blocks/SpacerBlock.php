<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * `spacer` — space and divider. A pixel height 0–240 (older blocks: five height steps, desktop and phone apart), a
 * line none · solid · dotted · dashed, 1–2px thick, grey or accent tone, full width or centred half.
 *
 * Decorative (hidden from screen readers). The older phone step goes through the engine `responsive` (the class is
 * swapped as a whole on phones). On a section with a background a grey line takes the background's contrast tone
 * (white or black, see-through). The accent tone is the theme's accent colour variable.
 */
final class SpacerBlock implements BlockType
{
    public const HEIGHTS = ['xs', 'sm', 'md', 'lg', 'xl'];

    /** Line: none · solid · dotted · dashed (colour and width: the existing fields) */
    public const LINES = ['none', 'solid', 'dotted', 'dashed'];

    private const HEIGHT_CLASS = [
        'xs' => 'gbuilder:h-2',
        'sm' => 'gbuilder:h-6',
        'md' => 'gbuilder:h-12',
        'lg' => 'gbuilder:h-20',
        'xl' => 'gbuilder:h-32',
    ];

    /** The height steps read as pixels (the admin number field shows these until a pixel height is saved) */
    public const HEIGHT_PX = ['xs' => 8, 'sm' => 24, 'md' => 48, 'lg' => 80, 'xl' => 128];

    public const PX_MAX = 240;

    /** Pixel height: CSS variable `--gbuilder-sp` (bots: no style objects — the 3rem fallback), same on mobile */
    private const HEIGHT_VAR = 'gbuilder:h-[var(--gbuilder-sp,3rem)]';

    private const BASE = 'gbuilder:flex gbuilder:w-full gbuilder:items-center gbuilder:justify-center';

    private const LINE_COLOR = [
        'gray' => 'gbuilder:border-gray-200 gbuilder:dark:border-gray-700',
        'accent' => 'gbuilder:border-[color:var(--color-primary-600,#2563eb)] gbuilder:dark:border-[color:var(--color-primary-400,#60a5fa)]',
    ];

    /** Grey line tone on a section with a background */
    private const LINE_ON_TONE = [
        Contrast::ON_DARK => 'gbuilder:border-white/50',
        Contrast::ON_LIGHT => 'gbuilder:border-gray-900/40',
    ];

    public function type(): string
    {
        return 'spacer';
    }

    public function fields(): array
    {
        return [
            // pixel height 0–240, desktop and mobile alike (optional: older blocks keep the steps below); the admin
            // form shows only this number, reading the step as pixels until it is set
            // `row: settings` (admin form only): the number and the dropdowns are drawn as one table — names on one line,
            // controls on the next (stored data unchanged); `hint` (admin form only): the range, out of the field name
            'height_px' => ['kind' => 'int', 'min' => 0, 'max' => self::PX_MAX, 'default' => self::HEIGHT_PX['md'], 'optional' => true,
                'fallback' => "({xs: 8, sm: 24, md: 48, lg: 80, xl: 128})[blk.props?.height ?? 'md'] ?? 48", 'row' => 'settings', 'hint' => 'spacer_height_hint'],
            // the height steps of older blocks (before the pixel field): kept as stored, not added to a block without them
            // and not put into a new block — view() reads md / sm when they are missing, as before
            'height' => ['kind' => 'enum', 'values' => self::HEIGHTS, 'default' => 'md', 'hidden' => true, 'optional' => true],
            'height_mobile' => ['kind' => 'enum', 'values' => self::HEIGHTS, 'default' => 'sm', 'hidden' => true, 'optional' => true],
            'line' => ['kind' => 'enum', 'values' => self::LINES, 'default' => 'none', 'row' => 'settings'],
            'thickness' => ['kind' => 'enum', 'values' => ['1', '2'], 'default' => '1', 'row' => 'settings'],
            'tone' => ['kind' => 'enum', 'values' => ['gray', 'accent'], 'default' => 'gray', 'row' => 'settings'],
            'line_width' => ['kind' => 'enum', 'values' => ['full', 'half'], 'default' => 'full', 'row' => 'settings'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $pick = static fn (string $key, array $allowed, string $default): string => in_array($props[$key] ?? null, $allowed, true) ? $props[$key] : $default;
        $height = $pick('height', self::HEIGHTS, 'md');
        $heightMobile = $pick('height_mobile', self::HEIGHTS, 'sm');
        $line = $pick('line', self::LINES, 'none');
        $color = $pick('tone', ['gray', 'accent'], 'gray');

        $lineColor = $color === 'gray' && isset(self::LINE_ON_TONE[$tone ?? '']) ? self::LINE_ON_TONE[$tone] : self::LINE_COLOR[$color];
        $lineClass = implode(' ', [
            'gbuilder:m-0 gbuilder:h-0 gbuilder:border-0',
            $pick('thickness', ['1', '2'], '1') === '2' ? 'gbuilder:border-t-2' : 'gbuilder:border-t',
            $line === 'dashed' ? 'gbuilder:border-dashed' : ($line === 'dotted' ? 'gbuilder:border-dotted' : 'gbuilder:border-solid'),
            $lineColor,
            $pick('line_width', ['full', 'half'], 'full') === 'half' ? 'gbuilder:w-1/2' : 'gbuilder:w-full',
        ]);

        $view = [
            'wrap_class' => 'gbuilder:w-full',
            'space_class' => self::BASE.' '.self::HEIGHT_CLASS[$height],
            'space_mobile_class' => self::BASE.' '.self::HEIGHT_CLASS[$heightMobile],
            'has_line' => $line !== 'none',
            'line_class' => $lineClass,
        ];

        // a saved pixel height replaces both steps; blocks without one keep their exact screen data
        $px = $props['height_px'] ?? null;
        if (is_int($px) && $px >= 0 && $px <= self::PX_MAX) {
            $view['space_class'] = $view['space_mobile_class'] = self::BASE.' '.self::HEIGHT_VAR;
            $view['sp'] = $px.'px';
        }

        return $view;
    }
}
