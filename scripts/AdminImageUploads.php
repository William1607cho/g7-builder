<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Admin generator — uploaded images: the image cell of a block, the "pick an uploaded image" dialog, the images tab of
 * "Uploaded files" and its delete dialog.
 *
 * - Image cell (field kind `upload_image`): a preview box on the left, and on the right the address field the block
 *   already had, "Pick an uploaded image" and the 3 × 3 place the square copy is cut at. Pressing the box opens the
 *   file dialog; the file goes to the server as soon as it is picked and the block gets the returned reference. The
 *   cell sits at the depth limit, so every part is a leaf of one grid; the box is several leaves stacked in one cell
 *   (the same build as the social link icon box). An uploaded image is shown instead of the address.
 * - Buttons never move: the nine place buttons are always there, dimmed with the reason while they cannot be used
 *   (no uploaded image, or an image too small for a square copy).
 * - "Uploaded files" (header button): two tabs, icons and images. Every image with the size of its largest stored copy, the size of
 *   its stored copies and its use. Delete is by hand only, one image at a time, dimmed with the reason while in use.
 */
trait AdminImageUploads
{
    public const IMAGES_API = '/api/plugins/g7-builder/admin/images';

    public const IMAGE_DELETE_MODAL = 'gbuilder_image_delete_modal';

    public const IMAGE_PICK_MODAL = 'gbuilder_image_pick_modal';

    private const IMG_G = '_global.gbImg';

    /**
     * The cell is laid out by its own width (a container query on the field around it — a block form can be one of
     * several narrow columns on a wide screen).
     * - Wide (28rem and up): preview box · address and words · three columns of place buttons (four 26px lines and
     *   gaps = the 112px box).
     * - Narrow: preview box (three 32px columns) · address and words; the place buttons sit under the box, in the
     *   same three columns, with their words above them.
     */
    public const C_IMG_FIELD = 'gbuilder:@container';

    private const C_IMG_ROW = 'gbuilder:grid gbuilder:grid-cols-[repeat(3,32px)_minmax(0,1fr)] gbuilder:@md:grid-cols-[112px_minmax(0,1fr)_repeat(3,26px)] gbuilder:items-center gbuilder:gap-x-2 gbuilder:gap-y-1 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:p-2 gbuilder:dark:border-gray-700';

    /**
     * every part of the preview box sits at the start across the four lines (a span class sets start and end
     * together, so the wide layout names its start again after its span)
     */
    private const C_IMG_CELL = 'gbuilder:col-start-1 gbuilder:col-span-3 gbuilder:@md:col-span-1 gbuilder:@md:col-start-1 gbuilder:row-start-1 gbuilder:row-span-4 gbuilder:self-center';

    private const C_IMG_WORDS = 'gbuilder:min-w-0 gbuilder:text-xs gbuilder:text-gray-600 gbuilder:@md:col-start-2 gbuilder:@md:truncate gbuilder:dark:text-gray-400';

    private const C_FOCUS_BASE = 'gbuilder:size-[26px] gbuilder:rounded gbuilder:border gbuilder:text-[10px] gbuilder:leading-none gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-blue-500 gbuilder:disabled:cursor-not-allowed gbuilder:disabled:opacity-40';

    private const C_FOCUS_ON = self::C_FOCUS_BASE.' gbuilder:border-blue-600 gbuilder:bg-blue-600 gbuilder:text-white gbuilder:dark:border-blue-400 gbuilder:dark:bg-blue-700';

    private const C_FOCUS_OFF = self::C_FOCUS_BASE.' gbuilder:border-gray-400 gbuilder:bg-white gbuilder:text-gray-700 gbuilder:hover:bg-blue-50 gbuilder:dark:border-gray-500 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700';

