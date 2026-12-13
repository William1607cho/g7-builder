<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Admin generator — uploaded icons (social links): the item row, the icons tab of "Uploaded files" and its delete dialog.
 *
 * - Item row (list field with `row: icon_tile`): one grid row per item — a 56px icon box, the name over the link, and
 *   up / down / remove at the end. The row sits at the depth limit, so every part is a leaf and the icon box is several
 *   leaves stacked in one grid cell: a transparent file input over the whole box (pressing it opens the file dialog; the
 *   file goes to the server as soon as it is picked — not through page state — and the item gets the returned address),
 *   the dashed frame with "＋", the picture once there is one, "Replace" and "Clear" shown on hover or keyboard focus,
 *   and the progress mark. A refused file shows the server's reason on one line under the row.
 * - List card (header button "Uploaded files", the icons tab): every icon with its use — published, draft or preset slot / history
 *   only / not used. Delete is by hand only: dimmed with the reason while in use (the reason line keeps its place, so
 *   pressing buttons never moves anything); history-only asks again with a warning.
 */
trait AdminIconUploads
{
    public const ICONS_API = '/api/plugins/g7-builder/admin/icons';

    public const ICON_DELETE_MODAL = 'gbuilder_icon_delete_modal';

    private const C_ICON_THUMB = 'gbuilder:size-8 gbuilder:shrink-0 gbuilder:rounded gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:object-contain gbuilder:dark:border-gray-600';

    /**
     * @return array<string, mixed>
     */
    private function iconsDataSource(): array
    {
        return [
            'id' => 'gbuilderIcons',
            'label_key' => '$t:g7-builder.editor.data_source.gbuilderIcons',
            'type' => 'api',
            'endpoint' => self::ICONS_API,
            'method' => 'GET',
            'auto_fetch' => true,
            'auth_required' => true,
            'loading_strategy' => 'progressive',
            'fallback' => ['data' => ['icons' => []]],
        ];
    }

    /** item row: icon box · name over link · up, down, remove (two 26px lines and a 4px gap = the 56px icon box) */
    private const C_TILE_ROW = 'gbuilder:grid gbuilder:grid-cols-[56px_minmax(0,1fr)_auto_auto_auto] gbuilder:items-center gbuilder:gap-x-2 gbuilder:gap-y-1 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:p-2 gbuilder:dark:border-gray-700';

    /** every part of the icon box sits in the first column across both lines */
    private const C_TILE_CELL = 'gbuilder:col-start-1 gbuilder:row-start-1 gbuilder:row-span-2 gbuilder:self-center';

    private const C_TILE_INPUT = 'gbuilder:h-[26px] gbuilder:w-full gbuilder:min-w-0 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-2 gbuilder:py-0 gbuilder:text-sm gbuilder:text-gray-900 gbuilder:placeholder:text-gray-500 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100 gbuilder:dark:placeholder:text-gray-400';

    private const C_TILE_BTN = 'gbuilder:row-start-1 gbuilder:inline-flex gbuilder:h-[26px] gbuilder:min-w-[26px] gbuilder:items-center gbuilder:justify-center gbuilder:rounded gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-2 gbuilder:text-xs gbuilder:text-gray-700 gbuilder:hover:bg-gray-100 gbuilder:disabled:opacity-40 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700';

    /** "Add item" under the rows: two lines high (44px) with 18px letters — twice the height and 1.5 times the letters of the small buttons */
    private const C_TILE_ADD = 'gbuilder:inline-flex gbuilder:h-11 gbuilder:items-center gbuilder:justify-center gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:text-lg gbuilder:text-gray-700 gbuilder:hover:bg-gray-100 gbuilder:disabled:opacity-40 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700';

    /** hidden until the icon box is hovered or has keyboard focus */
    private const C_TILE_REVEAL = 'gbuilder:opacity-0 gbuilder:peer-hover/up:opacity-100 gbuilder:peer-focus-visible/up:opacity-100';

    /** "Clear" is always there where a finger may be used (no hover to bring it up); the "Replace" cover is not — it would hide the icon */
    private const C_TILE_TOUCH = 'gbuilder:any-pointer-coarse:opacity-100';

