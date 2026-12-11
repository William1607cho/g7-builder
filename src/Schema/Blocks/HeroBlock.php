<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * `hero` — a hero banner: eyebrow (40 chars), title (80), subtitle (240) and 0–2 buttons ({@see ButtonItems} — the
 * same fields and checks as the buttons block).
 *
 * - Title level h1 or h2 (default h1, as the home page has no other h1). Aligned left or centre; height fits the
 *   content, medium or large (never the full screen).
 * - Background: none / a builder colour (the same colour field as a section background; the server picks the text tone
 *   with the higher contrast) / an image, by address or uploaded.
 * - An image background is an `<img>` node (object-cover, absolutely placed, empty alt — decorative), not an inline
 *   style, under a black layer (55–85% opacity, default 60%). The text is always white; 55% is the lowest strength that
 *   keeps white text at 4.5:1 or more even over a white photo ({@see Contrast::whiteOnOverlay()}, unit tested).
 * - A colour background uses only the CSS variable `--gbuilder-accent` (bot pages carry no style — accepted).
 */
final class HeroBlock implements BlockType
{
    /** Dark layer strengths over a background image — the shared overlay table */
    public const OVERLAYS = OverlayCaption::LAYERS;

    private const HEIGHT = ['auto' => 'gbuilder:min-h-0', 'md' => 'gbuilder:min-h-[20rem]', 'lg' => 'gbuilder:min-h-[28rem]'];

    private const HEIGHT_MOBILE = ['auto' => 'gbuilder:min-h-0', 'md' => 'gbuilder:min-h-[16rem]', 'lg' => 'gbuilder:min-h-[22rem]'];

    private const ALIGN = ['left' => 'gbuilder:items-start gbuilder:text-left', 'center' => 'gbuilder:items-center gbuilder:text-center'];

    /** Layer classes (rgba values — the same translucency in every browser), from the shared overlay table */
    public const OVERLAY_CLASS = OverlayCaption::LAYER_CLASS;

    /** Text tones for [eyebrow, title, subtitle] — '' = no background */
    private const TONE = [
        '' => [
            'gbuilder:text-[color:var(--color-primary-700,#1d4ed8)] gbuilder:dark:text-[color:var(--color-primary-400,#60a5fa)]',
            'gbuilder:text-gray-900 gbuilder:dark:text-white',
            'gbuilder:text-gray-600 gbuilder:dark:text-gray-300',
        ],
    ] + ColumnGrid::ON_BACKGROUND;

    public function type(): string
    {
        return 'hero';
    }

