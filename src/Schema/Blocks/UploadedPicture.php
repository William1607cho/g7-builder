<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Schema\ImageSizes;

/**
 * An uploaded image in a block: the two fields a block declares for it and the screen data of its `<picture>`.
 *
 * - Fields: the reference (the address of the stored 1280 copy, {@see ImageRef}) and the place the square is cut at
 *   (3 × 3, centre by default). Both optional, so blocks stored before them keep their exact form. The address field a
 *   block already has stays as it is; an uploaded image, when set, is shown instead of it.
 * - Screen data: wide screens choose between the 1280 and 2560 copies (`srcset` + `sizes`); below {@see NARROW} the
 *   square copy replaces them (`<source media>`), and the picture is shown 1:1. Width and height are always given so
 *   the page does not move while the picture loads.
 */
final class UploadedPicture
{
    /** Narrow screens: the engine's phone range (0–767px) as a media query */
    public const NARROW = '(max-width: 767px)';

    /** Shown 1:1 and filled on narrow screens (the square copy is exactly that) */
    public const NARROW_SQUARE = 'gbuilder:max-md:aspect-square gbuilder:max-md:object-cover';

    /** Places as stored: '1' top left … '5' centre … '9' bottom right */
    public const FOCUS_VALUES = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /**
     * @param  string  $address  name of the block's address field for the same picture (admin form: drawn in one cell
     *                           with the upload box and the place buttons)
     * @param  string  $prefix  '' for a block's main image, else a name in front (`bg_` → `bg_upload`, `bg_focus`)
     * @param  array{0: string, 1: string}|null  $showWhen  admin form only
     * @return array<string, array<string, mixed>>
     */
    public static function fields(string $address, string $prefix = '', ?array $showWhen = null, bool $optional = true): array
    {
        $extra = ($optional ? ['optional' => true] : []) + ($showWhen !== null ? ['show_when' => $showWhen] : []);

        return [
            $prefix.'upload' => ['kind' => 'upload_image', 'default' => '', 'address' => $address, 'focus' => $prefix.'focus'] + $extra,
            $prefix.'focus' => ['kind' => 'enum', 'values' => self::FOCUS_VALUES, 'default' => (string) ImageSizes::DEFAULT_FOCUS] + $extra,
        ];
    }

    /**
     * Screen data of the picture, or null when the block has no uploaded image.
     *
     * @return array{src: string, width: int, height: int, srcset: string, sizes: string, square: string, square_size: int,
     *               media: string, loading: string, priority: string}|null
     */
    public static function view(mixed $ref, mixed $focus): ?array
    {
        $pic = ImageRef::picture($ref, $focus);
        if ($pic === null) {
            return null;
        }

        return [
            'src' => $pic['src'],
            'width' => $pic['width'],
            'height' => $pic['height'],
            'srcset' => $pic['srcset'],
            // the page builder narrows this to the section and column the block sits in
            'sizes' => $pic['srcset'] !== '' ? '100vw' : '',
            'square' => $pic['square_src'],
            'square_size' => $pic['square_size'],
            'media' => self::NARROW,
            // the first picture of a page is asked for at once; the page builder sets that
            'loading' => 'lazy',
            'priority' => 'auto',
        ];
    }
}
