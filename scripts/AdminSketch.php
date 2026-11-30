<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Support\LayoutSketch;

/**
 * Layout sketch on the admin screen (template boxes, preset cards) — the server's flat cell list
 * ({@see \Plugins\G7\Builder\Support\LayoutSketch}) drawn by one iteration on a 12-column grid. Rows, first column
 * and span are CSS variables (`style` holds `--gbuilder-sk-*` only); the six shapes are fixed classes. No sketch
 * (empty layout): the dashed empty frame.
 */
trait AdminSketch
{
    /** Frame: 16:10, full width; dashed while empty */
    private const C_SK_FRAME = 'gbuilder:block gbuilder:aspect-[16/10] gbuilder:w-full gbuilder:overflow-hidden gbuilder:rounded-md gbuilder:border gbuilder:bg-white gbuilder:dark:bg-gray-800';

    private const C_SK_FRAME_EMPTY = 'gbuilder:border-dashed gbuilder:border-gray-300 gbuilder:dark:border-gray-600';

    private const C_SK_FRAME_FULL = 'gbuilder:border-gray-200 gbuilder:dark:border-gray-700';

    private const C_SK_GRID = 'gbuilder:grid gbuilder:h-full gbuilder:w-full gbuilder:grid-cols-12 gbuilder:gap-1 gbuilder:p-2 gbuilder:[grid-template-rows:repeat(var(--gbuilder-sk-rows),minmax(0,1fr))]';

    private const C_SK_CELL = 'gbuilder:block gbuilder:min-h-0 gbuilder:rounded-sm gbuilder:[grid-row:var(--gbuilder-sk-r)] gbuilder:[grid-column:var(--gbuilder-sk-c)/span_var(--gbuilder-sk-s)]';

    /** Shape => classes (light / dark) */
    private const SK_SHAPES = [
        'list' => 'gbuilder:border-l-4 gbuilder:border-gray-400 gbuilder:bg-gray-100 gbuilder:dark:border-gray-500 gbuilder:dark:bg-gray-800',
        'cards' => 'gbuilder:border gbuilder:border-blue-300 gbuilder:bg-blue-50 gbuilder:dark:border-blue-700 gbuilder:dark:bg-blue-950',
        'picture' => 'gbuilder:bg-gray-300 gbuilder:dark:bg-gray-600',
        'text' => 'gbuilder:border-t-4 gbuilder:border-gray-400 gbuilder:bg-gray-50 gbuilder:dark:border-gray-500 gbuilder:dark:bg-gray-800',
        'button' => 'gbuilder:mx-2 gbuilder:my-1 gbuilder:rounded-full gbuilder:bg-blue-300 gbuilder:dark:bg-blue-700',
        'space' => 'gbuilder:border gbuilder:border-dashed gbuilder:border-gray-300 gbuilder:dark:border-gray-600',
        'empty' => 'gbuilder:border gbuilder:border-dotted gbuilder:border-gray-300 gbuilder:dark:border-gray-600',
    ];

    /**
     * @param  string  $var  the sketch expression (`b.sketch`, `pc.sketch`)
     * @return array<string, mixed>
     */
    private function sketchNode(string $var, string $testId): array
    {
        $shape = '';
        foreach (self::SK_SHAPES as $kind => $class) {
            $shape .= 'sk.k === '.LayoutSketch::KINDS[$kind]." ? '{$class}' : ";
        }
        $shape .= "''";
        $full = "(({$var}?.cells?.length ?? 0) > 0)";

        return [
            'type' => 'basic',
            'name' => 'Div',
            'props' => [
                'className' => "{{'".self::C_SK_FRAME." ' + ({$full} ? '".self::C_SK_FRAME_FULL."' : '".self::C_SK_FRAME_EMPTY."')}}",
                'aria-hidden' => 'true',
                'data-testid' => $testId,
            ],
            'children' => [[
                'type' => 'basic',
                'name' => 'Div',
                'if' => "{{{$full}}}",
                'props' => ['className' => self::C_SK_GRID, 'style' => ['--gbuilder-sk-rows' => "{{{$var}?.rows ?? 1}}"]],
                'children' => [[
                    'type' => 'basic',
                    'name' => 'Span',
                    'iteration' => ['source' => "{{{$var}?.cells ?? []}}", 'item_var' => 'sk'],
                    'props' => [
                        'className' => "{{'".self::C_SK_CELL." ' + ({$shape})}}",
                        'style' => ['--gbuilder-sk-r' => '{{sk.r}}', '--gbuilder-sk-c' => '{{sk.c}}', '--gbuilder-sk-s' => '{{sk.s}}'],
                    ],
                ]],
            ]],
        ];
    }
}