    /** where the preview shows the picture from, one class per place (1 top left … 9 bottom right) */
    private const FOCUS_POSITION = [
        1 => 'gbuilder:object-top-left', 2 => 'gbuilder:object-top', 3 => 'gbuilder:object-top-right',
        4 => 'gbuilder:object-left', 5 => 'gbuilder:object-center', 6 => 'gbuilder:object-right',
        7 => 'gbuilder:object-bottom-left', 8 => 'gbuilder:object-bottom', 9 => 'gbuilder:object-bottom-right',
    ];

    private const C_PICK_TILES = 'gbuilder:grid gbuilder:grid-cols-5 gbuilder:gap-2';

    private const C_PICK_TILES_M = 'gbuilder:grid gbuilder:grid-cols-3 gbuilder:gap-2';

    private const C_FILE_THUMB = 'gbuilder:size-12 gbuilder:shrink-0 gbuilder:rounded gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:object-cover gbuilder:dark:border-gray-600';

    /**
     * @return array<string, mixed>
     */
    private function imagesDataSource(): array
    {
        return [
            'id' => 'gbuilderImages',
            'label_key' => '$t:g7-builder.editor.data_source.gbuilderImages',
            'type' => 'api',
            'endpoint' => self::IMAGES_API,
            'method' => 'GET',
            'auto_fetch' => true,
            'auth_required' => true,
            'loading_strategy' => 'progressive',
            'fallback' => ['data' => ['images' => []]],
        ];
    }

    /**
     * Fields drawn inside an image cell instead of on their own: block type → field names (the address field and the
     * place field of every `upload_image` field).
     *
     * @return array<string, list<string>>
     */
    private function imageCellParts(): array
    {
        $out = [];
        foreach ($this->blocks->names() as $type) {
            foreach ($this->blocks->get($type)->fields() as $field) {
                if (($field['kind'] ?? '') === 'upload_image') {
                    $out[$type][] = (string) ($field['address'] ?? '');
                    $out[$type][] = (string) ($field['focus'] ?? '');
                }
            }
        }

        return $out;
    }

    /**
     * Block fields that hold a reference to an uploaded image (registry order, no repeats).
     *
     * @return list<string>
     */
    private function imageRefFields(): array
    {
        $names = [];
        foreach ($this->blocks->names() as $type) {
            foreach ($this->blocks->get($type)->fields() as $name => $field) {
                if (($field['kind'] ?? '') === 'upload_image' && ! in_array($name, $names, true)) {
                    $names[] = (string) $name;
                }
            }
        }

        return $names;
    }