    public function fields(): array
    {
        return [
            'eyebrow' => ['kind' => 'text', 'max' => 40, 'default' => ''],
            'title' => ['kind' => 'text', 'max' => 80, 'default' => ''],
            'subtitle' => ['kind' => 'multiline', 'max' => 240, 'default' => ''],
            'buttons' => ButtonItems::listField(0, 2),
            // `row: settings` (admin form only): the dropdowns are drawn as one table after the buttons — names on one
            // line, dropdowns on the next (stored data unchanged)
            'heading' => ['kind' => 'enum', 'values' => ['h1', 'h2'], 'default' => 'h1', 'row' => 'settings'],
            'align' => ['kind' => 'enum', 'values' => array_keys(self::ALIGN), 'default' => 'center', 'row' => 'settings'],
            'height' => ['kind' => 'enum', 'values' => array_keys(self::HEIGHT), 'default' => 'md', 'row' => 'settings'],
            'background' => ['kind' => 'enum', 'values' => ['none', 'color', 'image'], 'default' => 'none', 'row' => 'settings'],
            // show_when: admin form only (the field shows while the background kind matches) — stored data unchanged
            'bg_color' => ['kind' => 'color', 'default' => '', 'show_when' => ['background', 'color']],
            'bg_image' => ['kind' => 'image', 'default' => '', 'show_when' => ['background', 'image']],
            // an uploaded background image (used instead of the address) and the place its square copy is cut at
            ...UploadedPicture::fields('bg_image', 'bg_', ['background', 'image']),
            // in the table: dimmed instead of hidden while the background is not an image
            'overlay' => ['kind' => 'enum', 'values' => self::OVERLAYS, 'default' => OverlayCaption::DEFAULT_LAYER, 'show_when' => ['background', 'image'], 'row' => 'settings'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $str = static fn (string $k): string => is_string($props[$k] ?? null) ? $props[$k] : '';
        $mode = $str('background');
        $pic = $mode === 'image' ? UploadedPicture::view($props['bg_upload'] ?? null, $props['bg_focus'] ?? null) : null;
        $image = $pic !== null ? $pic['src'] : ($mode === 'image' ? LinkUrl::clean($props['bg_image'] ?? '', LinkUrl::IMAGE) : '');
        $color = $mode === 'color' && preg_match('/^#[0-9a-f]{6}$/D', $str('bg_color')) === 1 ? $str('bg_color') : '';
        $own = $image !== '' ? Contrast::ON_DARK : ($color !== '' ? Contrast::toneFor($color) : $tone);
        [$eyebrowTone, $titleTone, $subTone] = self::TONE[$own ?? ''] ?? self::TONE[''];
        $hasBg = $image !== '' || $color !== '';
        $align = isset(self::ALIGN[$str('align')]) ? $str('align') : 'center';
        $height = isset(self::HEIGHT[$str('height')]) ? $str('height') : 'md';
        $overlay = OverlayCaption::layer($str('overlay'));
        $buttons = ButtonItems::view($props['buttons'] ?? [], $own);
        $base = 'gbuilder:relative gbuilder:z-10 gbuilder:flex gbuilder:flex-col gbuilder:justify-center gbuilder:gap-4 '.self::ALIGN[$align];

        // an uploaded background with a square copy: the banner is 1:1 on narrow screens (taller content still grows it)
        $narrow = $pic !== null && $pic['square'] !== '' ? ' gbuilder:max-md:aspect-square' : '';
        // an uploaded background adds its picture data; a background by address keeps its screen data exactly as before.
        // Lazy unless it is the page's first picture — the page builder decides that
        $uploaded = $pic !== null ? ['has_bg_picture' => true, 'pic' => $pic] : [];

        return $uploaded + [
            'wrap_class' => 'gbuilder:relative gbuilder:isolate gbuilder:w-full gbuilder:overflow-hidden'.($hasBg ? ' gbuilder:rounded-xl' : '').$narrow,
            'has_content' => $str('title') !== '' || $str('eyebrow') !== '' || $str('subtitle') !== '' || $buttons !== [],
            'content_class' => $base.' '.self::HEIGHT[$height].' '.($hasBg ? 'gbuilder:px-8 gbuilder:py-12' : 'gbuilder:py-8'),
            'content_mobile_class' => $base.' '.self::HEIGHT_MOBILE[$height].' '.($hasBg ? 'gbuilder:px-4 gbuilder:py-8' : 'gbuilder:py-6'),
            'eyebrow' => $str('eyebrow'), 'has_eyebrow' => $str('eyebrow') !== '',
            'eyebrow_class' => 'gbuilder:m-0 gbuilder:text-sm gbuilder:font-semibold gbuilder:tracking-wide '.$eyebrowTone,
            'title' => $str('title'), 'has_title' => $str('title') !== '',
            'is_h1' => $str('heading') !== 'h2', 'is_h2' => $str('heading') === 'h2',
            'title_class' => 'gbuilder:m-0 gbuilder:text-5xl gbuilder:font-bold gbuilder:leading-tight '.$titleTone,
            'title_mobile_class' => 'gbuilder:m-0 gbuilder:text-3xl gbuilder:font-bold gbuilder:leading-tight '.$titleTone,
            'subtitle' => $str('subtitle'), 'has_subtitle' => $str('subtitle') !== '',
            'subtitle_class' => 'gbuilder:m-0 gbuilder:max-w-2xl gbuilder:whitespace-pre-line gbuilder:text-lg gbuilder:leading-relaxed '.$subTone,
            'buttons' => $buttons, 'has_buttons' => $buttons !== [],
            ...ButtonBlock::groupClasses($align === 'center' ? 'center' : 'left', true),
            'has_bg_image' => $image !== '', 'bg_src' => $image,
            'bg_img_class' => 'gbuilder:absolute gbuilder:inset-0 gbuilder:size-full gbuilder:object-cover',
            'overlay_class' => 'gbuilder:absolute gbuilder:inset-0 '.self::OVERLAY_CLASS[$overlay],
            'has_color' => $color !== '', 'accent' => $color,
            'color_class' => 'gbuilder:absolute gbuilder:inset-0 gbuilder:bg-[color:var(--gbuilder-accent,transparent)]',
        ];
    }
}
