<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Admin generator — the item rows of an image slider (`row: image_tile`): picture box · fields · up, down, remove.
 * {@see AdminLayoutGenerator} uses it (node helpers are the generator's); built like the social link rows
 * ({@see AdminIconUploads}) and the image cell of a block ({@see AdminImageUploads}).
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
        $cell = self::C_SLIDE_CELL.' '.self::C_SLIDE_BOX;

        $upload = [
            'type' => 'basic',
            'name' => 'Input',
            // taken out while a file is on its way and drawn again after: a fresh input sends a change even for the same file
            'if' => "{{!({$busy})}}",
            'props' => [
                'type' => 'file',
                'accept' => '.png,.webp,.jpg,.jpeg',
                'className' => $cell.' gbuilder:peer/up gbuilder:relative gbuilder:z-10 gbuilder:cursor-pointer gbuilder:opacity-0',
                'aria-label' => "{{{$up} === '' ? '".self::LANG."image_upload' : '".self::LANG."image_replace'}}",
                'title' => self::LANG.'image_upload_hint',
                'data-testid' => $tid.'-file-{{ci + 1}}-{{bi + 1}}',
            ],
            'actions' => [[
                'type' => 'change',
                'if' => '{{($event.target.files ?? []).length > 0}}',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'gbImgBusy' => "{{{$key}}}", 'gbImgErr' => null]],
                    [
                        'handler' => 'apiCall',
                        'auth_required' => true,
                        'target' => self::IMAGES_API,
                        'params' => ['method' => 'POST', 'contentType' => 'multipart/form-data', 'body' => ['image' => '{{$event.target.files[0]}}']],
                        'onSuccess' => [
                            // the reference goes onto the item of the layout as it is now (see `g7-builder.setImage`)
                            ['handler' => 'g7-builder.setImage', 'params' => ['block' => '{{blk.id}}', 'field' => 'upload', 'at' => '{{ii}}', 'url' => '{{response.data.url}}', 'sections' => '{{'.self::S.'}}']],
                            ['handler' => 'setState', 'params' => ['target' => 'local', 'gbImgBusy' => null]],
                            ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'gbuilderImages']],
                            $refocus,
                        ],
                        'onError' => [
                            ['handler' => 'setState', 'params' => ['target' => 'local', 'gbImgBusy' => null, 'gbImgErr' => ['at' => "{{{$key}}}", 'msg' => '{{error.message}}']]],
                            $refocus,
                        ],
                    ],
                ],
            ]],
        ];

        $clear = [
            'type' => 'basic',
            'name' => 'Button',
            'if' => "{{{$up} !== ''}}",
            'props' => [
                'type' => 'button',
                // the bottom 24px of the box
                'className' => self::C_SLIDE_CELL.' gbuilder:peer/rm gbuilder:relative gbuilder:z-30 gbuilder:mt-16 gbuilder:h-6 gbuilder:w-[88px] gbuilder:rounded-b-md gbuilder:bg-red-700 gbuilder:text-[11px] gbuilder:font-medium gbuilder:text-white gbuilder:hover:bg-red-800 gbuilder:hover:opacity-100 gbuilder:focus-visible:opacity-100 gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-blue-500 '.self::C_TILE_REVEAL.' '.self::C_TILE_TOUCH,
                'aria-label' => self::LANG.'image_clear_label',
                'title' => self::LANG.'image_clear_label',
                'data-testid' => $tid.'-clear',
            ],
            'actions' => [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    // only the item lets go of the image; the files stay in "Uploaded files"
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.$set('upload', "''").'}}', 'dirty' => true] + $tidy],
                    $refocus,
                ],
            ]],
            'text' => self::LANG.'icon_clear',
        ];

        $box = [
            $upload,
            $clear,
            [
                'type' => 'basic',
                'name' => 'Span',
                'props' => [
                    'className' => $cell.' gbuilder:pointer-events-none gbuilder:flex gbuilder:items-center gbuilder:justify-center gbuilder:border gbuilder:border-dashed gbuilder:border-gray-500 gbuilder:bg-white gbuilder:text-3xl gbuilder:text-gray-600 gbuilder:peer-hover/up:border-blue-600 gbuilder:peer-focus-visible/up:ring-2 gbuilder:peer-focus-visible/up:ring-blue-500 gbuilder:dark:border-gray-400 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-300',
                    'aria-hidden' => 'true',
                    'data-testid' => $tid.'-frame',
                ],
                'text' => "{{{$shown} === '' ? '＋' : ''}}",
            ],
            [
                'type' => 'basic',
                'name' => 'Img',
                'if' => "{{{$shown} !== ''}}",
                'props' => ['src' => "{{{$shown}}}", 'alt' => '', 'className' => $cell.' gbuilder:pointer-events-none gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:object-cover gbuilder:dark:border-gray-600', 'data-testid' => $tid.'-preview'],
            ],
            [
                'type' => 'basic',
                'name' => 'Span',
                'if' => "{{{$shown} !== ''}}",
                // pressing the box is "upload / replace"; this is only its visible word
                'props' => [
                    'className' => $cell.' gbuilder:pointer-events-none gbuilder:z-20 gbuilder:flex gbuilder:items-center gbuilder:justify-center gbuilder:bg-gray-900/85 gbuilder:pb-6 gbuilder:text-xs gbuilder:font-medium gbuilder:text-white gbuilder:peer-hover/rm:opacity-100 gbuilder:peer-focus-visible/rm:opacity-100 '.self::C_TILE_REVEAL,
                    'aria-hidden' => 'true',
                    'data-testid' => $tid.'-replace',
                ],
                'text' => "{{{$up} === '' ? '".self::LANG."image_upload' : '".self::LANG."icon_replace_short'}}",
            ],
            [
                'type' => 'basic',
                'name' => 'Span',
                'if' => "{{_local.gbImgBusy === {$key}}}",
                'props' => [
                    'className' => $cell.' gbuilder:z-30 gbuilder:flex gbuilder:items-center gbuilder:justify-center gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:text-xs gbuilder:text-gray-700 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200',
                    'role' => 'status',
                    'data-testid' => $tid.'-busy',
                ],
                'text' => self::LANG.'icon_uploading',
            ],
        ];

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
