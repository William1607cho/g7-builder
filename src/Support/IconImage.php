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
 * - {@see normalize()}: where the server can decode images (Imagick, else GD for PNG and JPEG), the image is encoded
 *   again — metadata and anything after the image are gone. Where it cannot, only files that end exactly where their
 *   format says ({@see endsCleanly()}) are taken.
 * - {@see fileName()}: the server names the file from its content (32 hex of SHA-256 + type) — the same picture uploaded
 *   again is the same file.
 */
final class IconImage
{
    public const MAX_BYTES = 262144;

    public const MAX_SIDE = 512;

    /** type => [extensions, fileinfo content type, getimagesize type] */
    private const TYPES = [
        'png' => [['png'], 'image/png', IMAGETYPE_PNG],
        'jpg' => [['jpg', 'jpeg'], 'image/jpeg', IMAGETYPE_JPEG],
        'webp' => [['webp'], 'image/webp', IMAGETYPE_WEBP],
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
     * The bytes to store: the image encoded again when the server can, else the original when it ends cleanly.
     * Null when it cannot be taken (re-encoding failed, or no encoder and extra bytes after the image).
     */
    public static function normalize(string $bytes, string $type): ?string
    {
        if (self::canReencode($type)) {
            $out = self::reencode($bytes, $type);
            if ($out === null) {
                return null;
            }
            // the result must still be the same kind of image within the limits
            return self::inspect($out, $type)['ok'] ? $out : null;
        }

        return self::endsCleanly($bytes, $type) ? $bytes : null;
    }

    public static function canReencode(string $type): bool
    {
        if (class_exists(\Imagick::class)) {
            try {
                return \Imagick::queryFormats(['png' => 'PNG', 'jpg' => 'JPEG', 'webp' => 'WEBP'][$type] ?? 'NONE') !== [];
            } catch (Throwable) {
                return false;
            }
        }

        return function_exists('imagecreatefromstring') && in_array($type, ['png', 'jpg'], true);
    }

    /**
     * True when the bytes end exactly where the format says: PNG at the end of its IEND chunk, JPEG at its end marker,
     * WebP at the length its RIFF header gives.
     */
    public static function endsCleanly(string $bytes, string $type): bool
    {
        return match ($type) {
            'png' => strlen($bytes) >= 20 && substr($bytes, -12) === "\x00\x00\x00\x00IEND\xAE\x42\x60\x82",
            'jpg' => strlen($bytes) >= 4 && substr($bytes, -2) === "\xFF\xD9",
            'webp' => strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP'
                && unpack('V', substr($bytes, 4, 4))[1] + 8 === strlen($bytes),
            default => false,
        };
    }

    public static function fileName(string $bytes, string $type): string
    {
        return substr(hash('sha256', $bytes), 0, 32).'.'.$type;
    }

    private static function reencode(string $bytes, string $type): ?string
    {
        try {
            if (class_exists(\Imagick::class)) {
                $im = new \Imagick;
                // the decoder is named, not guessed from the bytes (the type was already checked three ways)
                $im->readImageBlob($bytes, ['png' => 'PNG', 'jpg' => 'JPEG', 'webp' => 'WEBP'][$type].':icon');
                if ($im->getNumberImages() !== 1) {
                    return null;
                }
                $im->stripImage();
                $im->setImageFormat(['png' => 'PNG', 'jpg' => 'JPEG', 'webp' => 'WEBP'][$type]);
                $out = $im->getImageBlob();
                $im->clear();

                return $out !== '' ? $out : null;
            }

            $img = @imagecreatefromstring($bytes);
            if ($img === false) {
                return null;
            }
            ob_start();
            $ok = $type === 'png' ? imagepng($img) : imagejpeg($img, null, 90);
            $out = (string) ob_get_clean();

            return $ok && $out !== '' ? $out : null;
        } catch (Throwable) {
            return null;
        }
    }
}