    /** The picked file — the same object in the start of an upload and in its answer (the action hands it on) */
    private const PICKED = '{{$event.target.files[0]}}';

    /**
     * The start of an upload (icons and images alike): notes the picked file, so the answer of an older upload of the
     * same field can be told apart from the newer one (see `g7-builder.uploadStart`).
     *
     * @return array<string, mixed>
     */
    private static function uploadStart(string $kind): array
    {
        return ['handler' => 'g7-builder.uploadStart', 'params' => ['kind' => $kind, 'file' => self::PICKED]];
    }

    /**
     * The end of an upload (icons and images alike): the mark goes, and a refused file's reason shows — only while the
     * mark is still this upload's and its file the one picked last (see `g7-builder.uploadDone`).
     *
     * @return array<string, mixed>
     */
    private static function uploadDone(string $kind, string $key, ?string $msg = null): array
    {
        return ['handler' => 'g7-builder.uploadDone', 'params' => ['kind' => $kind, 'key' => "{{{$key}}}", 'file' => self::PICKED] + ($msg === null ? [] : ['msg' => $msg])];
    }

    /**
     * Item rows of a list drawn as "icon box · name over link · up, down, remove" (`row: icon_tile` — social links).
     *
     * @param  array<string, mixed>  $field  `kind: list` field with the item fields label · href · image
     * @param  callable(string): string  $update  new list expression → new sections expression
     * @return list<array<string, mixed>>
     */
    private function iconTileList(string $scope, string $name, array $field, string $valueExpr, callable $update, string $testid): array
    {
        $list = "({$valueExpr} ?? [])";
        $min = (int) ($field['min'] ?? 0);
        $max = (int) ($field['max'] ?? 0);
        $item = is_array($field['item'] ?? null) ? $field['item'] : [];
        $set = fn (string $sub, string $value): string => $update("{$list}.map((x, k) => k === ii ? {...x, {$sub}: {$value}} : x)");
        $img = "String(it.image ?? '')";
        // which item is uploading or was refused — the block and the item's place
        $key = "(blk.id + ':' + ii)";
        $tid = "{$testid}-image-{{ii + 1}}";
        $link = "String(it.href ?? '').trim().toLowerCase()";
        // one upload at a time: while a file is on its way no other icon box takes a file and the items stay where they are
        $busy = '(_local.gbIconBusy ?? null) !== null';
        // the file input is drawn again after an upload and loses keyboard focus: give it back, unless focus has moved on
        // (the id carries the column and block place — two social blocks can be on screen at once)
        $refocus = ['handler' => 'g7-builder.reveal', 'params' => ['testid' => "{{'{$testid}-image-' + (ii + 1) + '-upload-' + (ci + 1) + '-' + (bi + 1)}}", 'focus' => true, 'idle' => true]];
        // a change to the items takes a left-over upload error with it (it is tied to the item's place)
        $tidy = ['gbIconErr' => null];

        $upload = [
            'type' => 'basic',
            'name' => 'Input',
            // taken out while a file is on its way and drawn again after: a fresh input sends a change even for the same file
            'if' => "{{!({$busy})}}",
            'props' => [
                'type' => 'file',
                'accept' => '.png,.webp,.jpg,.jpeg',
                'className' => self::C_TILE_CELL.' gbuilder:peer/up gbuilder:relative gbuilder:z-10 gbuilder:size-14 gbuilder:cursor-pointer gbuilder:opacity-0',
                'aria-label' => "{{{$img} === '' ? '".self::LANG."icon_upload' : '".self::LANG."icon_replace'}}",
                'title' => self::LANG.'icon_upload_hint',
                'data-testid' => $tid.'-upload-{{ci + 1}}-{{bi + 1}}',
            ],
            'actions' => [[
                'type' => 'change',
                // closing the file dialog without a file sends nothing
                'if' => '{{($event.target.files ?? []).length > 0}}',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'gbIconBusy' => "{{{$key}}}", 'gbIconErr' => null]],
                    self::uploadStart('Icon'),
                    [
                        'handler' => 'apiCall',
                        'auth_required' => true,
                        'target' => self::ICONS_API,
                        'params' => ['method' => 'POST', 'contentType' => 'multipart/form-data', 'body' => ['icon' => '{{$event.target.files[0]}}']],
                        'onSuccess' => [
                            // the address goes onto the item of the layout as it is now — the page state seen here is the one
                            // from when the file was picked, and writing the layout back from it would undo later typing
                            ['handler' => 'g7-builder.setIcon', 'params' => ['block' => '{{blk.id}}', 'at' => '{{ii}}', 'url' => '{{response.data.url}}', 'file' => self::PICKED, 'sections' => '{{'.self::S.'}}']],
                            self::uploadDone('Icon', $key),
                            ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'gbuilderIcons']],
                            $refocus,
                        ],
                        'onError' => [
                            self::uploadDone('Icon', $key, '{{error.message}}'),
                            $refocus,
                        ],
                    ],
                ],
            ]],
        ];

        $clear = [
            'type' => 'basic',
            'name' => 'Button',
            'if' => "{{{$img} !== ''}}",
            'props' => [
                'type' => 'button',
                // the bottom 24px of the box
                'className' => self::C_TILE_CELL.' gbuilder:peer/rm gbuilder:relative gbuilder:z-30 gbuilder:mt-8 gbuilder:h-6 gbuilder:w-14 gbuilder:rounded-b-md gbuilder:bg-red-700 gbuilder:text-[11px] gbuilder:font-medium gbuilder:text-white gbuilder:hover:bg-red-800 gbuilder:hover:opacity-100 gbuilder:focus-visible:opacity-100 gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-blue-500 '.self::C_TILE_REVEAL.' '.self::C_TILE_TOUCH,
                'aria-label' => self::LANG.'icon_clear_label',
                'title' => self::LANG.'icon_clear_label',
                'data-testid' => $tid.'-clear',
            ],
            'actions' => [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    // only the item lets go of the icon; the file stays in "Uploaded icons"
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.$set('image', "''").'}}', 'dirty' => true] + $tidy],
                    // the button goes away with the icon: keyboard focus moves to the icon box
                    $refocus,
                ],
            ]],
            'text' => self::LANG.'icon_clear',
        ];

        $nameInput = $this->input('Input', ['type' => 'text', 'maxLength' => (int) ($item['label']['max'] ?? 40), 'placeholder' => self::LANG.'social_name_ph', 'aria-label' => self::LANG.'social_name_ph'], "{{it.label ?? ''}}", $set('label', '$event.target.value'), "{$testid}-label-{{ii + 1}}");
        $nameInput['props']['className'] = self::C_TILE_INPUT.' gbuilder:col-start-2 gbuilder:row-start-1';
        $linkInput = $this->input('Input', ['type' => 'text', 'inputMode' => 'url', 'maxLength' => 2048, 'spellCheck' => 'false', 'placeholder' => self::LANG.'social_link_ph', 'aria-label' => self::LANG.'social_link_label'], "{{it.href ?? ''}}", $set('href', '$event.target.value'), "{$testid}-href-{{ii + 1}}");
        $linkInput['props']['className'] = self::C_TILE_INPUT.' gbuilder:col-span-4 gbuilder:col-start-2 gbuilder:row-start-2';

        // a button that cannot be used is dimmed and says why (hover text and its name) — also while an icon is uploading
        $move = function (string $k, string $text, string $label, string $off, string $why, string $col, string $sections) use ($testid, $busy, $tidy): array {
            return $this->button(self::C_TILE_BTN.' '.$col, $text, [$this->edit($sections, $tidy)], [
                'disabled' => "{{{$off} || {$busy}}}",
                'title' => "{{{$busy} ? '".self::LANG."list_busy' : ({$off} ? '".self::LANG.$why."' : '".self::LANG.$label."')}}",
                'aria-label' => "{{{$busy} ? '".self::LANG.$label."_off.list_busy' : ({$off} ? '".self::LANG.$label.'_off.'.$why."' : '".self::LANG.$label."')}}",
                'data-testid' => "{$testid}-{$k}-{{ii + 1}}",
            ]);
        };

        $row = $this->div(self::C_TILE_ROW, [
            $upload,
            $clear,
            [
                'type' => 'basic',
                'name' => 'Span',
                'props' => [
                    'className' => self::C_TILE_CELL.' gbuilder:pointer-events-none gbuilder:flex gbuilder:size-14 gbuilder:items-center gbuilder:justify-center gbuilder:rounded-md gbuilder:border gbuilder:border-dashed gbuilder:border-gray-500 gbuilder:bg-white gbuilder:text-2xl gbuilder:text-gray-600 gbuilder:peer-hover/up:border-blue-600 gbuilder:peer-focus-visible/up:ring-2 gbuilder:peer-focus-visible/up:ring-blue-500 gbuilder:dark:border-gray-400 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-300',
                    'aria-hidden' => 'true',
                    'data-testid' => $tid.'-frame',
                ],
                'text' => "{{{$img} === '' ? '＋' : ''}}",
            ],
            [
                'type' => 'basic',
                'name' => 'Img',
                'if' => "{{{$img} !== ''}}",
                'props' => ['src' => '{{it.image}}', 'alt' => '', 'className' => self::C_TILE_CELL.' gbuilder:pointer-events-none gbuilder:size-14 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:object-contain gbuilder:dark:border-gray-600', 'data-testid' => $tid.'-preview'],
            ],
            [
                'type' => 'basic',
                'name' => 'Span',
                'if' => "{{{$img} !== ''}}",
                // pressing the box is "replace"; this is only its visible word
                'props' => [
                    'className' => self::C_TILE_CELL.' gbuilder:pointer-events-none gbuilder:z-20 gbuilder:flex gbuilder:size-14 gbuilder:items-center gbuilder:justify-center gbuilder:rounded-md gbuilder:bg-gray-900/85 gbuilder:pb-6 gbuilder:text-[11px] gbuilder:font-medium gbuilder:text-white gbuilder:peer-hover/rm:opacity-100 gbuilder:peer-focus-visible/rm:opacity-100 '.self::C_TILE_REVEAL,
                    'aria-hidden' => 'true',
                    'data-testid' => $tid.'-replace',
                ],
                'text' => self::LANG.'icon_replace_short',
            ],
            [
                'type' => 'basic',
                'name' => 'Span',
                'if' => "{{_local.gbIconBusy === {$key}}}",
                'props' => [
                    'className' => self::C_TILE_CELL.' gbuilder:z-30 gbuilder:flex gbuilder:size-14 gbuilder:items-center gbuilder:justify-center gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:text-[11px] gbuilder:text-gray-700 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200',
                    'role' => 'status',
                    'data-testid' => $tid.'-busy',
                ],
                'text' => self::LANG.'icon_uploading',
            ],
            $nameInput,
            $linkInput,
            $move('up', '↑', 'move_up', 'ii === 0', 'list_first', 'gbuilder:col-start-3', $update("ii > 0 ? {$list}.map((x, k) => k === ii - 1 ? {$list}[ii] : (k === ii ? {$list}[ii - 1] : x)) : {$list}")),
            $move('down', '↓', 'move_down', "ii >= {$list}.length - 1", 'list_last', 'gbuilder:col-start-4', $update("ii < {$list}.length - 1 ? {$list}.map((x, k) => k === ii + 1 ? {$list}[ii] : (k === ii ? {$list}[ii + 1] : x)) : {$list}")),
            $move('remove', self::LANG.'remove', 'remove', "{$list}.length <= {$min}", 'list_min', 'gbuilder:col-start-5', $update("{$list}.filter((x, k) => k !== ii)")),
            [
                'type' => 'basic',
                'name' => 'P',
                'if' => "{{!({$link} === '' || {$link}.startsWith('https://') || {$link}.startsWith('mailto:'))}}",
                'props' => ['className' => self::C_WARN.' gbuilder:col-span-full', 'data-testid' => "{$testid}-href-{{ii + 1}}-rejected"],
                'text' => self::LANG.'social_link_rejected',
            ],
            [
                'type' => 'basic',
                'name' => 'P',
                'if' => "{{_local.gbIconErr?.at === {$key}}}",
                'props' => ['className' => self::C_ERR.' gbuilder:col-span-full', 'role' => 'alert', 'data-testid' => $tid.'-error'],
                'text' => '{{_local.gbIconErr?.msg}}',
            ],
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

    /**
     * Header button that opens the "Uploaded files" card (next to "Presets").
     *
     * @return array<string, mixed>
     */
    private function iconsToggle(): array
    {
        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => ['type' => 'button', 'className' => self::C_BTN, 'aria-expanded' => '{{_local.showIcons === true}}', 'data-testid' => 'gbuilder-admin-icons-toggle'],
            'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'showIcons' => '{{_local.showIcons !== true}}']]],
            // one button for both kinds of uploaded files: icons and images (AdminImageUploads)
            'text' => self::LANG.'files_title',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function iconsPanel(): array
    {
        $usage = [];
        foreach (['current', 'history', 'unused'] as $u) {
            $node = $this->text('Span', $u === 'current' ? self::C_ROW_LABEL : self::C_MUTED, self::LANG.'icon_usage.'.$u, "{{ic.usage === '{$u}'}}");
            $node['props']['data-testid'] = 'gbuilder-admin-icon-usage-'.$u.'-{{ic.name}}';
            $usage[] = $node;
        }

        $row = $this->div(self::C_ROW, [
            ['type' => 'basic', 'name' => 'Img', 'props' => ['src' => '{{ic.url}}', 'alt' => '', 'className' => self::C_ICON_THUMB]],
            $this->text('Span', self::C_MUTED.' gbuilder:font-mono', '{{ic.name}}'),
            ...$usage,
            $this->button(self::C_BTN_SMALL, self::LANG.'icon_delete', [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderIconDel' => null]],
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderIconDel' => ['name' => '{{ic.name}}', 'usage' => '{{ic.usage}}']]],
                    ['handler' => 'openModal', 'target' => self::ICON_DELETE_MODAL],
                ],
            ]], ['data-testid' => 'gbuilder-admin-icon-delete-{{ic.name}}', 'disabled' => "{{ic.usage === 'current'}}"]),
            // the reason keeps its place (invisible when not dimmed) so the row never shifts
            [
                'type' => 'basic',
                'name' => 'Span',
                'props' => ['className' => "{{ic.in_use === true ? '".self::C_MUTED."' : '".self::C_MUTED." gbuilder:invisible'}}", 'data-testid' => 'gbuilder-admin-icon-reason-{{ic.name}}'],
                'text' => self::LANG.'icon_in_use_reason',
            ],
        ]);
        $row['iteration'] = ['source' => '{{gbuilderIcons?.data?.icons ?? []}}', 'item_var' => 'ic'];
        // "Uploaded files": the icons tab (first) and the images tab (AdminImageUploads)
        $onIcons = '_local.filesImages !== true';

        return $this->div(self::C_CARD, [
            $this->text('H3', self::C_H3, self::LANG.'files_title'),
            $this->filesTabs(),
            $this->text('P', self::C_MUTED, self::LANG.'icons_hint', "{{{$onIcons}}}"),
            $this->text('P', self::C_MUTED, self::LANG.'icons_empty', "{{{$onIcons} && (gbuilderIcons?.data?.icons?.length ?? 0) === 0}}"),
            $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-2', [$row], ['data-testid' => 'gbuilder-admin-icons-list'], "{{{$onIcons}}}"),
            ...$this->imagesTab(),
        ], ['data-testid' => 'gbuilder-admin-icons'], '{{_local.showIcons === true}}');
    }

    /**
     * @return array<string, mixed>
     */
    private function iconDeleteModal(): array
    {
        $who = '_global.gbuilderIconDel';

        return $this->confirmModal(self::ICON_DELETE_MODAL, 'icon_delete', 'DELETE',
            self::ICONS_API."/{{{$who}?.name}}{{{$who}?.usage === 'history' ? '?confirm=history' : ''}}",
            'icon_deleted', self::C_BTN_DANGER, ['showIcons' => true],
            null, $this->text('P', self::C_WARN, self::LANG.'icon_delete_history_warn', "{{{$who}?.usage === 'history'}}"),
            ['gbuilderIcons'], page: false);
    }
}
