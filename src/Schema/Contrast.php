<?php

namespace Plugins\G7\Builder\Schema;

/**
 * 배경색에 맞는 글자 톤 고르기 — 순수 함수.
 *
 * 섹션에 배경색이 있으면 그 위의 글자는 템플릿 색(강조색)이나 다크 모드 색을 쓰지 않고,
 * 흰 글자와 검은 글자 중 대비(WCAG 상대 휘도 기준)가 더 큰 쪽을 쓴다. 배경이 강조색과 같을 때
 * 제목이 배경에 묻히는 것을 막는다(1b-1 T2 스크린샷에서 발견).
 */
final class Contrast
{
    public const ON_DARK = 'on-dark';

    public const ON_LIGHT = 'on-light';

    /**
     * @param  string  $hex  `#rrggbb` 또는 빈 문자열
     * @return string|null 배경이 없으면 null, 있으면 ON_DARK(흰 글자) 또는 ON_LIGHT(검은 글자)
     */
    public static function toneFor(string $hex): ?string
    {
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $hex, $m) !== 1) {
            return null;
        }

        $l = 0.2126 * self::channel($m[1]) + 0.7152 * self::channel($m[2]) + 0.0722 * self::channel($m[3]);
        $whiteContrast = 1.05 / ($l + 0.05);
        $blackContrast = ($l + 0.05) / 0.05;

        return $whiteContrast >= $blackContrast ? self::ON_DARK : self::ON_LIGHT;
    }

    /**
     * 1d-1(히어로 이미지 배경): 가장 밝은 사진(흰색) 위에 검정 덮개(불투명도 `$alpha`, 0~1)를 깔았을 때
     * 흰 글자의 대비비 — 덮개가 sRGB 에서 섞인다고 보고(브라우저 합성과 같다) 섞인 회색과 흰색의 WCAG 대비비.
     * 사진이 흰색보다 어두우면 대비는 더 커지므로 이 값이 하한이다.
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
