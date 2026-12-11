<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * Text contrast of the admin buttons, chips and pills, read from the built stylesheet (dist/css/plugin.css),
 * in light and dark: at least 4.5:1 (WCAG AA, normal text). For each property the winning utility is the one
 * the browser picks for these rules — more matching variants (dark, aria-pressed) first, then the later rule.
 * Variants other than dark and aria-pressed (hover, disabled, focus …) are not the resting state and are skipped.
 */

function g7b_cc_css(): string
{
    static $css = null;

    return $css ??= (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
}

/** @return array<string, string> color name => CSS value */
function g7b_cc_vars(): array
{
    static $vars = null;

    if ($vars === null) {
        $vars = [];
        // in the build a declaration may end with `}` (the last `;` of a block is taken out)
        preg_match_all('/--gbuilder-color-([a-z]+(?:-\d+)?):\s*([^;}]+)[;}]/', g7b_cc_css(), $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $vars[$x[1]] ??= trim($x[2]);
        }
    }

    return $vars;
}

/** @return array{0: int, 1: int, 2: int} sRGB 0–255 (oklch is converted and clipped to the sRGB gamut) */
function g7b_cc_rgb(string $value): array
{
    if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value, $h)) {
        $hex = strlen($h[1]) === 3 ? preg_replace('/(.)/', '$1$1', $h[1]) : $h[1];

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    if (! preg_match('/^oklch\(([\d.]+)%\s+([\d.]+)\s+([\d.]+)\)$/', $value, $o)) {
        throw new RuntimeException('color value: '.$value);
    }

    $l = (float) $o[1] / 100;
    $a = (float) $o[2] * cos(deg2rad((float) $o[3]));
    $b = (float) $o[2] * sin(deg2rad((float) $o[3]));
    $lc = ($l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
    $mc = ($l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
    $sc = ($l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
    $lin = [
        4.0767416621 * $lc - 3.3077115913 * $mc + 0.2309699292 * $sc,
        -1.2684380046 * $lc + 2.6097574011 * $mc - 0.3413193965 * $sc,
        -0.0041960863 * $lc - 0.7034186147 * $mc + 1.7076147010 * $sc,
    ];

    return array_map(static function (float $c): int {
        $c = max(0.0, min(1.0, $c));
        $g = $c <= 0.0031308 ? 12.92 * $c : 1.055 * ($c ** (1 / 2.4)) - 0.055;

        return (int) round($g * 255);
    }, $lin);
}

function g7b_cc_lum(array $rgb): float
{
    $lin = array_map(static function (int $v): float {
        $c = $v / 255;

        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }, $rgb);

    return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
}

function g7b_cc_ratio(array $fg, array $bg): float
{
    $a = g7b_cc_lum($fg);
    $b = g7b_cc_lum($bg);

    return round((max($a, $b) + 0.05) / (min($a, $b) + 0.05), 2);
}

/**
 * The color name a class list gives to `color` or `background-color` in the given state.
 */
function g7b_cc_pick(string $classes, string $prop, bool $dark, bool $pressed): ?string
{
    $css = g7b_cc_css();
    $best = null;

    foreach (preg_split('/\s+/', trim($classes)) ?: [] as $token) {
        if (! str_starts_with($token, 'gbuilder:')) {
            continue;
        }

        $parts = explode(':', substr($token, 9));
        $utility = array_pop($parts);

        if (! str_starts_with($utility, $prop === 'color' ? 'text-' : 'bg-')) {
            continue;
        }

        $ok = true;
        foreach ($parts as $v) {
            $ok = $ok && (($v === 'dark' && $dark) || ($v === 'aria-pressed' && $pressed));
        }

        if (! $ok) {
            continue;
        }

        // the build has no whitespace — a rule of its own starts right after `{` or `}` (not inside a selector
        // list), and its block (nested variant blocks included) ends at the matching `}`
        $selector = '.gbuilder\\:'.implode('', array_map(static fn (string $v): string => $v.'\\:', $parts)).$utility.'{';
        if (preg_match('/(?<=[{}])'.preg_quote($selector, '/').'/', $css, $sm, PREG_OFFSET_CAPTURE) !== 1) {
            continue;
        }
        $pos = (int) $sm[0][1];
        $open = $pos + strlen($selector) - 1;
        $level = 0;
        $end = strlen($css);
        for ($k = $open; $k < strlen($css); $k++) {
            $level += $css[$k] === '{' ? 1 : ($css[$k] === '}' ? -1 : 0);
            if ($level === 0) {
                $end = $k;

                break;
            }
        }
        $block = substr($css, $pos, $end - $pos);
        $re = $prop === 'color' ? '/(?<![-a-z])color:\s*var\(--gbuilder-color-([a-z0-9-]+)\)/' : '/background-color:\s*var\(--gbuilder-color-([a-z0-9-]+)\)/';

        if (! preg_match($re, $block, $m)) {
            continue;
        }

        $rank = [count($parts), $pos];

        if ($best === null || $rank > $best[0]) {
            $best = [$rank, $m[1]];
        }
    }

    return $best[1] ?? null;
}

/** @return array{0: float, 1: string} ratio and "fg / bg" names */
function g7b_cc_check(string $classes, bool $dark, bool $pressed): array
{
    $fg = g7b_cc_pick($classes, 'color', $dark, $pressed);
    $bg = g7b_cc_pick($classes, 'background-color', $dark, $pressed);
    $vars = g7b_cc_vars();

    if ($fg === null || $bg === null || ! isset($vars[$fg], $vars[$bg])) {
        return [0.0, ($fg ?? '?').' / '.($bg ?? '?')];
    }

    return [g7b_cc_ratio(g7b_cc_rgb($vars[$fg]), g7b_cc_rgb($vars[$bg])), $fg.' / '.$bg];
}

/** @return array<string, string> private class-list constants of the admin generator (traits included) */
function g7b_cc_consts(): array
{
    static $c = null;

    return $c ??= (new ReflectionClass(AdminLayoutGenerator::class))->getConstants();
}

T::case('대비비 계산 — oklch 변환이 브라우저 실측과 같고, 흰 글자 비가 알려진 값과 같다', function (): void {
    $v = g7b_cc_vars();
    T::same([43, 127, 255], g7b_cc_rgb($v['blue-500'] ?? ''), 'blue-500 = 브라우저 43,127,255');
    T::same([21, 93, 252], g7b_cc_rgb($v['blue-600'] ?? ''), 'blue-600 = 브라우저 21,93,252');
    T::same([255, 255, 255], g7b_cc_rgb($v['white'] ?? ''), '흰색');
    T::same(3.76, g7b_cc_ratio([255, 255, 255], [43, 127, 255]), '흰 글자 / blue-500 = 3.76');
    T::same(5.25, g7b_cc_ratio([255, 255, 255], [21, 93, 252]), '흰 글자 / blue-600 = 5.25');
    // the cascade picker: the dark gray text beats the pressed white text only by order — two variants beat one
    T::same('white', g7b_cc_pick('gbuilder:aria-pressed:text-white gbuilder:dark:aria-pressed:text-white gbuilder:dark:text-gray-200', 'color', true, true), '변형 둘이 하나를 이김');
    T::same('gray-200', g7b_cc_pick('gbuilder:text-gray-700 gbuilder:dark:text-gray-200 gbuilder:hover:text-white', 'color', true, false), 'hover 변형은 쉬는 상태가 아님');
});

T::case('대비비 4.5 이상 — 주 단추·눌린 방식 단추·켠 칩·상태 알약 셋·보조 단추, 밝음·어두움', function (): void {
    $c = g7b_cc_consts();
    $cases = [
        ['주 단추', 'C_BTN_PRIMARY', false],
        ['눌린 방식 단추', 'C_MODE_BTN', true],
        ['안 눌린 방식 단추', 'C_MODE_BTN', false],
        ['켠 칩', 'C_CHIP_ON', false],
        ['끈 칩', 'C_CHIP_OFF', false],
        ['알약 발행됨', 'C_PILL_GREEN', false],
        ['알약 초안 있음', 'C_PILL_YELLOW', false],
        ['알약 발행 안 됨', 'C_PILL_GRAY', false],
        ['보조 단추', 'C_BTN', false],
        ['작은 단추', 'C_BTN_SMALL', false],
        ['위험 단추', 'C_BTN_DANGER', false],
        ['표식', 'C_BADGE', false],
    ];

    foreach ($cases as [$name, $const, $pressed]) {
        T::true(isset($c[$const]), $name.' 상수 있음: '.$const);

        foreach ([false => '밝음', true => '어두움'] as $dark => $label) {
            [$ratio, $pair] = g7b_cc_check((string) ($c[$const] ?? ''), (bool) $dark, $pressed);
            T::true($ratio >= 4.5, "{$name} {$label} {$pair} = {$ratio} ≥ 4.5");
        }
    }
});
