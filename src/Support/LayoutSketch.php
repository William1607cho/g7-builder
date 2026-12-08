<?php

namespace Plugins\G7\Builder\Support;

/**
 * Layout sketch for the admin boxes — structure only, drawn by the admin layout as one flat grid (CSS variables).
 *
 * - Input: a layout (`sections` → `columns` (`width` 1–4) → `blocks` (`type`)). Read defensively: anything that is not
 *   that shape is skipped; nothing is fetched, written or rendered here.
 * - Output: `rows` (grid rows) and `cells` — `r` row, `c` first column, `s` column span on a 12-column grid, `k` shape.
 *   One section = one band; one block = one row in its column; at most SECTIONS sections and ROWS blocks per column
 *   (`more: true` when cut). Section settings (background, padding, …) and block styling are not drawn.
 * - Shapes (6): list (post lists, FAQ), cards (galleries, feature grid, number highlights), picture (image, hero,
 *   call-to-action band), text (text, HTML),
 *   button, space (spacer). An unknown block type is `text`. An empty column is one `empty` cell.
 */
final class LayoutSketch
{
    public const SECTIONS = 6;

    public const ROWS = 3;

    public const GRID = 12;

    /** Shape codes in `k` (numbers: the admin layout compares them without class-like words) */
    public const KINDS = ['list' => 1, 'cards' => 2, 'picture' => 3, 'text' => 4, 'button' => 5, 'space' => 6, 'empty' => 7];

    private const SHAPES = [
        'recent' => 'list', 'popular' => 'list', 'ticker' => 'list', 'faq' => 'list',
        'gallery' => 'cards', 'webzine' => 'cards', 'grid' => 'cards',
        'image' => 'picture', 'hero' => 'picture', 'cta' => 'picture', 'youtube' => 'picture', 'map' => 'picture', 'slider' => 'picture',
        'stats' => 'cards',
        'text' => 'text', 'html' => 'text',
        'button' => 'button', 'social' => 'button',
        'spacer' => 'space',
    ];

    /**
     * @return array{rows: int, cells: list<array{r: int, c: int, s: int, k: int}>, more: bool}
     */
    public static function of(mixed $layout): array
    {
        $sections = is_array($layout) && is_array($layout['sections'] ?? null) ? array_values($layout['sections']) : [];
        $cells = [];
        $row = 1;
        $more = count($sections) > self::SECTIONS;

        foreach (array_slice($sections, 0, self::SECTIONS) as $section) {
            $columns = is_array($section) && is_array($section['columns'] ?? null) ? array_values(array_filter($section['columns'], 'is_array')) : [];
            if ($columns === []) {
                continue;
            }
            $spans = self::spans(array_map(static fn (array $c): int => max(1, min(4, (int) ($c['width'] ?? 1))), $columns));
            $height = 1;
            $start = 1;

            foreach ($columns as $i => $column) {
                $blocks = is_array($column['blocks'] ?? null) ? array_values(array_filter($column['blocks'], 'is_array')) : [];
                $more = $more || count($blocks) > self::ROWS;
                $kinds = array_map(static fn (array $b): string => self::SHAPES[(string) ($b['type'] ?? '')] ?? 'text', array_slice($blocks, 0, self::ROWS));

                foreach ($kinds === [] ? ['empty'] : $kinds as $j => $kind) {
                    $cells[] = ['r' => $row + $j, 'c' => $start, 's' => $spans[$i], 'k' => self::KINDS[$kind]];
                }
                $height = max($height, max(1, count($kinds)));
                $start += $spans[$i];
            }
            $row += $height;
        }

        return ['rows' => max(1, $row - 1), 'cells' => $cells, 'more' => $more];
    }

    /**
     * Column widths (relative) → spans on the 12-column grid, summing to 12 (the last column takes the rest).
     *
     * @param  list<int>  $widths
     * @return list<int>
     */
    public static function spans(array $widths): array
    {
        $total = array_sum($widths);
        $out = [];
        $used = 0;

        foreach ($widths as $i => $w) {
            // rounded down, so the last column never gets 0 (at most 4 columns: the others take at most 11)
            $span = $i === count($widths) - 1 ? self::GRID - $used : max(1, intdiv(self::GRID * $w, $total));
            $out[] = $span;
            $used += $span;
        }

        return $out;
    }
}
