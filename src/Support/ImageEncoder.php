<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Schema\ImageSizes;
use Throwable;

/**
 * Makes the stored copies of an uploaded image with the server's image library (Imagick, else GD).
 *
 * - The picture is decoded once, reduced to the largest copy and turned upright (camera orientation); every other copy
 *   is made from that one. Nothing is made larger than the original.
 * - The Imagick path takes at most {@see IMAGICK_MEMORY} of the library's memory for one upload; a picture that needs
 *   more is not converted (null, like a server without a library for it).
 * - Stored as WebP when the server can write WebP, else in the type that was uploaded. Quality {@see QUALITY}.
 * - Every copy is a new encoding: metadata (camera, place, colour profile, comments) is not carried over.
 * - A JPEG is decoded at a reduced size straight away when the library can, so a very large photo does not need its
 *   full size in memory.
 */
final class ImageEncoder
{
    public const QUALITY = 82;

    /** Largest picture the GD path decodes (about 5 bytes a pixel, counted against PHP's memory limit) */
    public const GD_MAX_PIXELS = 12000000;

    /** What the GD path counts for a decoded pixel, and what it leaves for everything else in the request */
    public const GD_BYTES_PER_PIXEL = 5;

    public const GD_SPARE_BYTES = 33554432;

    /** The most the Imagick path may hold for one upload; nothing is moved to mapped files or to disk instead */
    public const IMAGICK_MEMORY = 536870912;

    private const FORMAT = ['png' => 'PNG', 'jpg' => 'JPEG', 'webp' => 'WEBP'];

    /**
     * @param  array{l: array{0: int, 1: int}, x: array{0: int, 1: int}|null, square: bool, source: array{0: int, 1: int}}  $plan
     * @param  int  $orientation  1–8 as stored in the file (1 = upright)
     * @return array{ext: string, files: array<string, string>}|null  null: no library on this server can do it
     */
    public static function make(string $bytes, string $type, array $plan, int $orientation = 1): ?array
    {
        $how = self::support($type);
        if ($how === null) {
            return null;
        }
        [$library, $ext] = $how;
        if ($library === 'gd') {
            // GD decodes the whole picture inside PHP's own memory limit: a very large one is left to a server with Imagick
            $head = ImageHeader::read($bytes);
            if ($head === null || ! self::gdRoom($head['width'] * $head['height'], $orientation, self::memoryLimit(), memory_get_usage(true))) {
                return null;
            }
        }

        $files = $library === 'imagick' ? self::imagick($bytes, $type, $ext, $plan, $orientation) : self::gd($bytes, $ext, $plan, $orientation);

        return $files === null ? null : ['ext' => $ext, 'files' => $files];
    }

    /**
     * Whether the GD path can decode a picture of `$pixels` inside PHP's memory limit — arithmetic only.
     * A picture that has to be turned or mirrored needs a second full copy while that is done.
     *
     * @param  int  $limit  PHP's memory limit in bytes; 0 or less: none
     * @param  int  $used  bytes this request holds already
     */
    public static function gdRoom(int $pixels, int $orientation, int $limit, int $used): bool
    {
        $copies = $orientation >= 2 && $orientation <= 8 ? 2 : 1;
        if ($pixels < 1 || $pixels * $copies > self::GD_MAX_PIXELS) {
            return false;
        }

        // the decoded picture, its copy while turning, and the largest stored copy made from it
        return $limit <= 0 || $pixels * ($copies + 1) * self::GD_BYTES_PER_PIXEL + self::GD_SPARE_BYTES <= $limit - $used;
    }