    /**
     * The image cell of a block field of kind `upload_image` (block form: `blk`, `ci`, `bi` in scope).
     *
     * @param  array<string, mixed>  $field  the field, with `address` and `focus` naming the two fields drawn with it
     * @return list<array<string, mixed>>
     */
    private function imageCell(string $scope, string $name, array $field, string $testid): array
    {
        $addr = (string) ($field['address'] ?? '');
        $focusName = (string) ($field['focus'] ?? '');
        $set = fn (string $prop, string $value): string => $this->mapBlock("{...b, props: {...b.props, {$prop}: {$value}}}");
        $up = "String(blk.props?.{$name} ?? '')";
        $url = "String(blk.props?.{$addr} ?? '').trim()";
        // compared as a number: quoted words inside a class expression would be read as class names by the layout checks
        $focus = "Number(blk.props?.{$focusName} ?? 5)";
        // the uploaded image the block names, as the list knows it (size of the largest stored copy, whether it has square copies)
        $known = "(gbuilderImages?.data?.images ?? []).filter((x) => x.url === {$up})";
        $square = "({$known}[0]?.has_square === true)";
        // a picture to show: the uploaded one, else an address that looks usable
        $shown = "({$up} !== '' ? {$up} : (({$url}.startsWith('/') && !{$url}.startsWith('//')) || {$url}.toLowerCase().startsWith('https://') ? {$url} : ''))";
        $key = "(blk.id + ':{$name}')";
        $busy = '(_local.gbImgBusy ?? null) !== null';
        $tid = $testid;
        $refocus = ['handler' => 'g7-builder.reveal', 'params' => ['testid' => "{{'{$tid}-upload-' + (ci + 1) + '-' + (bi + 1)}}", 'focus' => true, 'idle' => true]];

        $position = "'".self::FOCUS_POSITION[5]."'";
        foreach (array_reverse(self::FOCUS_POSITION, true) as $f => $class) {
            if ($f !== 5) {
                $position = "({$focus} === {$f} ? '{$class}' : {$position})";
            }
        }
        $previewBase = self::C_IMG_CELL.' gbuilder:pointer-events-none gbuilder:size-28 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:dark:border-gray-600';

        $box = $this->imageBox([
            'cell' => self::C_IMG_CELL,
            'size' => 'gbuilder:size-28',
            'clear' => 'gbuilder:mt-[88px] gbuilder:h-6 gbuilder:w-28',
            'up' => $up,
            'shown' => $shown,
            'key' => $key,
            'tid' => $tid,
            'input' => $tid.'-upload-{{ci + 1}}-{{bi + 1}}',
            'refocus' => $refocus,
            'image' => ['block' => '{{blk.id}}', 'field' => $name],
            'clearSections' => $set($name, "''"),
            // an uploaded image with square copies is shown as the square will be cut; anything else whole
            'preview' => "{{{$up} !== '' && {$square} ? '{$previewBase} gbuilder:object-cover ' + {$position} : '{$previewBase} gbuilder:object-contain'}}",
        ]);

        $addrInput = $this->input('Input', ['type' => 'text', 'inputMode' => 'url', 'maxLength' => 2048, 'spellCheck' => 'false', 'placeholder' => self::LANG.'image_address_ph', 'aria-label' => self::LANG."field.{$scope}.{$addr}"], "{{blk.props?.{$addr} ?? ''}}", $set($addr, '$event.target.value'), "gbuilder-admin-f-{$scope}-{$addr}");
        $addrInput['props']['className'] = self::C_TILE_INPUT.' gbuilder:col-start-4 gbuilder:row-start-1 gbuilder:@md:col-span-4 gbuilder:@md:col-start-2';

        $pick = $this->button(self::C_BTN_SMALL.' gbuilder:col-start-4 gbuilder:row-start-2 gbuilder:justify-self-start gbuilder:@md:col-start-2', self::LANG.'image_pick', [[
            'type' => 'click',
            'handler' => 'sequence',
            'actions' => [
                ['handler' => 'setState', 'params' => ['target' => 'global', 'gbImg' => [
                    // `i`: -1 = a field of the block itself (a slide row sends its item's place); always sent, so the
                    // place of an item picked for earlier cannot stay behind
                    's' => '{{'.self::TAB.'}}', 'c' => '{{ci}}', 'b' => '{{bi}}', 'f' => $name, 'i' => -1, 'v' => "{{{$up}}}",
                    't' => $tid.'-pick-{{ci + 1}}-{{bi + 1}}',
                ], 'gbImgList' => '{{gbuilderImages?.data?.images ?? []}}']],
                ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.self::S.'}}']],
                ['handler' => 'openModal', 'target' => self::IMAGE_PICK_MODAL],
            ],
        ]], ['aria-haspopup' => 'dialog', 'disabled' => "{{{$busy}}}", 'title' => "{{{$busy} ? '".self::LANG."image_busy' : ''}}", 'data-testid' => $tid.'-pick-{{ci + 1}}-{{bi + 1}}']);

        $nodes = [
            ...$box,
            $addrInput,
            $pick,
            [
                'type' => 'basic',
                'name' => 'P',
                'props' => ['className' => self::C_IMG_WORDS.' gbuilder:col-start-4 gbuilder:row-start-3 gbuilder:row-span-2 gbuilder:self-start gbuilder:@md:row-span-1 gbuilder:@md:row-start-3 gbuilder:@md:self-center', 'data-testid' => $tid.'-state'],
                // which picture the block shows: the uploaded one, the one at the address, or none
                'text' => "{{{$up} !== '' ? '".self::LANG."image_state.upload' : ({$shown} !== '' ? '".self::LANG."image_state.address' : '".self::LANG."image_state.none')}}",
            ],
            [
                'type' => 'basic',
                'name' => 'P',
                'props' => ['className' => self::C_IMG_WORDS.' gbuilder:col-span-full gbuilder:row-start-5 gbuilder:@md:col-span-1 gbuilder:@md:row-start-4', 'data-testid' => $tid.'-focus-label'],
                'text' => "{{{$up} === '' ? '".self::LANG."focus_off.none' : ({$square} ? '".self::LANG."focus_label' : '".self::LANG."focus_off.small')}}",
            ],
        ];

        foreach (self::FOCUS_POSITION as $f => $_) {
            // narrow: under the preview box (columns 1–3, lines 6–8); wide: at the end of the cell (columns 3–5, lines 2–4)
            $c = ($f - 1) % 3;
            $r = intdiv($f - 1, 3);
            $place = 'gbuilder:justify-self-center gbuilder:col-start-'.(1 + $c).' gbuilder:row-start-'.(6 + $r).' gbuilder:@md:col-start-'.(3 + $c).' gbuilder:@md:row-start-'.(2 + $r);
            $off = "!({$up} !== '' && {$square})";
            $nodes[] = [
                'type' => 'basic',
                'name' => 'Button',
                'props' => [
                    'type' => 'button',
                    'className' => "{{{$focus} === {$f} && !({$off}) ? '".self::C_FOCUS_ON." {$place}' : '".self::C_FOCUS_OFF." {$place}'}}",
                    'disabled' => "{{{$off}}}",
                    'aria-pressed' => "{{{$focus} === {$f} && !({$off}) ? 'true' : 'false'}}",
                    'aria-label' => self::LANG."focus.{$f}",
                    // dimmed with the reason while there is no square copy to cut
                    'title' => "{{{$up} === '' ? '".self::LANG."focus_off.none' : ({$square} ? '".self::LANG."focus.{$f}' : '".self::LANG."focus_off.small')}}",
                    'data-testid' => "{$tid}-focus-{$f}",
                ],
                'actions' => [$this->edit($set($focusName, "'{$f}'"))],
                'text' => "{{{$focus} === {$f} && !({$off}) ? '●' : ''}}",
            ];
        }

        $nodes[] = $this->text('P', self::C_WARN.' gbuilder:col-span-full', self::LANG.'link_rejected', '{{'.$this->badUrlExpr("blk.props?.{$addr}", true).'}}');
        $nodes[] = [
            'type' => 'basic',
            'name' => 'P',
            'if' => "{{_local.gbImgErr?.at === {$key}}}",
            'props' => ['className' => self::C_ERR.' gbuilder:col-span-full', 'role' => 'alert', 'data-testid' => $tid.'-error'],
            'text' => '{{_local.gbImgErr?.msg}}',
        ];

        return [
            $this->div(self::C_IMG_ROW, $nodes, ['data-testid' => $tid.'-cell']),
            $this->text('P', self::C_MUTED, self::LANG.'image_hint'),
        ];
    }

    /**
     * The picture box of an image field — a block's image cell (image, banner background) and a slider item row share
     * it: the file input (pressing the box uploads at once), "clear", the frame, the preview, the "upload / replace" word
     * and the busy cover, all leaves stacked in one grid cell.
     *
     * Options: `cell` (grid place of every leaf), `size` (the box size), `clear` (place and size of "clear" — the bottom
     * 24px of the box), `up` (expression: the uploaded reference), `shown` (expression: the picture to show), `key`
     * (expression: this field's upload mark), `tid` (test id start), `input` (test id of the file input), `refocus`
     * (action: focus back on the input), `image` (the `g7-builder.setImage` params naming the field: block, field and,
     * for an item, its place), `clearSections` (expression: the sections without the reference), `preview` (class of the
     * preview).
     *
     * @param  array<string, mixed>  $o
     * @return list<array<string, mixed>>
     */
    private function imageBox(array $o): array
    {
        $cell = (string) $o['cell'];
        $size = (string) $o['size'];
        $up = (string) $o['up'];
        $shown = (string) $o['shown'];
        $key = (string) $o['key'];
        $tid = (string) $o['tid'];

        return [
            $this->imageBoxInput($o),
            $this->imageBoxClear($o),
            [
                'type' => 'basic',
                'name' => 'Span',
                'props' => [
                    'className' => $cell." gbuilder:pointer-events-none gbuilder:flex {$size} gbuilder:items-center gbuilder:justify-center gbuilder:rounded-md gbuilder:border gbuilder:border-dashed gbuilder:border-gray-500 gbuilder:bg-white gbuilder:text-3xl gbuilder:text-gray-600 gbuilder:peer-hover/up:border-blue-600 gbuilder:peer-focus-visible/up:ring-2 gbuilder:peer-focus-visible/up:ring-blue-500 gbuilder:dark:border-gray-400 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-300",
                    'aria-hidden' => 'true',
                    'data-testid' => $tid.'-frame',
                ],
                'text' => "{{{$shown} === '' ? '＋' : ''}}",
            ],
            [
                'type' => 'basic',
                'name' => 'Img',
                'if' => "{{{$shown} !== ''}}",
                'props' => ['src' => "{{{$shown}}}", 'alt' => '', 'className' => (string) $o['preview'], 'data-testid' => $tid.'-preview'],
            ],
            [
                'type' => 'basic',
                'name' => 'Span',
                'if' => "{{{$shown} !== ''}}",
                // pressing the box is "upload / replace"; this is only its visible word
                'props' => [
                    'className' => $cell." gbuilder:pointer-events-none gbuilder:z-20 gbuilder:flex {$size} gbuilder:items-center gbuilder:justify-center gbuilder:rounded-md gbuilder:bg-gray-900/85 gbuilder:pb-6 gbuilder:text-xs gbuilder:font-medium gbuilder:text-white gbuilder:peer-hover/rm:opacity-100 gbuilder:peer-focus-visible/rm:opacity-100 ".self::C_TILE_REVEAL,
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
                    'className' => $cell." gbuilder:z-30 gbuilder:flex {$size} gbuilder:items-center gbuilder:justify-center gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:text-xs gbuilder:text-gray-700 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200",
                    'role' => 'status',
                    'data-testid' => $tid.'-busy',
                ],
                'text' => self::LANG.'icon_uploading',
            ],
        ];
    }

    /**
     * The file input of the picture box (pressing the box): the file goes up as soon as it is picked ({@see imageBox()}).
     *
     * @param  array<string, mixed>  $o
     * @return array<string, mixed>
     */
    private function imageBoxInput(array $o): array
    {
        $cell = (string) $o['cell'];
        $size = (string) $o['size'];
        $up = (string) $o['up'];
        $key = (string) $o['key'];
        $busy = '(_local.gbImgBusy ?? null) !== null';

        return [
            'type' => 'basic',
            'name' => 'Input',
            // taken out while a file is on its way and drawn again after: a fresh input sends a change even for the same file
            'if' => "{{!({$busy})}}",
            'props' => [
                'type' => 'file',
                'accept' => '.png,.webp,.jpg,.jpeg',
                'className' => $cell." gbuilder:peer/up gbuilder:relative gbuilder:z-10 {$size} gbuilder:cursor-pointer gbuilder:opacity-0",
                'aria-label' => "{{{$up} === '' ? '".self::LANG."image_upload' : '".self::LANG."image_replace'}}",
                'title' => self::LANG.'image_upload_hint',
                'data-testid' => (string) $o['input'],
            ],
            'actions' => [[
                'type' => 'change',
                // closing the file dialog without a file sends nothing
                'if' => '{{($event.target.files ?? []).length > 0}}',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'gbImgBusy' => "{{{$key}}}", 'gbImgErr' => null]],
                    self::uploadStart('Img'),
                    [
                        'handler' => 'apiCall',
                        'auth_required' => true,
                        'target' => self::IMAGES_API,
                        'params' => ['method' => 'POST', 'contentType' => 'multipart/form-data', 'body' => ['image' => '{{$event.target.files[0]}}']],
                        'onSuccess' => [
                            // the reference goes onto the field of the layout as it is now (see `g7-builder.setImage`)
                            ['handler' => 'g7-builder.setImage', 'params' => $o['image'] + ['url' => '{{response.data.url}}', 'file' => self::PICKED, 'sections' => '{{'.self::S.'}}']],
                            self::uploadDone('Img', $key),
                            ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'gbuilderImages']],
                            $o['refocus'],
                        ],
                        'onError' => [
                            self::uploadDone('Img', $key, '{{error.message}}'),
                            $o['refocus'],
                        ],
                    ],
                ],
            ]],
        ];
    }

    /**
     * "Clear" of the picture box — the bottom 24px of the box, only while an uploaded image is set ({@see imageBox()}).
     *
     * @param  array<string, mixed>  $o
     * @return array<string, mixed>
     */
    private function imageBoxClear(array $o): array
    {
        $tid = (string) $o['tid'];

        return [
            'type' => 'basic',
            'name' => 'Button',
            'if' => "{{{$o['up']} !== ''}}",
            'props' => [
                'type' => 'button',
                'className' => $o['cell'].' gbuilder:peer/rm gbuilder:relative gbuilder:z-30 '.$o['clear'].' gbuilder:rounded-b-md gbuilder:bg-red-700 gbuilder:text-[11px] gbuilder:font-medium gbuilder:text-white gbuilder:hover:bg-red-800 gbuilder:hover:opacity-100 gbuilder:focus-visible:opacity-100 gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-blue-500 '.self::C_TILE_REVEAL.' '.self::C_TILE_TOUCH,
                'aria-label' => self::LANG.'image_clear_label',
                'title' => self::LANG.'image_clear_label',
                'data-testid' => $tid.'-clear',
            ],
            'actions' => [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    // only the field lets go of the image; the files stay in "Uploaded files"
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.$o['clearSections'].'}}', 'dirty' => true, 'gbImgErr' => null]],
                    $o['refocus'],
                ],
            ]],
            'text' => self::LANG.'icon_clear',
        ];
    }

    /**
     * New sections with the remembered block's image field set to `$value` (read through `$parent._local` inside the dialog).
     */
    public function imageWriteExpr(string $value): string
    {
        $g = self::IMG_G;
        $fields = $this->imageRefFields();
        $props = '{...b.props, '.($fields[0] ?? 'upload').": {$value}}";
        foreach (array_slice($fields, 1) as $name) {
            $props = "(({$g}?.f ?? '') === '{$name}' ? {...b.props, {$name}: {$value}} : {$props})";
        }
        // an item of a list (slider slides): `i` is the item's place; block fields send -1
        $props = "(Number({$g}?.i ?? -1) >= 0 ? {...b.props, items: (b.props?.items ?? []).map((x, n) => n === Number({$g}?.i) ? {...x, upload: {$value}} : x)} : {$props})";

        return self::PARENT_S.".map((x, i) => i === ({$g}?.s ?? -1) ? {...x, columns: x.columns.map((c, k) => k === ({$g}?.c ?? -1) ? "
            ."{...c, blocks: c.blocks.map((b, j) => j === ({$g}?.b ?? -1) ? {...b, props: {$props}} : b)} : c)} : x)";
    }

    /**
     * "Pick an uploaded image": every uploaded image as a tile; the one in use is marked by its border only.
     *
     * @return array<string, mixed>
     */
    private function imagePickModal(): array
    {
        $g = self::IMG_G;
        $tile = [
            'type' => 'basic',
            'name' => 'Button',
            'iteration' => ['source' => '{{_global.gbImgList ?? []}}', 'item_var' => 'im'],
            'props' => [
                'type' => 'button',
                'className' => "{{im.url === ({$g}?.v ?? '') ? '".self::C_ICON_TILE_ON."' : '".self::C_ICON_TILE_OFF."'}}",
                'aria-label' => self::LANG.'image_pick_item|w={{im.width}}|h={{im.height}}',
                'title' => '{{im.width}} × {{im.height}}',
                'aria-pressed' => "{{im.url === ({$g}?.v ?? '') ? 'true' : 'false'}}",
                'data-testid' => 'gbuilder-admin-image-pick-{{im.name}}',
            ],
            'actions' => [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    // parent state first, then close (engine modal-usage rule); focus back on "Pick an uploaded image"
                    ['handler' => 'setState', 'params' => ['target' => '$parent._local', 'sections' => '{{'.$this->imageWriteExpr('im.url').'}}', 'dirty' => true]],
                    ['handler' => 'closeModal', 'target' => self::IMAGE_PICK_MODAL],
                    ['handler' => 'g7-builder.reveal', 'params' => ['testid' => "{{{$g}?.t ?? ''}}", 'focus' => true]],
                ],
            ]],
            'children' => [['type' => 'basic', 'name' => 'Img', 'props' => ['src' => '{{im.thumb}}', 'alt' => '', 'loading' => 'lazy', 'className' => 'gbuilder:size-full gbuilder:rounded gbuilder:object-cover']]],
        ];

        return [
            'id' => self::IMAGE_PICK_MODAL,
            'type' => 'composite',
            'name' => 'Modal',
            'props' => ['title' => self::LANG.'modal.image_pick_title', 'size' => 'lg'],
            'children' => [
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-3', [
                    $this->text('P', self::C_MUTED, self::LANG.'images_empty', '{{(_global.gbImgList?.length ?? 0) === 0}}'),
                    $this->div(self::C_ICON_SCROLL, [
                        $this->div(self::C_PICK_TILES, [$tile], [
                            'role' => 'group',
                            'aria-label' => self::LANG.'modal.image_pick_title',
                            'data-testid' => 'gbuilder-admin-image-pick-grid',
                        ]) + ['responsive' => ['0-639' => ['props' => ['className' => self::C_PICK_TILES_M]]]],
                    ]),
                    $this->div('gbuilder:flex gbuilder:justify-end', [
                        $this->button(self::C_BTN, self::LANG.'modal.close', [['type' => 'click', 'handler' => 'closeModal', 'target' => self::IMAGE_PICK_MODAL]], ['data-testid' => 'gbuilder-admin-image-pick-close']),
                    ]),
                ]),
            ],
        ];
    }

    /**
     * The two tab buttons of "Uploaded files" (icons first; the chosen one is marked, nothing moves).
     *
     * @return array<string, mixed>
     */
    private function filesTabs(): array
    {
        $tabs = [];
        foreach (['icons', 'images'] as $t) {
            // a flag, not a word: the icons tab is the one shown until the images tab is chosen
            $on = $t === 'images' ? '_local.filesImages === true' : '_local.filesImages !== true';
            $tabs[] = [
                'type' => 'basic',
                'name' => 'Button',
                'props' => [
                    'type' => 'button',
                    'className' => "{{{$on} ? '".self::C_CHIP_ON."' : '".self::C_CHIP_OFF."'}}",
                    'aria-pressed' => "{{{$on} ? 'true' : 'false'}}",
                    'data-testid' => 'gbuilder-admin-files-tab-'.$t,
                ],
                'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'filesImages' => $t === 'images']]],
                'text' => self::LANG.'files_tab.'.$t,
            ];
        }

        return $this->div(self::C_INLINE, $tabs, ['role' => 'group', 'aria-label' => self::LANG.'files_title', 'data-testid' => 'gbuilder-admin-files-tabs']);
    }

    /**
     * The images tab: hint, empty note and one row per image.
     *
     * @return list<array<string, mixed>>
     */
    private function imagesTab(): array
    {
        $if = '{{_local.filesImages === true}}';
        $usage = [];
        foreach (['current', 'history', 'unused'] as $u) {
            $node = $this->text('Span', $u === 'current' ? self::C_ROW_LABEL : self::C_MUTED, self::LANG.'icon_usage.'.$u, "{{im.usage === '{$u}'}}");
            $node['props']['data-testid'] = 'gbuilder-admin-image-usage-'.$u.'-{{im.name}}';
            $usage[] = $node;
        }

        $row = $this->div(self::C_ROW.' gbuilder:flex-wrap', [
            ['type' => 'basic', 'name' => 'Img', 'props' => ['src' => '{{im.thumb}}', 'alt' => '', 'loading' => 'lazy', 'className' => self::C_FILE_THUMB]],
            // size of the largest stored copy, then what is stored: number of copies and their total size
            ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_MUTED.' gbuilder:w-28 gbuilder:shrink-0', 'data-testid' => 'gbuilder-admin-image-size-{{im.name}}'], 'text' => '{{im.width}} × {{im.height}}'],
            ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_MUTED.' gbuilder:w-36 gbuilder:shrink-0', 'data-testid' => 'gbuilder-admin-image-bytes-{{im.name}}'], 'text' => self::LANG.'image_stored|n={{im.files}}|kb={{Math.max(1, Math.round((im.bytes ?? 0) / 1024))}}'],
            ...$usage,
            $this->button(self::C_BTN_SMALL, self::LANG.'icon_delete', [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderImageDel' => null]],
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderImageDel' => ['name' => '{{im.name}}', 'usage' => '{{im.usage}}']]],
                    ['handler' => 'openModal', 'target' => self::IMAGE_DELETE_MODAL],
                ],
            ]], ['data-testid' => 'gbuilder-admin-image-delete-{{im.name}}', 'disabled' => "{{im.usage === 'current'}}"]),
            // the reason keeps its place (invisible when not dimmed) so the row never shifts
            [
                'type' => 'basic',
                'name' => 'Span',
                'props' => ['className' => "{{im.in_use === true ? '".self::C_MUTED."' : '".self::C_MUTED." gbuilder:invisible'}}", 'data-testid' => 'gbuilder-admin-image-reason-{{im.name}}'],
                'text' => self::LANG.'icon_in_use_reason',
            ],
        ]);
        $row['iteration'] = ['source' => '{{gbuilderImages?.data?.images ?? []}}', 'item_var' => 'im'];

        $hint = $this->text('P', self::C_MUTED, self::LANG.'images_hint', $if);
        $empty = $this->text('P', self::C_MUTED, self::LANG.'images_empty', '{{_local.filesImages === true && (gbuilderImages?.data?.images?.length ?? 0) === 0}}');

        return [$hint, $empty, $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-2', [$row], ['data-testid' => 'gbuilder-admin-images'], $if)];
    }

    /**
     * @return array<string, mixed>
     */
    private function imageDeleteModal(): array
    {
        $who = '_global.gbuilderImageDel';

        return $this->confirmModal(self::IMAGE_DELETE_MODAL, 'image_delete', 'DELETE',
            self::IMAGES_API."/{{{$who}?.name}}{{{$who}?.usage === 'history' ? '?confirm=history' : ''}}",
            'image_deleted', self::C_BTN_DANGER, ['showIcons' => true, 'filesImages' => true],
            null, $this->text('P', self::C_WARN, self::LANG.'image_delete_history_warn', "{{{$who}?.usage === 'history'}}"),
            ['gbuilderImages'], page: false);
    }
}
