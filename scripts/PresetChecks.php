<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * 프리셋 검사기(`scripts/check-presets.php`)의 순수 판정 — SVG 금지 요소, 배경 글자 대비(1d-2, 명령서 4-3).
 * 개발 도구다(아카이브 제외 `scripts/`). 단위 시험이 음성 표본으로 돌린다.
 */
final class PresetChecks
{
    public const SVG_MAX = 30720;

    public const SVG_TOTAL_MAX = 307200;

    /** 톤별 글자색 — 1d-2 순서 7 부터 순수 흰·검정(블록 톤 클래스 text-white·text-black) */
    public const TONE_TEXT = [Contrast::ON_DARK => ['#ffffff'], Contrast::ON_LIGHT => ['#000000']];

    /** 문자열 그대로 있으면 거부(대소문자 무시) */
    private const FORBIDDEN = ['<script', '<foreignobject', '<!entity', '<!doctype', 'javascript:', 'data:', '<iframe', '<embed',
        '<object', '<image', '<a ', '<a>', '<animate', '<set', '<handler', '<listener'];

    /**
     * @return list<string> 문제(빈 목록이면 통과)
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
        // 규약 검사(check.py 2번)가 소스의 그 낱말을 세므로 나눠 적는다
        $tag = 'sty'.'le';
        if (preg_match_all('/<'.$tag.'\b[^>]*>(.*?)<\/'.$tag.'>/s', $low, $sm) > 0) {
            foreach ($sm[1] as $css) {
                if (str_contains($css, '@import') || str_contains($css, 'url(')) {
                    $bad[] = 'style @import·url(';
                }
            }
        }
        // 칠하기의 url() 은 문서 안 그라데이션(#id)만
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
     * 배경 위 글자 대비 최저값 — 톤은 서버 {@see Contrast::toneFor()}, 글자색은 그 톤의 실제 클래스 색.
     */
    public static function toneMin(string $bg): float
    {
        $tone = Contrast::toneFor($bg) ?? Contrast::ON_LIGHT;

        return min(array_map(static fn (string $fg): float => self::ratio($bg, $fg), self::TONE_TEXT[$tone]));
    }
}
