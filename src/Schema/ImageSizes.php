<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Sizes of the copies kept of an uploaded image — pure arithmetic.
 *
 * - `l`: {@see BASE} wide (the original width when that is smaller), original ratio. Always there.
 * - `x`: {@see LARGE} wide (the original width when that is smaller), only when the original is wider than {@see BASE}.
 * - squares: {@see SQUARE} × {@see SQUARE}, cut from the largest copy at one of nine places ({@see FOCI}), only when
 *   that copy is at least {@see SQUARE} on its short side.
 * Nothing is ever made larger than the original.
 */
final class ImageSizes
{
    public const BASE = 1280;

    public const LARGE = 2560;

    public const SQUARE = 640;

    /** 3 × 3 places, row by row: 1 top left … 5 centre … 9 bottom right */
    public const FOCI = [1, 2, 3, 4, 5, 6, 7, 8, 9];

    public const DEFAULT_FOCUS = 5;

    /**
     * @return array{l: array{0: int, 1: int}, x: array{0: int, 1: int}|null, square: bool, source: array{0: int, 1: int}}
     *         `source`: the largest copy (squares are cut from it)
     */
    public static function plan(int $width, int $height): array
    {
        $width = max(1, $width);
        $height = max(1, $height);
        $l = self::fit($width, $height, self::BASE);
        $x = $width > self::BASE ? self::fit($width, $height, self::LARGE) : null;
        $source = $x ?? $l;

        return ['l' => $l, 'x' => $x, 'square' => min($source[0], $source[1]) >= self::SQUARE, 'source' => $source];
    }

    /**
     * The plan the stored copies are made by: counted from the largest copy, not from the original, so every size
     * follows from the size of that copy alone (the size a stored name carries).
     * The same as {@see plan()} for an original up to {@see LARGE} wide — the largest copy then has the original's own size.
     *
     * @return array{l: array{0: int, 1: int}, x: array{0: int, 1: int}|null, square: bool, source: array{0: int, 1: int}}
     */
    public static function stored(int $width, int $height): array
    {
        $source = self::plan($width, $height)['source'];

        return self::plan($source[0], $source[1]);
    }

    /**
     * The square to cut out of a `$width` × `$height` picture for a place: [left, top, side].
     *
     * @return array{0: int, 1: int, 2: int}
     */
    public static function cropBox(int $width, int $height, mixed $focus): array
    {
        $focus = self::focus($focus);
        $side = min($width, $height);
        $col = ($focus - 1) % 3;
        $row = intdiv($focus - 1, 3);

        return [intdiv(($width - $side) * $col, 2), intdiv(($height - $side) * $row, 2), $side];
    }

    /** A place 1–9, or the centre for anything else */
    public static function focus(mixed $value): int
    {
        if (is_string($value) && preg_match('/^[1-9]$/', $value) === 1) {
            $value = (int) $value;
        }

        return is_int($value) && in_array($value, self::FOCI, true) ? $value : self::DEFAULT_FOCUS;
    }

    /**
     * The place as words (`object-position` of a preview that shows the same cut).
     *
     * @return array{0: string, 1: string} [left|center|right, top|center|bottom]
     */
    public static function position(mixed $focus): array
    {
        $focus = self::focus($focus);

        return [['left', 'center', 'right'][($focus - 1) % 3], ['top', 'center', 'bottom'][intdiv($focus - 1, 3)]];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function fit(int $width, int $height, int $max): array
    {
        if ($width <= $max) {
            return [$width, $height];
        }

        return [$max, max(1, (int) round($height * $max / $width))];
    }
}
