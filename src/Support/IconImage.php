<?php

namespace Plugins\G7\Builder\Support;

use finfo;
use Throwable;

/**
 * Checks for an uploaded icon — no HTTP, DB or storage here.
 *
 * - Taken: PNG, WebP and JPEG only. The file name extension, the content type read from the bytes (fileinfo) and the
 *   image header type (getimagesize) must all agree. SVG and every other format are refused.
 * - At most {@see MAX_BYTES} and {@see MAX_SIDE} × {@see MAX_SIDE} pixels.
 * - {@see normalize()}: every taken file is decoded and encoded again (Imagick, else GD) — metadata, extra chunks and
 *   anything after the image are gone, and only one frame is kept. A type the server cannot encode again is refused
 *   (reason `unsupported`); the original bytes are never stored.
 * - {@see fileName()}: the server names the file from its content (32 hex of SHA-256 + type) — the same picture uploaded
 *   again is the same file.
 */
final class IconImage
{
    public const MAX_BYTES = 262144;

    public const MAX_SIDE = 512;

    /** type => [extensions, fileinfo content type, getimagesize type, encoder format name] */
    private const TYPES = [
        'png' => [['png'], 'image/png', IMAGETYPE_PNG, 'PNG'],
        'jpg' => [['jpg', 'jpeg'], 'image/jpeg', IMAGETYPE_JPEG, 'JPEG'],
        'webp' => [['webp'], 'image/webp', IMAGETYPE_WEBP, 'WEBP'],
    ];

    /**
     * @return array{ok: bool, reason: string|null, type: string|null, width: int, height: int}
     *         reason: empty · too_large · type · content · mismatch · too_wide
     */
    public static function inspect(string $bytes, string $extension): array
    {
        $fail = static fn (string $why): array => ['ok' => false, 'reason' => $why, 'type' => null, 'width' => 0, 'height' => 0];

        if ($bytes === '') {
            return $fail('empty');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            return $fail('too_large');
        }

        $ext = strtolower($extension);
        $type = null;
        foreach (self::TYPES as $t => [$exts]) {
            if (in_array($ext, $exts, true)) {
                $type = $t;
            }
        }
        if ($type === null) {
            return $fail('type');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $info = @getimagesizefromstring($bytes);
        $found = null;
        foreach (self::TYPES as $t => [, $m, $it]) {
            if ($mime === $m && is_array($info) && ($info[2] ?? null) === $it) {
                $found = $t;
            }
        }
        if ($found === null) {
            return $fail('content');
        }
        if ($found !== $type) {
            return $fail('mismatch');
        }

        $w = (int) ($info[0] ?? 0);
        $h = (int) ($info[1] ?? 0);
        if ($w < 1 || $h < 1 || $w > self::MAX_SIDE || $h > self::MAX_SIDE) {
            return $fail('too_wide');
        }

        return ['ok' => true, 'reason' => null, 'type' => $type, 'width' => $w, 'height' => $h];
    }

    /**
     * The bytes to store: the image decoded and encoded again. `$encode` (bytes, type → bytes or null) replaces the
     * server encoder in tests.
     *
     * @return array{bytes: string|null, reason: string|null} reason: unsupported (no encoder for the type) ·
     *         content (cannot decode, or the result is not the same kind of image) · too_large (the result is over the limits)
     */
    public static function normalize(string $bytes, string $type, ?callable $encode = null): array
    {
        if ($encode === null) {
            $encoder = self::encoder($type);
            if ($encoder === null) {
                return ['bytes' => null, 'reason' => 'unsupported'];
            }
            $encode = static fn (string $b, string $t): ?string => self::reencode($b, $t, $encoder);
        }

        $out = $encode($bytes, $type);
        if (! is_string($out) || $out === '') {
            return ['bytes' => null, 'reason' => 'content'];
        }
        $check = self::inspect($out, $type);
        if (! $check['ok']) {
            return ['bytes' => null, 'reason' => in_array($check['reason'], ['too_large', 'too_wide'], true) ? 'too_large' : 'content'];
        }

        return ['bytes' => $out, 'reason' => null];
    }

    /**
     * Which encoder the server has for the type: `imagick` when Imagick reads and writes the format, else `gd` when GD
     * does, else null.
     */
    public static function encoder(string $type): ?string
    {
        $format = self::TYPES[$type][3] ?? null;
        if ($format === null) {
            return null;
        }
        if (class_exists(\Imagick::class)) {
            try {
                if (\Imagick::queryFormats($format) !== []) {
                    return 'imagick';
                }
            } catch (Throwable) {
                // fall through to GD
            }
        }
        // GD constants exist only with GD loaded — looked up by name
        $gd = ['png' => ['IMG_PNG', 'imagepng'], 'jpg' => ['IMG_JPG', 'imagejpeg'], 'webp' => ['IMG_WEBP', 'imagewebp']][$type];
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagetypes') || ! function_exists($gd[1]) || ! defined($gd[0])) {
            return null;
        }

        return (imagetypes() & (int) constant($gd[0])) !== 0 ? 'gd' : null;
    }

    public static function fileName(string $bytes, string $type): string
    {
        return substr(hash('sha256', $bytes), 0, 32).'.'.$type;
    }

    private static function reencode(string $bytes, string $type, string $encoder): ?string
    {
        $format = self::TYPES[$type][3];
        try {
            if ($encoder === 'imagick') {
                $im = new \Imagick;
                // the decoder is named, not guessed from the bytes (the type was already checked three ways)
                $im->readImageBlob($bytes, $format.':icon');
                if ($im->getNumberImages() !== 1) {
                    return null;
                }
                $im->stripImage();
                $im->setImageFormat($format);
                $out = $im->getImageBlob();
                $im->clear();

                return $out !== '' ? $out : null;
            }

            $img = @imagecreatefromstring($bytes);
            if ($img === false) {
                return null;
            }
            // keep transparency (PNG and WebP)
            imagealphablending($img, false);
            imagesavealpha($img, true);
            $level = ob_get_level();
            ob_start();
            try {
                $ok = match ($type) {
                    'png' => imagepng($img),
                    'webp' => imagewebp($img, null, 90),
                    default => imagejpeg($img, null, 90),
                };
                $out = (string) ob_get_contents();
            } finally {
                // never leave the buffer open (a warning turned into an exception would otherwise leak into the response)
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }

            return $ok && $out !== '' ? $out : null;
        } catch (Throwable) {
            return null;
        }
    }
}
