<?php

namespace Plugins\G7\Builder\Support;

/**
 * Reads what an image file says about itself without decoding any pixels — pure functions on the bytes.
 *
 * PNG, JPEG and WebP only. The result tells the type, the width and height written in the header, whether the file is
 * a moving image (APNG, animated WebP) and whether anything follows the end of the image.
 * A file whose structure cannot be followed to its end is not an image here (null).
 */
final class ImageHeader
{
    private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    /**
     * @return array{type: string, width: int, height: int, animated: bool, trailing: bool, orientation: int, whole: bool}|null
     */
    public static function read(string $bytes): ?array
    {
        if (str_starts_with($bytes, self::PNG_SIGNATURE)) {
            return self::png($bytes);
        }
        if (str_starts_with($bytes, "\xFF\xD8")) {
            return self::jpeg($bytes);
        }
        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return self::webp($bytes);
        }

        return null;
    }

    /**
     * @return array{type: string, width: int, height: int, animated: bool, trailing: bool, orientation: int, whole: bool}|null
     */
    private static function png(string $b): ?array
    {
        $len = strlen($b);
        $at = 8;
        $width = $height = 0;
        $animated = false;
        $first = true;

        while ($at + 12 <= $len) {
            $size = self::u32be($b, $at);
            $type = substr($b, $at + 4, 4);
            if ($size > $len - $at - 12) {
                return null;
            }
            if ($first) {
                if ($type !== 'IHDR' || $size !== 13) {
                    return null;
                }
                $width = self::u32be($b, $at + 8);
                $height = self::u32be($b, $at + 12);
                $first = false;
            } elseif ($type === 'acTL') {
                $animated = true;
            } elseif ($type === 'IEND') {
                $end = $at + 12 + $size;

                return self::result('png', $width, $height, $animated, $end !== $len);
            }
            $at += 12 + $size;
        }

        return null;
    }

    /**
     * @return array{type: string, width: int, height: int, animated: bool, trailing: bool, orientation: int, whole: bool}|null
     */
    private static function jpeg(string $b): ?array
    {
        $len = strlen($b);
        $at = 2;
        $width = $height = 0;
        $orientation = 1;
        $sequential = true;
        $components = 0;
        $frames = 0;
        $scans = 0;

        while ($at + 2 <= $len) {
            if ($b[$at] !== "\xFF") {
                return null;
            }
            $marker = ord($b[$at + 1]);
            if ($marker === 0xFF) {
                // fill byte before a marker
                $at++;

                continue;
            }
            if ($marker === 0xD9) {
                return $width > 0 ? self::result('jpg', $width, $height, false, $at + 2 !== $len, $orientation, $sequential) : null;
            }
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $at += 2;

                continue;
            }
            if ($at + 4 > $len) {
                return null;
            }
            $size = (ord($b[$at + 2]) << 8) | ord($b[$at + 3]);
            if ($size < 2 || $at + 2 + $size > $len) {
                return null;
            }
            // start of frame (every kind but the table markers C4, C8, CC): precision, height, width
            if ($marker >= 0xC0 && $marker <= 0xCF && ! in_array($marker, [0xC4, 0xC8, 0xCC], true)) {
                if ($size < 7) {
                    return null;
                }
                $height = (ord($b[$at + 5]) << 8) | ord($b[$at + 6]);
                $width = (ord($b[$at + 7]) << 8) | ord($b[$at + 8]);
                // only a baseline or extended sequential frame (C0, C1) can be decoded at a reduced size without
                // holding the whole picture; one frame of any other kind makes the file a whole-picture decode
                $frames++;
                $sequential = $sequential && ($marker === 0xC0 || $marker === 0xC1) && $frames === 1;
                $components = $size >= 8 ? ord($b[$at + 9]) : 0;
            } elseif ($marker === 0xDA) {
                // a scan that does not carry every component of the frame, or a second scan: the picture comes in
                // several passes, and a decoder holds all of it
                $scans++;
                $sequential = $sequential && $scans === 1 && $size >= 3 && $components > 0 && ord($b[$at + 4]) === $components;
            } elseif ($marker === 0xE1 && $orientation === 1) {
                $orientation = self::exifOrientation(substr($b, $at + 4, $size - 2));
            }
            $at += 2 + $size;
            if ($marker === 0xDA) {
                // scan data: runs to the next marker that is not a stuffed zero or a restart marker
                while (true) {
                    $ff = strpos($b, "\xFF", $at);
                    if ($ff === false || $ff + 1 >= $len) {
                        return null;
                    }
                    $next = ord($b[$ff + 1]);
                    if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7) || $next === 0xFF) {
                        $at = $ff + ($next === 0xFF ? 1 : 2);

                        continue;
                    }
                    $at = $ff;

                    break;
                }
            }
        }

        return null;
    }

    /**
     * @return array{type: string, width: int, height: int, animated: bool, trailing: bool, orientation: int, whole: bool}|null
     */
    private static function webp(string $b): ?array
    {
        $len = strlen($b);
        if ($len < 20) {
            return null;
        }
        $end = 8 + self::u32le($b, 4);
        if ($end > $len || $end < 20) {
            return null;
        }
        $at = 12;
        $width = $height = 0;
        $animated = false;
        $first = true;

        while ($at + 8 <= $end) {
            $type = substr($b, $at, 4);
            $size = self::u32le($b, $at + 4);
            $data = $at + 8;
            if ($size > $end - $data) {
                return null;
            }
            if ($first) {
                if ($type === 'VP8X' && $size >= 10) {
                    $animated = (ord($b[$data]) & 0x02) !== 0;
                    $width = 1 + (ord($b[$data + 4]) | (ord($b[$data + 5]) << 8) | (ord($b[$data + 6]) << 16));
                    $height = 1 + (ord($b[$data + 7]) | (ord($b[$data + 8]) << 8) | (ord($b[$data + 9]) << 16));
                } elseif ($type === 'VP8 ' && $size >= 10 && substr($b, $data + 3, 3) === "\x9D\x01\x2A") {
                    $width = (ord($b[$data + 6]) | (ord($b[$data + 7]) << 8)) & 0x3FFF;
                    $height = (ord($b[$data + 8]) | (ord($b[$data + 9]) << 8)) & 0x3FFF;
                } elseif ($type === 'VP8L' && $size >= 5 && $b[$data] === "\x2F") {
                    $bits = self::u32le($b, $data + 1);
                    $width = 1 + ($bits & 0x3FFF);
                    $height = 1 + (($bits >> 14) & 0x3FFF);
                } else {
                    return null;
                }
                $first = false;
            } elseif ($type === 'ANIM' || $type === 'ANMF') {
                $animated = true;
            }
            $at = $data + $size + ($size & 1);
        }

        if ($first || $width < 1 || $height < 1) {
            return null;
        }

        return self::result('webp', $width, $height, $animated, $end !== $len);
    }

    /**
     * The orientation a camera wrote into an Exif block (1–8; 1 = as stored). Anything unreadable is 1.
     */
    private static function exifOrientation(string $app1): int
    {
        if (! str_starts_with($app1, "Exif\0\0") || strlen($app1) < 20) {
            return 1;
        }
        $t = substr($app1, 6);
        $le = str_starts_with($t, "II*\0");
        if (! $le && ! str_starts_with($t, "MM\0*")) {
            return 1;
        }
        $u16 = static fn (int $at): int => $le ? ord($t[$at]) | (ord($t[$at + 1]) << 8) : (ord($t[$at]) << 8) | ord($t[$at + 1]);
        $ifd = $le ? self::u32le($t, 4) : self::u32be($t, 4);
        if ($ifd < 8 || $ifd + 2 > strlen($t)) {
            return 1;
        }
        $count = min($u16($ifd), 64);
        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + 12 * $i;
            if ($entry + 12 > strlen($t)) {
                break;
            }
            if ($u16($entry) === 0x0112 && $u16($entry + 2) === 3) {
                $value = $u16($entry + 8);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    /**
     * @return array{type: string, width: int, height: int, animated: bool, trailing: bool, orientation: int, whole: bool}|null
     *         whole: a decoder has to hold the whole picture (every PNG and WebP, and a JPEG that is decoded in passes)
     */
    private static function result(string $type, int $width, int $height, bool $animated, bool $trailing, int $orientation = 1, bool $sequential = false): ?array
    {
        if ($width < 1 || $height < 1) {
            return null;
        }

        return [
            'type' => $type, 'width' => $width, 'height' => $height, 'animated' => $animated, 'trailing' => $trailing,
            'orientation' => $orientation, 'whole' => ! $sequential,
        ];
    }

    private static function u32be(string $b, int $at): int
    {
        return (ord($b[$at]) << 24) | (ord($b[$at + 1]) << 16) | (ord($b[$at + 2]) << 8) | ord($b[$at + 3]);
    }

    private static function u32le(string $b, int $at): int
    {
        return ord($b[$at]) | (ord($b[$at + 1]) << 8) | (ord($b[$at + 2]) << 16) | (ord($b[$at + 3]) << 24);
    }
}