    /** PHP's memory limit in bytes (0: none) */
    public static function memoryLimit(?string $value = null): int
    {
        $value = trim($value ?? (string) ini_get('memory_limit'));
        if ($value === '' || preg_match('/^(-?\d+)\s*([kmg]?)$/i', $value, $m) !== 1) {
            return 0;
        }

        return max(0, (int) $m[1]) * [1, 'k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower($m[2]) === '' ? 0 : strtolower($m[2])];
    }

    /**
     * Which library handles an upload of this type and what it stores: [imagick|gd, webp|<type>], or null.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function support(string $type): ?array
    {
        if (! isset(self::FORMAT[$type])) {
            return null;
        }
        if (class_exists(\Imagick::class)) {
            try {
                if (\Imagick::queryFormats(self::FORMAT[$type]) !== []) {
                    return ['imagick', \Imagick::queryFormats('WEBP') !== [] ? 'webp' : $type];
                }
            } catch (Throwable) {
                // fall through to GD
            }
        }
        if (function_exists('imagecreatefromstring') && function_exists('imagetypes') && self::gdHas($type)) {
            return ['gd', self::gdHas('webp') ? 'webp' : $type];
        }

        return null;
    }

    private static function gdHas(string $type): bool
    {
        // GD constants exist only with GD loaded — looked up by name
        [$flag, $fn] = ['png' => ['IMG_PNG', 'imagepng'], 'jpg' => ['IMG_JPG', 'imagejpeg'], 'webp' => ['IMG_WEBP', 'imagewebp']][$type];

        return function_exists($fn) && defined($flag) && (imagetypes() & (int) constant($flag)) !== 0;
    }

    /**
     * @param  array{l: array{0: int, 1: int}, x: array{0: int, 1: int}|null, square: bool, source: array{0: int, 1: int}}  $plan
     * @return array<string, string>|null  null: more memory needed than one upload may take
     */
    private static function imagick(string $bytes, string $type, string $ext, array $plan, int $orientation): ?array
    {
        [$sw, $sh] = $plan['source'];
        // the library's own memory is outside PHP's memory limit: bounded here for this upload, and nothing spills
        // to mapped files or to disk (a picture that needs more fails). The limits are per process, so the ones
        // found are put back afterwards.
        $limits = [\Imagick::RESOURCETYPE_MEMORY => self::IMAGICK_MEMORY, \Imagick::RESOURCETYPE_MAP => 0, \Imagick::RESOURCETYPE_DISK => 0];
        $found = [];
        $im = null;
        try {
            foreach ($limits as $kind => $most) {
                $was = \Imagick::getResourceLimit($kind);
                $found[$kind] = $was;
                \Imagick::setResourceLimit($kind, self::limitFor($was, $most));
            }
            $im = new \Imagick;
            if ($type === 'jpg') {
                // ask the JPEG reader for a reduced decode (it picks 1/2, 1/4 or 1/8, never below this size)
                $turned = $orientation >= 5;
                $im->setOption('jpeg:size', ($turned ? $sh : $sw).'x'.($turned ? $sw : $sh));
            }
            // the type was checked before; what the library actually read is checked again
            $im->readImageBlob($bytes, self::FORMAT[$type].':image');
            if ($im->getNumberImages() !== 1) {
                throw new \RuntimeException('frames');
            }
            if (strtoupper($im->getImageFormat()) !== self::FORMAT[$type]) {
                throw new \RuntimeException('format');
            }
            $im->stripImage();
            // reduced to the largest copy as it is stored, and only then turned upright: the full picture is never
            // held twice
            [$rw, $rh] = $orientation >= 5 ? [$sh, $sw] : [$sw, $sh];
            if ($im->getImageWidth() !== $rw || $im->getImageHeight() !== $rh) {
                $im->resizeImage($rw, $rh, \Imagick::FILTER_LANCZOS, 1);
            }
            self::uprightImagick($im, $orientation);
            $im->setImagePage(0, 0, 0, 0);
            if ($im->getImageWidth() !== $sw || $im->getImageHeight() !== $sh) {
                throw new \RuntimeException('size');
            }

            // no full copy is made: the squares are cut out of the picture, the largest copy is the picture itself,
            // and the 1280 copy is the picture made smaller last
            $squares = [];
            if ($plan['square']) {
                foreach (ImageSizes::FOCI as $f) {
                    [$x, $y, $side] = ImageSizes::cropBox($sw, $sh, $f);
                    $part = $im->getImageRegion($side, $side, $x, $y);
                    try {
                        $part->setImagePage(0, 0, 0, 0);
                        if ($side !== ImageSizes::SQUARE) {
                            $part->resizeImage(ImageSizes::SQUARE, ImageSizes::SQUARE, \Imagick::FILTER_LANCZOS, 1);
                        }
                        $squares['s'.$f] = self::imagickBytes($part, $ext);
                    } finally {
                        $part->clear();
                    }
                }
            }
            $large = $plan['x'] !== null ? ['x' => self::imagickBytes($im, $ext)] : [];
            if ($plan['l'] !== [$sw, $sh]) {
                $im->resizeImage($plan['l'][0], $plan['l'][1], \Imagick::FILTER_LANCZOS, 1);
            }

            return ['l' => self::imagickBytes($im, $ext)] + $large + $squares;
        } catch (\ImagickException $e) {
            // the picture needs more memory than one upload may take: this server cannot convert it
            // (the library's codes for a resource limit and for its pixel cache, as warning, error or fatal error)
            if (in_array($e->getCode(), [300, 345, 400, 445, 700, 745], true)) {
                return null;
            }

            throw $e;
        } finally {
            // every limit is put back, whatever else fails here
            try {
                $im?->clear();
            } catch (Throwable) {
                // nothing more to free
            }
            foreach ($found as $kind => $was) {
                try {
                    \Imagick::setResourceLimit($kind, self::limitBack($was));
                } catch (Throwable) {
                    // go on with the others
                }
            }
        }
    }

    /**
     * The limit to set for one upload: `$most`, or the limit found when that is lower. A limit found as "none"
     * (reported as a negative number or as one beyond what an int holds) counts as higher than any.
     */
    public static function limitFor(int|float $found, int $most): int
    {
        return $found < 0 || $found > $most ? $most : (int) $found;
    }

    /** The limit found, as it is given back to the library ("none" as the largest number it takes). */
    public static function limitBack(int|float $found): int
    {
        return $found < 0 || $found >= PHP_INT_MAX ? PHP_INT_MAX : (int) $found;
    }

    /** The picture as it is now, encoded in the stored type (the picture itself is left as it is). */
    private static function imagickBytes(\Imagick $im, string $ext): string
    {
        $im->stripImage();
        $im->setImageFormat(self::FORMAT[$ext]);
        $im->setImageCompressionQuality(self::QUALITY);
        $blob = $im->getImageBlob();
        if ($blob === '') {
            throw new \RuntimeException('encode');
        }

        return $blob;
    }

    private static function uprightImagick(\Imagick $im, int $orientation): void
    {
        $none = new \ImagickPixel('none');
        match ($orientation) {
            2 => $im->flopImage(),
            3 => $im->rotateImage($none, 180),
            4 => $im->flipImage(),
            5 => $im->transposeImage(),
            6 => $im->rotateImage($none, 90),
            7 => $im->transverseImage(),
            8 => $im->rotateImage($none, 270),
            default => null,
        };
        $im->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
    }

    /**
     * @param  array{l: array{0: int, 1: int}, x: array{0: int, 1: int}|null, square: bool, source: array{0: int, 1: int}}  $plan
     * @return array<string, string>
     */
    private static function gd(string $bytes, string $ext, array $plan, int $orientation): array
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            throw new \RuntimeException('decode');
        }
        $img = self::uprightGd($img, $orientation);
        [$sw, $sh] = $plan['source'];
        $source = self::gdPart($img, [0, 0, imagesx($img), imagesy($img)], [$sw, $sh]);
        unset($img);

