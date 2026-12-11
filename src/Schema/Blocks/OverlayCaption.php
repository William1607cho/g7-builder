<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * Overlay caption — a title and a short text in white over an image, on a dark layer.
 *
 * One place for the layer strengths, the vertical place, the box and the text classes, so every block that puts a
 * caption over an image (the image block, the hero's dark layer) reads the same tables.
 *
 * The layer is a class, not a CSS variable: the white text sits on the image for bots too, so the layer must reach
 * them as well. A black layer of 55–85% keeps white text at 4.5:1 over any photo from 55%
 * ({@see \Plugins\G7\Builder\Schema\Contrast::whiteOnOverlay()}).
 */
final class OverlayCaption
{
    public const LAYERS = ['55', '60', '65', '70', '75', '80', '85'];

    public const DEFAULT_LAYER = '60';

    /**
     * rgba values, not `bg-black/60`: where color-mix is missing that falls back to opaque black and hides the photo.
     */
    public const LAYER_CLASS = [
        '55' => 'gbuilder:bg-[rgba(0,0,0,0.55)]', '60' => 'gbuilder:bg-[rgba(0,0,0,0.6)]', '65' => 'gbuilder:bg-[rgba(0,0,0,0.65)]',
        '70' => 'gbuilder:bg-[rgba(0,0,0,0.7)]', '75' => 'gbuilder:bg-[rgba(0,0,0,0.75)]', '80' => 'gbuilder:bg-[rgba(0,0,0,0.8)]',
        '85' => 'gbuilder:bg-[rgba(0,0,0,0.85)]',
    ];

    /** Vertical place of the caption over the image */
    public const PLACES = ['top' => 'gbuilder:justify-start', 'middle' => 'gbuilder:justify-center', 'bottom' => 'gbuilder:justify-end'];

    public const DEFAULT_PLACE = 'bottom';

    private const BOX = 'gbuilder:absolute gbuilder:inset-0 gbuilder:flex gbuilder:flex-col gbuilder:gap-1 gbuilder:p-4';

    private const TITLE = 'gbuilder:m-0 gbuilder:text-lg gbuilder:font-bold gbuilder:text-white';

    private const BODY = 'gbuilder:m-0 gbuilder:text-sm gbuilder:text-white';

    /** Layer strength, or the default for anything outside the table */
    public static function layer(mixed $value): string
    {
        return in_array($value, self::LAYERS, true) ? $value : self::DEFAULT_LAYER;
    }

    /** Class of the vertical place, or the default for anything outside the table */
    public static function place(mixed $value): string
    {
        return self::PLACES[is_string($value) ? $value : ''] ?? self::PLACES[self::DEFAULT_PLACE];
    }

    /**
     * The two fields of an overlay caption: vertical place and layer strength.
     *
     * @param  array{0: string, 1: string}|null  $showWhen  admin form only: the fields show while this field has this
     *                                                      value (block fields; items of a list leave it out)
     * @param  bool  $optional  true where blocks stored before these fields existed must keep their exact form
     * @param  string  $row  admin form only: how the editor draws the two fields ('settings' — in the block's settings table)
     * @return array<string, array<string, mixed>>
     */
    public static function fields(?array $showWhen = null, bool $optional = false, string $row = ''): array
    {
        $extra = ($optional ? ['optional' => true] : []) + ($showWhen !== null ? ['show_when' => $showWhen] : []) + ($row !== '' ? ['row' => $row] : []);

        return [
            'caption_v' => ['kind' => 'enum', 'values' => array_keys(self::PLACES), 'default' => self::DEFAULT_PLACE] + $extra,
            'overlay' => ['kind' => 'enum', 'values' => self::LAYERS, 'default' => self::DEFAULT_LAYER] + $extra,
        ];
    }

    /**
     * Screen data of the box drawn over the image. The box lets clicks through (a linked image stays clickable).
     *
     * @param  string  $radius  corner class of the image under the box ('' when it has none)
     * @return array<string, mixed>
     */
    public static function view(string $title, string $body, mixed $place, mixed $layer, string $radius = ''): array
    {
        return [
            'overlay' => true,
            'overlay_box_class' => self::BOX.' '.self::LAYER_CLASS[self::layer($layer)].' gbuilder:pointer-events-none '.self::place($place).($radius !== '' ? ' '.$radius : ''),
            'has_ov_title' => $title !== '',
            'ov_title' => $title,
            'ov_title_class' => self::TITLE,
            'has_ov_body' => $body !== '',
            'ov_body' => $body,
            'ov_body_class' => self::BODY,
        ];
    }
}
