<?php

namespace Plugins\G7\Builder\Schema;

/**
 * References to uploaded images — pure functions.
 *
 * The server gives every uploaded image a random name and adds the size of its largest stored copy:
 *
 *   <32 hex>-<W>x<H>.<ext>        the 1280-wide copy — this address is the reference a block stores
 *   <32 hex>-<W>x<H>-x.<ext>      the copy up to 2560 wide (when the largest copy is wider than 1280)
 *   <32 hex>-<W>x<H>-s<1–9>.<ext> the 640 × 640 squares, one per place
 *
 * The 32 hex digits are random: no value computed from the file's content is in a name, so a name cannot be worked out
 * from a file someone holds. `W`×`H` is the size of the largest stored copy (never more than {@see ImageSizes::LARGE}
 * wide; the same as the original's size when the original is no wider than that), so which copies exist and how large
 * they are follows from the name alone ({@see ImageSizes}); a name of a size no stored copy can have, or of a copy that cannot exist for that size, is
 * not a name. Files are served at {@see PREFIX}`<name>`. Only references of exactly that shape are kept in a layout.
 */
final class ImageRef
{
    public const PREFIX = '/api/plugins/g7-builder/images/';

    /** Route constraint of a stored file name (the shape only — {@see parse()} also checks the copy can exist) */
    public const ROUTE_PATTERN = '[a-f0-9]{32}-[1-9][0-9]{0,3}x[1-9][0-9]{0,4}(-x|-s[1-9])?\.(webp|jpg|png)';

    public const BASE_ROUTE_PATTERN = '[a-f0-9]{32}-[1-9][0-9]{0,3}x[1-9][0-9]{0,4}\.(webp|jpg|png)';

    /** Tallest stored copy a name may claim (the upload check refuses a longer side) */
    public const MAX_HEIGHT = 16383;

    public static function baseName(string $hex, int $width, int $height, string $ext): string
    {
        return $hex.'-'.$width.'x'.$height.'.'.$ext;
    }

    /**
     * @return array{hex: string, width: int, height: int, variant: string, ext: string, base: string}|null
     *         variant: '' (1280 copy) · 'x' · 's1'…'s9'
     */
    public static function parse(mixed $name): ?array
    {
        if (! is_string($name) || preg_match('/^([a-f0-9]{32})-([1-9][0-9]{0,3})x([1-9][0-9]{0,4})(?:-(x|s[1-9]))?\.(webp|jpg|png)$/D', $name, $m) !== 1) {
            return null;
        }
        $width = (int) $m[2];
        $height = (int) $m[3];
        // the size in a name is that of the largest stored copy: no copy is wider than LARGE or taller than an upload may be
        if ($width > ImageSizes::LARGE || $height > self::MAX_HEIGHT) {
            return null;
        }
        $variant = $m[4];
        $plan = ImageSizes::plan($width, $height);
        if (($variant === 'x' && $plan['x'] === null) || ($variant !== '' && $variant !== 'x' && ! $plan['square'])) {
            return null;
        }

        return ['hex' => $m[1], 'width' => $width, 'height' => $height, 'variant' => $variant, 'ext' => $m[5], 'base' => self::baseName($m[1], $width, $height, $m[5])];
    }

    /**
     * @return string the reference when it is one (the address of a 1280 copy), else ''
     */
    public static function clean(mixed $value): string
    {
        return is_string($value) && self::nameOf($value) !== '' ? $value : '';
    }

    /**
     * @return string the base file name of a reference, else ''
     */
    public static function nameOf(string $url): string
    {
        if (! str_starts_with($url, self::PREFIX)) {
            return '';
        }
        $p = self::parse(substr($url, strlen(self::PREFIX)));

        return $p !== null && $p['variant'] === '' ? $p['base'] : '';
    }

    /**
     * Every file kept for a base name: the 1280 copy first, then the 2560 copy, then the nine squares.
     *
     * @return list<string>
     */
    public static function fileNames(string $base): array
    {
        $p = self::parse($base);
        if ($p === null || $p['variant'] !== '') {
            return [];
        }
        $stem = substr($base, 0, -strlen($p['ext']) - 1);
        $plan = ImageSizes::plan($p['width'], $p['height']);
        $out = [$base];
        if ($plan['x'] !== null) {
            $out[] = $stem.'-x.'.$p['ext'];
        }
        if ($plan['square']) {
            foreach (ImageSizes::FOCI as $f) {
                $out[] = $stem.'-s'.$f.'.'.$p['ext'];
            }
        }

        return $out;
    }

    /**
     * What a `<picture>` needs for a reference: the 1280 copy with its size, the width list for wide screens and the
     * square for narrow ones.
     *
     * @return array{src: string, width: int, height: int, srcset: string, has_square: bool, square_src: string, square_size: int}|null
     */
    public static function picture(mixed $ref, mixed $focus): ?array
    {
        $base = is_string($ref) ? self::nameOf($ref) : '';
        $p = $base !== '' ? self::parse($base) : null;
        if ($p === null) {
            return null;
        }
        $stem = self::PREFIX.substr($base, 0, -strlen($p['ext']) - 1);
        $plan = ImageSizes::plan($p['width'], $p['height']);

        return [
            'src' => self::PREFIX.$base,
            'width' => $plan['l'][0],
            'height' => $plan['l'][1],
            'srcset' => $plan['x'] !== null ? self::PREFIX.$base.' '.$plan['l'][0].'w, '.$stem.'-x.'.$p['ext'].' '.$plan['x'][0].'w' : '',
            'has_square' => $plan['square'],
            'square_src' => $plan['square'] ? $stem.'-s'.ImageSizes::focus($focus).'.'.$p['ext'] : '',
            'square_size' => ImageSizes::SQUARE,
        ];
    }

    /**
     * Every uploaded image named anywhere in a layout (any block, any field), base names in first-seen order.
     *
     * @return list<string>
     */
    public static function collect(mixed $config): array
    {
        $out = [];
        $walk = static function (mixed $v) use (&$walk, &$out): void {
            if (is_string($v)) {
                $name = self::nameOf($v);
                if ($name !== '' && ! in_array($name, $out, true)) {
                    $out[] = $name;
                }
            } elseif (is_array($v)) {
                foreach ($v as $x) {
                    $walk($x);
                }
            }
        };
        $walk($config);

        return $out;
    }

    /**
     * The layout with every reference whose files are gone replaced by '' (that place then shows the empty image note).
     *
     * @param  callable(string): bool  $exists  by base name
     */
    public static function dropMissing(mixed $config, callable $exists): mixed
    {
        if (is_string($config)) {
            $name = self::nameOf($config);

            return $name !== '' && ! $exists($name) ? '' : $config;
        }
        if (is_array($config)) {
            foreach ($config as $k => $v) {
                $config[$k] = self::dropMissing($v, $exists);
            }
        }

        return $config;
    }
}
