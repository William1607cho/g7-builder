<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Admin generator — the item rows of an image slider (`row: image_tile`): picture box · fields · up, down, remove.
 * {@see AdminLayoutGenerator} uses it (node helpers are the generator's); built like the social link rows
 * ({@see AdminIconUploads}). The picture box is the one of a block's image cell ({@see AdminImageUploads::imageBox()}).
 *
 * One row, all leaves in one grid (the depth limit leaves no room for wrappers):
 *
 *   [ picture box ] [ image address         ] [1][2][3]   where the square
 *   [  88 × 88    ] [ alternative text      ] [4][5][6]   copy is cut
 *   [             ] [ pick an uploaded image] [7][8][9]   (3 × 3 buttons)
 *   [ caption title                                   ]
 *   [ caption                                         ]
 *   [ link                                            ]
 *   [↑ ↓] [remove]
 *   notes: no alternative text · address or link not taken · upload refused
 *
 * Pressing the picture box opens the file dialog and uploads at once; the reference goes onto the item through
 * `g7-builder.setImage` (block, field, item place). One upload at a time for the whole page (`gbImgBusy`).
 */
trait AdminSliderItems
{
    /** The row is its own size container: its parts are placed by the row's width (narrow under 28rem) */
    private const C_SLIDE_ROW = 'gbuilder:@container gbuilder:grid gbuilder:grid-cols-[88px_minmax(0,1fr)_repeat(3,26px)] gbuilder:items-center gbuilder:gap-x-2 gbuilder:gap-y-1 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:p-2 gbuilder:dark:border-gray-700';

    /** every part of the picture box sits in the same cell: first column, lines 1–3 */
    private const C_SLIDE_CELL = 'gbuilder:col-start-1 gbuilder:row-start-1 gbuilder:row-span-3 gbuilder:self-start';

    private const C_SLIDE_BOX = 'gbuilder:size-[88px] gbuilder:rounded-md';

    /**
     * @param  array<string, mixed>  $field  `kind: list` field with the item fields src · upload · focus · alt · caption_title · caption · href
     * @param  callable(string): string  $update  new list expression → new sections expression
     * @return list<array<string, mixed>>
     */
    private function imageTileList(string $scope, string $name, array $field, string $valueExpr, callable $update, string $testid): array
    {
        $list = "({$valueExpr} ?? [])";
        $min = (int) ($field['min'] ?? 0);
        $max = (int) ($field['max'] ?? 0);
        $item = is_array($field['item'] ?? null) ? $field['item'] : [];
        $set = fn (string $sub, string $value): string => $update("{$list}.map((x, k) => k === ii ? {...x, {$sub}: {$value}} : x)");
        $up = "String(it.upload ?? '')";
        $url = "String(it.src ?? '').trim()";
        $known = "(gbuilderImages?.data?.images ?? []).filter((x) => x.url === {$up})";
        $square = "({$known}[0]?.has_square === true)";
        $shown = "({$up} !== '' ? {$up} : (({$url}.startsWith('/') && !{$url}.startsWith('//')) || {$url}.toLowerCase().startsWith('https://') ? {$url} : ''))";
        // which item is uploading or was refused — the block, the field and the item's place
        $key = "(blk.id + ':upload:' + ii)";
        $busy = '(_local.gbImgBusy ?? null) !== null';
        $tid = "{$testid}-upload-{{ii + 1}}";
        $refocus = ['handler' => 'g7-builder.reveal', 'params' => ['testid' => "{{'{$testid}-upload-' + (ii + 1) + '-file-' + (ci + 1) + '-' + (bi + 1)}}", 'focus' => true, 'idle' => true]];
        $tidy = ['gbImgErr' => null];

        // the same picture box as a block's image cell, in the row's first column
        $box = $this->imageBox([
            'cell' => self::C_SLIDE_CELL,
            'size' => 'gbuilder:size-[88px]',
            'clear' => 'gbuilder:mt-16 gbuilder:h-6 gbuilder:w-[88px]',
            'up' => $up,
            'shown' => $shown,
            'key' => $key,
            'tid' => $tid,
            'input' => $tid.'-file-{{ci + 1}}-{{bi + 1}}',
            'refocus' => $refocus,
            'image' => ['block' => '{{blk.id}}', 'field' => 'upload', 'at' => '{{ii}}'],
            'clearSections' => $set('upload', "''"),
            // the slide is cut to its frame, so the preview always fills the box
            'preview' => self::C_SLIDE_CELL.' gbuilder:pointer-events-none '.self::C_SLIDE_BOX.' gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:dark:border-gray-600 gbuilder:object-cover',
        ]);

        // one-line inputs of the row: [item field, placeholder and name key, grid place, extra props]
        $line = function (string $sub, string $label, string $place, array $extra = []) use ($item, $set, $testid): array {
            $node = $this->input('Input', ['type' => 'text', 'maxLength' => (int) ($item[$sub]['max'] ?? 2048), 'placeholder' => self::LANG.$label, 'aria-label' => self::LANG.$label] + $extra, "{{it.{$sub} ?? ''}}", $set($sub, '$event.target.value'), "{$testid}-{$sub}-{{ii + 1}}");
            $node['props']['className'] = self::C_TILE_INPUT.' '.$place;

            return $node;
        };
        $address = ['inputMode' => 'url', 'spellCheck' => 'false'];

        $pick = $this->button(self::C_BTN_SMALL.' gbuilder:col-span-4 gbuilder:col-start-2 gbuilder:row-start-3 gbuilder:justify-self-start gbuilder:@md:col-span-1 gbuilder:@md:col-start-2', self::LANG.'image_pick', [[
            'type' => 'click',
            'handler' => 'sequence',
            'actions' => [
                ['handler' => 'setState', 'params' => ['target' => 'global', 'gbImg' => [
                    's' => '{{'.self::TAB.'}}', 'c' => '{{ci}}', 'b' => '{{bi}}', 'f' => 'upload', 'i' => '{{ii}}', 'v' => "{{{$up}}}",
                    't' => "{{'{$testid}-pick-' + (ii + 1) + '-' + (ci + 1) + '-' + (bi + 1)}}",
                ], 'gbImgList' => '{{gbuilderImages?.data?.images ?? []}}']],
                ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.self::S.'}}']],
                ['handler' => 'openModal', 'target' => self::IMAGE_PICK_MODAL],
            ],
        ]], ['aria-haspopup' => 'dialog', 'disabled' => "{{{$busy}}}", 'title' => "{{{$busy} ? '".self::LANG."image_busy' : ''}}", 'data-testid' => "{$testid}-pick-{{ii + 1}}-{{ci + 1}}-{{bi + 1}}"]);

        // where the square copy is cut: 3 × 3 buttons at the end of the first three lines (the same buttons as in the
        // image cell of a block), dimmed with the reason while there is no square copy to cut
        $focus = [];
        $at = 'Number(it.focus ?? 5)';
        $off = "!({$up} !== '' && {$square})";
        foreach (array_keys(self::FOCUS_POSITION) as $f) {
            // wide: at the end of the first three lines; narrow: under up · down · remove (a line of their own, so a
            // very narrow row cannot push "remove" into them)
            $place = 'gbuilder:col-start-'.(3 + ($f - 1) % 3).' gbuilder:row-start-'.(8 + intdiv($f - 1, 3)).' gbuilder:@md:row-start-'.(1 + intdiv($f - 1, 3));
            $focus[] = [
                'type' => 'basic',
                'name' => 'Button',
                'props' => [
                    'type' => 'button',
                    'className' => "{{{$at} === {$f} && !({$off}) ? '".self::C_FOCUS_ON." {$place}' : '".self::C_FOCUS_OFF." {$place}'}}",
                    'disabled' => "{{{$off}}}",
                    'aria-pressed' => "{{{$at} === {$f} && !({$off}) ? 'true' : 'false'}}",
                    'aria-label' => self::LANG."focus.{$f}",
                    'title' => "{{{$up} === '' ? '".self::LANG."focus_off.none' : ({$square} ? '".self::LANG."focus.{$f}' : '".self::LANG."focus_off.small')}}",
                    'data-testid' => "{$testid}-focus-{{ii + 1}}-{$f}",
                ],
                'actions' => [$this->edit($set('focus', "'{$f}'"))],
                'text' => "{{{$at} === {$f} && !({$off}) ? '●' : ''}}",
            ];
        }

        // a button that cannot be used is dimmed and says why (hover text and its name) — also while an image is uploading
        $move = function (string $k, string $text, string $label, string $off, string $why, string $col, string $sections) use ($testid, $busy, $tidy): array {
            // the tile buttons of the social link row, on this row's last line instead of its first
            return $this->button(str_replace('gbuilder:row-start-1 ', 'gbuilder:row-start-7 ', self::C_TILE_BTN).' '.$col, $text, [$this->edit($sections, $tidy)], [
                'disabled' => "{{{$off} || {$busy}}}",
                'title' => "{{{$busy} ? '".self::LANG."list_busy' : ({$off} ? '".self::LANG.$why."' : '".self::LANG.$label."')}}",
                'aria-label' => "{{{$busy} ? '".self::LANG.$label."_off.list_busy' : ({$off} ? '".self::LANG.$label.'_off.'.$why."' : '".self::LANG.$label."')}}",
                'data-testid' => "{$testid}-{$k}-{{ii + 1}}",
            ]);
        };

        $note = fn (string $class, string $text, string $if, string $id, array $props = []): array => [
            'type' => 'basic',
            'name' => 'P',
            'if' => $if,
            'props' => ['className' => $class.' gbuilder:col-span-full', 'data-testid' => $id] + $props,
            'text' => $text,
        ];

        $row = $this->div(self::C_SLIDE_ROW, [
            ...$box,
            // narrow: the two fields run to the end of the row; wide: they stop before the 3 × 3 buttons
            $line('src', 'image_address_ph', 'gbuilder:col-span-4 gbuilder:col-start-2 gbuilder:row-start-1 gbuilder:@md:col-span-1 gbuilder:@md:col-start-2', $address),
            $line('alt', 'slider_alt_ph', 'gbuilder:col-span-4 gbuilder:col-start-2 gbuilder:row-start-2 gbuilder:@md:col-span-1 gbuilder:@md:col-start-2'),
            $pick,
            ...$focus,
            $line('caption_title', 'slider_title_ph', 'gbuilder:col-span-full gbuilder:row-start-4'),
            $line('caption', 'slider_caption_ph', 'gbuilder:col-span-full gbuilder:row-start-5'),
            $line('href', 'slider_link_ph', 'gbuilder:col-span-full gbuilder:row-start-6', $address),
            // last line: up and down at the start, remove at the end
            $move('up', '↑', 'move_up', 'ii === 0', 'list_first', 'gbuilder:col-start-1 gbuilder:justify-self-start', $update("ii > 0 ? {$list}.map((x, k) => k === ii - 1 ? {$list}[ii] : (k === ii ? {$list}[ii - 1] : x)) : {$list}")),
            $move('down', '↓', 'move_down', "ii >= {$list}.length - 1", 'list_last', 'gbuilder:col-start-1 gbuilder:justify-self-end', $update("ii < {$list}.length - 1 ? {$list}.map((x, k) => k === ii + 1 ? {$list}[ii] : (k === ii ? {$list}[ii + 1] : x)) : {$list}")),
            $move('remove', self::LANG.'remove', 'remove', "{$list}.length <= {$min}", 'list_min', 'gbuilder:col-start-2 gbuilder:justify-self-start', $update("{$list}.filter((x, k) => k !== ii)")),
            // a slide that shows a picture needs words for it
            $note(self::C_WARN, self::LANG.'slider_alt_missing', "{{{$shown} !== '' && String(it.alt ?? '').trim() === ''}}", "{$testid}-alt-{{ii + 1}}-missing"),
            $note(self::C_MUTED, self::LANG.'slider_item_empty', "{{{$shown} === ''}}", "{$testid}-upload-{{ii + 1}}-empty"),
            $note(self::C_WARN, self::LANG.'link_rejected', '{{'.$this->badUrlExpr('it.src', true).'}}', "{$testid}-src-{{ii + 1}}-rejected"),
            $note(self::C_WARN, self::LANG.'slider_link_rejected', '{{'.$this->badUrlExpr('it.href', false).'}}', "{$testid}-href-{{ii + 1}}-rejected"),
            $note(self::C_ERR, '{{_local.gbImgErr?.msg}}', "{{_local.gbImgErr?.at === {$key}}}", $tid.'-error', ['role' => 'alert']),
        ], ['data-testid' => "{$testid}-item-{{ii + 1}}"]);
        $row['iteration'] = ['source' => "{{{$list}}}", 'item_var' => 'it', 'index_var' => 'ii'];

        return [
            $row,
            $this->button(self::C_TILE_ADD, self::LANG.'list_add', [$this->edit($update("[...{$list}, ".$this->defaultsLiteral($item).']'), $tidy)], [
                'disabled' => "{{{$list}.length >= {$max} || {$busy}}}",
                'title' => "{{{$busy} ? '".self::LANG."list_busy' : ({$list}.length >= {$max} ? '".self::LANG."list_max' : '')}}",
                'data-testid' => "{$testid}-add",
            ]),
            $this->text('P', self::C_MUTED, self::LANG.'list_max', "{{{$list}.length >= {$max}}}"),
            $this->text('P', self::C_MUTED, self::LANG.'list_range_'.$scope.'_'.$name),
        ];
    }
}
