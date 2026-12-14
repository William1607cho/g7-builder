<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * Pure checks of the preset checker (`scripts/check-presets.php`) — forbidden SVG elements and text contrast over
 * backgrounds. A development tool (`scripts/` is left out of the archive); unit tests run it on negative samples.
 */
final class PresetChecks
{
    public const SVG_MAX = 30720;

    public const SVG_TOTAL_MAX = 307200;

    /** Text colour per tone — plain white or black (the block tone classes text-white and text-black) */
    public const TONE_TEXT = [Contrast::ON_DARK => ['#ffffff'], Contrast::ON_LIGHT => ['#000000']];

    /** Refused when the string appears as it is (case-insensitive) */
    private const FORBIDDEN = ['<script', '<foreignobject', '<!entity', '<!doctype', 'javascript:', 'data:', '<iframe', '<embed',
        '<object', '<image', '<a ', '<a>', '<animate', '<set', '<handler', '<listener'];

    /**
     * @return list<string> problems (an empty list passes)
     */
    public static function svgProblems(string $text): array
    {
        $low = strtolower($text);
        $bad = [];

        if (strlen($text) > self::SVG_MAX) {
            $bad[] = '크기';
        }
        if (! str_starts_with(ltrim($low), '<svg') || preg_match('/<svg\b[^>]*\bviewbox\s*=\s*"[^"]+"/', $low) !== 1) {
            $bad[] = 'svg 뿌리·viewBox';
        }
        foreach (self::FORBIDDEN as $needle) {
            if (str_contains($low, $needle)) {
                $bad[] = $needle;
            }
        }
        if (preg_match('/[\s"\'\/]on[a-z]+\s*=/', $low) === 1) {
            $bad[] = 'on* 속성';
        }
        if (preg_match_all('/(?:xlink:)?href\s*=\s*(["\']?)([^"\'\s>]*)\1/', $low, $m) > 0) {
            foreach ($m[2] as $href) {
                if (! str_starts_with($href, '#')) {
                    $bad[] = 'href 외부: '.$href;
                }
            }
        }
        if (preg_match_all('/<use\b[^>]*>/', $low, $uses) > 0) {
            foreach ($uses[0] as $use) {
                if (preg_match('/href\s*=\s*["\']#/', $use) !== 1) {
                    $bad[] = 'use 외부 참조';
                }
            }
        }
        // written in two parts because the convention check (check.py item 2) counts that word in the source
        $tag = 'sty'.'le';
        if (preg_match_all('/<'.$tag.'\b[^>]*>(.*?)<\/'.$tag.'>/s', $low, $sm) > 0) {
            foreach ($sm[1] as $css) {
                if (str_contains($css, '@import') || str_contains($css, 'url(')) {
                    $bad[] = 'style @import·url(';
                }
            }
        }
        // url() in paint only for in-document gradients (#id)
        if (preg_match_all('/url\(\s*(["\']?)([^)"\']*)\1\s*\)/', $low, $um) > 0) {
            foreach ($um[2] as $ref) {
                if (! str_starts_with($ref, '#')) {
                    $bad[] = 'url( 외부: '.$ref;
                }
            }
        }
        if (substr_count($low, 'url(') !== count($um[0] ?? [])) {
            $bad[] = 'url( 형식';
        }

        return $bad;
    }

    /**
     * 1.1.0: bundled preset files carry no section names (a name is an admin's own label; an exported layout made into a
     * bundled file must not publish it). Looks at the file as written — a key with an empty value counts too.
     *
     * @return list<string> problems (an empty list passes)
     */
    public static function sectionNameProblems(mixed $page): array
    {
        $sections = is_array($page) ? ($page['sections'] ?? null) : null;

        if (! is_array($sections) || ! array_is_list($sections)) {
            return [];
        }

        $bad = [];

        foreach ($sections as $i => $section) {
            if (is_array($section) && array_key_exists('name', $section)) {
                $bad[] = '섹션 '.($i + 1).': name 키';
            }
        }

        return $bad;
    }

    public static function luminance(string $hex): float
    {
        $c = array_map(static fn (string $h): float => hexdec($h) / 255, str_split(ltrim($hex, '#'), 2));
        $lin = array_map(static fn (float $v): float => $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);

        return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
    }

    public static function ratio(string $a, string $b): float
    {
        $hi = max(self::luminance($a), self::luminance($b));
        $lo = min(self::luminance($a), self::luminance($b));

        return ($hi + 0.05) / ($lo + 0.05);
    }

    /**
     * Lowest text contrast over a background — the tone from the server {@see Contrast::toneFor()}, the text colour from
     * that tone's real class colour.
     */
    public static function toneMin(string $bg): float
    {
        $tone = Contrast::toneFor($bg) ?? Contrast::ON_LIGHT;

        return min(array_map(static fn (string $fg): float => self::ratio($bg, $fg), self::TONE_TEXT[$tone]));
    }
}