        $out = ['l' => self::gdBytes(self::gdPart($source, [0, 0, $sw, $sh], $plan['l']), $ext)];
        if ($plan['x'] !== null) {
            $out['x'] = self::gdBytes($source, $ext);
        }
        if ($plan['square']) {
            foreach (ImageSizes::FOCI as $f) {
                [$x, $y, $side] = ImageSizes::cropBox($sw, $sh, $f);
                $out['s'.$f] = self::gdBytes(self::gdPart($source, [$x, $y, $side, $side], [ImageSizes::SQUARE, ImageSizes::SQUARE]), $ext);
            }
        }

        return $out;
    }

    /**
     * @param  array{0: int, 1: int, 2: int, 3: int}  $from  left, top, width, height
     * @param  array{0: int, 1: int}  $size
     */
    private static function gdPart(\GdImage $src, array $from, array $size): \GdImage
    {
        $dst = imagecreatetruecolor($size[0], $size[1]);
        if ($dst === false) {
            throw new \RuntimeException('canvas');
        }
        // keep transparency (PNG and WebP)
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, $from[0], $from[1], $size[0], $size[1], $from[2], $from[3]);

        return $dst;
    }

    private static function gdBytes(\GdImage $img, string $ext): string
    {
        $level = ob_get_level();
        ob_start();
        try {
            $ok = match ($ext) {
                'png' => imagepng($img),
                'webp' => imagewebp($img, null, self::QUALITY),
                default => imagejpeg($img, null, self::QUALITY),
            };
            $out = (string) ob_get_contents();
        } finally {
            // never leave the buffer open
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
        if (! $ok || $out === '') {
            throw new \RuntimeException('encode');
        }

        return $out;
    }

    private static function uprightGd(\GdImage $img, int $orientation): \GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($img, in_array($orientation, [2, 5], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
        }
        // imagerotate turns anticlockwise
        $angle = [3 => 180, 5 => 90, 6 => 270, 7 => 90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0) {
            $turned = imagerotate($img, $angle, 0);
            if ($turned === false) {
                throw new \RuntimeException('rotate');
            }

            return $turned;
        }

        return $img;
    }
}
