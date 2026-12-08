<?php

namespace Plugins\G7\Builder\Support;

use finfo;

/**
 * Checks for an uploaded image — no HTTP, DB or storage here, and no pixel is decoded.
 *
 * - Taken: PNG, WebP and JPEG only. The file name extension, the file's own header ({@see ImageHeader}), the content
 *   type read from the bytes (fileinfo) and the image header type and size (getimagesize) must all agree.
 * - Refused: SVG and every other format, moving images (APNG, animated WebP), anything after the end of the image,
 *   more than {@see MAX_BYTES}, more than {@see MAX_PIXELS} pixels for a JPEG or {@see MAX_PIXELS_WHOLE} for a PNG or
 *   WebP by the header (a small file that claims a huge picture never reaches a decoder).
 */
final class ImageUpload
{
    public const MAX_BYTES = 5242880;

    /** Largest picture taken, by type: a JPEG is decoded at a reduced size, PNG and WebP are decoded whole */
    public const MAX_PIXELS = 40000000;

    public const MAX_PIXELS_WHOLE = 20000000;

    /** type => [extensions, fileinfo content type, getimagesize type] */
    private const TYPES = [
        'png' => [['png'], 'image/png', IMAGETYPE_PNG],
        'jpg' => [['jpg', 'jpeg'], 'image/jpeg', IMAGETYPE_JPEG],
        'webp' => [['webp'], 'image/webp', IMAGETYPE_WEBP],
    ];

    /** Pixel limit of a type (png · jpg · webp) */
    public static function maxPixels(string $type): int
    {
        return $type === 'jpg' ? self::MAX_PIXELS : self::MAX_PIXELS_WHOLE;
    }

    /**
     * @return array{ok: bool, reason: string|null, type: string|null, width: int, height: int, orientation: int}
     *         reason: empty · too_large · type · content · mismatch · animated · trailing · too_many_pixels;
     *         width × height: as shown (a picture stored on its side is reported upright); orientation: 1–8 as stored
     */
    public static function inspect(string $bytes, string $extension): array
    {
        $fail = static fn (string $why): array => ['ok' => false, 'reason' => $why, 'type' => null, 'width' => 0, 'height' => 0, 'orientation' => 1];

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

        $head = ImageHeader::read($bytes);
        if ($head === null) {
            return $fail('content');
        }
        if ($head['type'] !== $type) {
            return $fail('mismatch');
        }
        if ($head['animated']) {
            return $fail('animated');
        }
        if ($head['trailing']) {
            return $fail('trailing');
        }
        // int overflow cannot happen: each side is at most 2^32 and PHP ints are 64 bit
        if ($head['width'] * $head['height'] > self::maxPixels($type)) {
            return $fail('too_many_pixels');
        }

        // the two library readers must see the same kind and size of image (neither decodes pixels)
        [, $mime, $imageType] = self::TYPES[$type];
        $info = @getimagesizefromstring($bytes);
        if ((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime || ! is_array($info) || ($info[2] ?? null) !== $imageType
            || (int) ($info[0] ?? 0) !== $head['width'] || (int) ($info[1] ?? 0) !== $head['height']) {
            return $fail('content');
        }

        // a camera may store the picture turned on its side: the size reported is the size as shown
        $turned = $head['orientation'] >= 5;

        return [
            'ok' => true, 'reason' => null, 'type' => $type,
            'width' => $turned ? $head['height'] : $head['width'], 'height' => $turned ? $head['width'] : $head['height'],
            'orientation' => $head['orientation'],
        ];
    }
}
