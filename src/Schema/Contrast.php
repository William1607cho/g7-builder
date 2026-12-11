<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Picks the letter tone for a background colour — pure functions.
 *
 * On a section with a background colour the letters use neither the template's accent colour nor its dark mode colours,
 * but white or black, whichever contrasts more (WCAG relative luminance) — a title in the accent colour would vanish on
 * a background of the same colour. One of the two always reaches 4.5:1.
 */
final class Contrast
{
    public const ON_DARK = 'on-dark';

    public const ON_LIGHT = 'on-light';

    /**
     * @param  string  $hex  `#rrggbb`, or an empty string
     * @return string|null null without a background, else ON_DARK (white letters) or ON_LIGHT (black letters)
     */
    public static function toneFor(string $hex): ?string
    {
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/iD', $hex, $m) !== 1) {
            return null;
        }

        $l = 0.2126 * self::channel($m[1]) + 0.7152 * self::channel($m[2]) + 0.0722 * self::channel($m[3]);
        $whiteContrast = 1.05 / ($l + 0.05);
        $blackContrast = ($l + 0.05) / 0.05;

        return $whiteContrast >= $blackContrast ? self::ON_DARK : self::ON_LIGHT;
    }

    /**
     * Contrast ratio of white letters on a black layer (opacity `$alpha`, 0–1) over the brightest photo there is (white):
     * the layer is blended in sRGB, as browsers do, and the gray that gives is compared with white (WCAG). Any darker
     * photo gives more contrast, so this is the lowest it can be.
     */
    public static function whiteOnOverlay(float $alpha): float
    {
        $alpha = max(0.0, min(1.0, $alpha));
        $gray = (1.0 - $alpha) * 255.0;
        $l = self::linear($gray / 255.0);
        $l = 0.2126 * $l + 0.7152 * $l + 0.0722 * $l;

        return 1.05 / ($l + 0.05);
    }

    private static function channel(string $hex): float
    {
        return self::linear(hexdec($hex) / 255);
    }

    private static function linear(float $c): float
    {
        return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }
}
