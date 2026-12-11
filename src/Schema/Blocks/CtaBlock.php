<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * `cta` — call-to-action band: a coloured box of its own with a title (80), body (300, line breaks kept) and 0–2 buttons
 * ({@see ButtonItems} — same fields and link checks as the button block and the hero).
 *
 * - Colour: any `#rrggbb` (default dark blue). It always has a value — an empty or malformed value reads as the default.
 *   The letters and buttons take white or black, whichever contrasts more with the colour ({@see Contrast::toneFor()}).
 *   The section background is not touched: on a full-width section the band spans the window like any block.
 * - The colour is a CSS variable on a layer under the text (the bot page does not get inline styles); the layer's
 *   fallback colour follows the tone, so the letters still read where the variable is missing.
 * - Text area width inside the band: content (896px) · wide (1216px) · full, centred; alignment left or centre;
 *   padding small · medium · large. The title is always an h2.
 */
final class CtaBlock implements BlockType
{
    public const DEFAULT_BG = '#1d4ed8';

    /**
     * Text area width: the text itself is at most 896px / 1216px wide, so the box's max width adds the side padding of the
     * padding step (desktop 1.5rem·2rem·2rem a side, mobile 1rem). The page's global border-box sizing applies to the box.
     * Listed as whole class names so the CSS build finds them.
     */
    private const INNER = [
        'content' => ['sm' => 'gbuilder:max-w-[calc(896px_+_3rem)]', 'md' => 'gbuilder:max-w-[calc(896px_+_4rem)]', 'lg' => 'gbuilder:max-w-[calc(896px_+_4rem)]'],
        'outer' => ['sm' => 'gbuilder:max-w-[calc(1216px_+_3rem)]', 'md' => 'gbuilder:max-w-[calc(1216px_+_4rem)]', 'lg' => 'gbuilder:max-w-[calc(1216px_+_4rem)]'],
        'full' => ['sm' => 'gbuilder:max-w-none', 'md' => 'gbuilder:max-w-none', 'lg' => 'gbuilder:max-w-none'],
    ];

    private const INNER_MOBILE = [
        'content' => 'gbuilder:max-w-[calc(896px_+_2rem)]',
        'outer' => 'gbuilder:max-w-[calc(1216px_+_2rem)]',
        'full' => 'gbuilder:max-w-none',
    ];

    private const ALIGN = [
        'left' => 'gbuilder:items-start gbuilder:text-left',
        'center' => 'gbuilder:items-center gbuilder:text-center',
    ];

    private const PADDING = [
        'sm' => 'gbuilder:px-6 gbuilder:py-6',
        'md' => 'gbuilder:px-8 gbuilder:py-10',
        'lg' => 'gbuilder:px-8 gbuilder:py-16',
    ];

    private const PADDING_MOBILE = [
        'sm' => 'gbuilder:px-4 gbuilder:py-5',
        'md' => 'gbuilder:px-4 gbuilder:py-8',
        'lg' => 'gbuilder:px-4 gbuilder:py-12',
    ];

    /** [title, body] letters and the band fallback colour per tone */
    private const TONE = [
        Contrast::ON_DARK => ['gbuilder:text-white', 'gbuilder:text-white', 'gbuilder:bg-[color:var(--gbuilder-accent,#1d4ed8)]'],
        Contrast::ON_LIGHT => ['gbuilder:text-black', 'gbuilder:text-black', 'gbuilder:bg-[color:var(--gbuilder-accent,#f3f4f6)]'],
    ];

    private const BASE = 'gbuilder:relative gbuilder:z-10 gbuilder:mx-auto gbuilder:flex gbuilder:w-full gbuilder:flex-col gbuilder:gap-4';

    public function type(): string
    {
        return 'cta';
    }

    public function fields(): array
    {
        return [
            // required: the admin colour field has no "no colour" button; the note says how the letter colour is picked
            'bg' => ['kind' => 'color', 'default' => self::DEFAULT_BG, 'required' => true, 'note' => 'cta_bg_note'],
            'title' => ['kind' => 'text', 'max' => 80, 'default' => ''],
            'body' => ['kind' => 'multiline', 'max' => 300, 'default' => ''],
            // 0–2 buttons; a new band starts with one empty button to fill in
            'buttons' => ['default' => [ButtonItems::defaultItem()]] + ButtonItems::listField(0, 2),
            // `row: settings` (admin form only): the dropdowns are drawn as one table after the buttons — names on one
            // line, dropdowns on the next (stored data unchanged)
            'align' => ['kind' => 'enum', 'values' => array_keys(self::ALIGN), 'default' => 'center', 'row' => 'settings'],
            'inner' => ['kind' => 'enum', 'values' => array_keys(self::INNER), 'default' => 'content', 'row' => 'settings'],
            'padding' => ['kind' => 'enum', 'values' => array_keys(self::PADDING), 'default' => 'md', 'row' => 'settings'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $str = static fn (string $k): string => is_string($props[$k] ?? null) ? $props[$k] : '';
        $color = preg_match('/^#[0-9a-f]{6}$/D', $str('bg')) === 1 ? $str('bg') : self::DEFAULT_BG;
        $own = Contrast::toneFor($color) ?? Contrast::ON_DARK;
        [$titleTone, $bodyTone, $band] = self::TONE[$own];
        $align = isset(self::ALIGN[$str('align')]) ? $str('align') : 'center';
        $inner = isset(self::INNER[$str('inner')]) ? $str('inner') : 'content';
        $padding = isset(self::PADDING[$str('padding')]) ? $str('padding') : 'md';
        $buttons = ButtonItems::view($props['buttons'] ?? [], $own);
        $base = self::BASE.' '.self::ALIGN[$align];

        return [
            'wrap_class' => 'gbuilder:relative gbuilder:isolate gbuilder:w-full gbuilder:overflow-hidden gbuilder:rounded-xl',
            'accent' => $color,
            'band_class' => 'gbuilder:absolute gbuilder:inset-0 '.$band,
            'has_content' => $str('title') !== '' || $str('body') !== '' || $buttons !== [],
            'inner_class' => $base.' '.self::INNER[$inner][$padding].' '.self::PADDING[$padding],
            'inner_mobile_class' => $base.' '.self::INNER_MOBILE[$inner].' '.self::PADDING_MOBILE[$padding],
            'title' => $str('title'), 'has_title' => $str('title') !== '',
            'title_class' => 'gbuilder:m-0 gbuilder:text-3xl gbuilder:font-bold gbuilder:leading-tight '.$titleTone,
            'title_mobile_class' => 'gbuilder:m-0 gbuilder:text-2xl gbuilder:font-bold gbuilder:leading-tight '.$titleTone,
            'body' => $str('body'), 'has_body' => $str('body') !== '',
            'body_class' => 'gbuilder:m-0 gbuilder:whitespace-pre-line gbuilder:text-lg gbuilder:leading-relaxed '.$bodyTone,
            'buttons' => $buttons, 'has_buttons' => $buttons !== [],
            ...ButtonBlock::groupClasses($align, true),
        ];
    }
}
