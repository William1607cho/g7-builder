<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Schema\IconSet;

/**
 * Icon picker: every icon field (board block title icons, button items, hero buttons, feature grid items) shows the
 * chosen icon, its name and a "Change" button; "Change" opens one dialog with a name filter and the icon grid
 * (first cell "No icon"). Cells show the picture only — the name is the accessible name and the hover title.
 * The current icon is marked by the border colour only (same border width, nothing moves). Picking writes the value,
 * closes the dialog and gives focus back to "Change". Stored values and visitor output are unchanged (the icon name).
 *
 * The button remembers where the field is (`_global.gbIcon`: section tab · column · block · list item · list name,
 * the block type for the title, the current value, whether the field needs an icon, the button test id) and pins the
 * edited sections in `_local` — the dialog writes them back through `$parent._local` (same as the add-block dialog).
 */
trait AdminIconPicker
{
    public const ICON_MODAL = 'gbuilder_icon_modal';

    /** Fixed slots so picking another icon does not move the "Change" button */
    private const C_ICON_SLOT = 'gbuilder:inline-flex gbuilder:size-5 gbuilder:shrink-0 gbuilder:items-center gbuilder:justify-center';

    private const C_ICON_NAME = 'gbuilder:w-36 gbuilder:truncate gbuilder:text-sm gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    private const C_ICON_TILES = 'gbuilder:grid gbuilder:grid-cols-8 gbuilder:gap-2';

    /** Narrow screens (engine `responsive`, 0–639px): fewer columns, the grid scrolls inside the dialog */
    private const C_ICON_TILES_M = 'gbuilder:grid gbuilder:grid-cols-5 gbuilder:gap-2';

    private const C_ICON_SCROLL = 'gbuilder:max-h-[60vh] gbuilder:overflow-y-auto gbuilder:p-1';

    private const C_ICON_TILE_BASE = 'gbuilder:flex gbuilder:aspect-square gbuilder:items-center gbuilder:justify-center gbuilder:rounded-md gbuilder:border-2 gbuilder:bg-white gbuilder:p-2 gbuilder:text-gray-700 gbuilder:hover:bg-blue-50 gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-blue-500 gbuilder:disabled:cursor-not-allowed gbuilder:disabled:opacity-40 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700';

    private const C_ICON_TILE_ON = self::C_ICON_TILE_BASE.' gbuilder:border-blue-600 gbuilder:dark:border-blue-400';

    private const C_ICON_TILE_OFF = self::C_ICON_TILE_BASE.' gbuilder:border-gray-200 gbuilder:dark:border-gray-600';

    /** Narrow screens for the add-block grid too: three columns */
    private const C_TILES_M = 'gbuilder:grid gbuilder:grid-cols-3 gbuilder:gap-2';

    private const ICON_G = '_global.gbIcon';

    /**
     * The field: icon slot · name (or "None" / "Unknown icon") · "Change".
     *
     * @param  string  $type  block type (dialog title)
     * @param  string  $list  list field name for item icons ('' = the block's own `icon`)
     * @return list<array<string, mixed>>
     */
    private function iconControls(string $type, string $valueExpr, string $testid, string $default, string $list = ''): array
    {
        $v = "({$valueExpr} ?? '{$default}')";
        $known = "(_local.gbIcons ?? []).map((o) => o.value).includes({$v})";
        $change = $testid.'-change-{{ci + 1}}-{{bi + 1}}';

        return [
            [
                'type' => 'basic',
                'name' => 'Span',
                'props' => ['className' => self::C_ICON_SLOT, 'aria-hidden' => 'true'],
                'children' => [[
                    'type' => 'composite',
                    'name' => 'g7-builder.Icon',
                    'if' => "{{{$v} !== '' && {$known}}}",
                    'props' => ['name' => "{{{$v}}}", 'className' => self::C_ICON_PREVIEW, 'data-testid' => $testid.'-preview'],
                ]],
            ],
            ['type' => 'basic', 'name' => 'Span', 'if' => "{{{$v} !== '' && {$known}}}", 'props' => ['className' => self::C_ICON_NAME, 'data-testid' => $testid.'-name'], 'text' => "{{{$v}}}"],
            ['type' => 'basic', 'name' => 'Span', 'if' => "{{{$v} === ''}}", 'props' => ['className' => self::C_ICON_NAME, 'data-testid' => $testid.'-none'], 'text' => self::LANG.'icon_pick.none'],
            ['type' => 'basic', 'name' => 'Span', 'if' => "{{{$v} !== '' && !{$known}}}", 'props' => ['className' => self::C_ICON_NAME, 'data-testid' => $testid.'-unknown'], 'text' => self::LANG.'icon_pick.unknown'],
            $this->button(self::C_BTN_SMALL, self::LANG.'icon_pick.change', [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbIcon' => [
                        's' => '{{'.self::TAB.'}}',
                        'c' => '{{ci}}',
                        'b' => '{{bi}}',
                        'i' => $list === '' ? -1 : '{{ii}}',
                        'l' => $list,
                        'k' => $type,
                        'v' => "{{{$v}}}",
                        'r' => $default !== '',
                        't' => $change,
                    ], 'gbIconQ' => '']],
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.self::S.'}}']],
                    ['handler' => 'openModal', 'target' => self::ICON_MODAL],
                ],
            ]], ['aria-haspopup' => 'dialog', 'data-testid' => $change]),
        ];
    }

    /**
     * New sections with the remembered field set to `$value` (read through `$parent._local` inside the dialog).
     */
    public function iconWriteExpr(string $value): string
    {
        $g = self::ICON_G;
        $props = "{...b.props, icon: {$value}}";

        foreach ($this->iconLists() as $list) {
            $props = "(({$g}?.l ?? '') === '{$list}' ? {...b.props, {$list}: (b.props?.{$list} ?? []).map((m, q) => q === ({$g}?.i ?? -1) ? {...m, icon: {$value}} : m)} : {$props})";
        }

        return self::PARENT_S.".map((x, i) => i === ({$g}?.s ?? -1) ? {...x, columns: x.columns.map((c, k) => k === ({$g}?.c ?? -1) ? "
            ."{...c, blocks: c.blocks.map((b, j) => j === ({$g}?.b ?? -1) ? {...b, props: {$props}} : b)} : c)} : x)";
    }

    /**
     * Dialog title block name: one whole translation key per block type with an icon field (a `$t:` key alone as the
     * parameter value is translated by the engine), chosen with string comparisons; anything else is empty.
     */
    private function iconTitleExpr(): string
    {
        $expr = "''";

        foreach (array_reverse($this->iconTypes()) as $type) {
            $expr = '('.self::ICON_G."?.k === '{$type}' ? '\$t:g7-builder.admin.block_type.{$type}' : {$expr})";
        }

        return $expr;
    }

    /**
     * Block types with an icon field (own or in list items), registry order.
     *
     * @return list<string>
     */
    private function iconTypes(): array
    {
        $types = [];

        foreach ($this->blocks->names() as $type) {
            foreach ($this->blocks->get($type)->fields() as $field) {
                if (($field['kind'] ?? '') === 'icon' || (($field['item']['icon']['kind'] ?? '') === 'icon')) {
                    $types[] = $type;
                    break;
                }
            }
        }

        return $types;
    }

    /**
     * List fields whose items carry an icon (from the block registry).
     *
     * @return list<string>
     */
    private function iconLists(): array
    {
        $lists = [];

        foreach ($this->blocks->names() as $type) {
            foreach ($this->blocks->get($type)->fields() as $name => $field) {
                if (($field['kind'] ?? '') === 'list' && (($field['item']['icon']['kind'] ?? '') === 'icon') && ! in_array($name, $lists, true)) {
                    $lists[] = (string) $name;
                }
            }
        }

        sort($lists);

        return $lists;
    }

    /**
     * @return array<string, mixed>
     */
    private function iconPickTile(string $value, string $label, string $testid, ?string $if = null, ?string $disabled = null, ?string $title = null): array
    {
        $g = self::ICON_G;
        $node = [
            'type' => 'basic',
            'name' => 'Button',
            'props' => [
                'type' => 'button',
                'className' => "{{{$value} === ({$g}?.v ?? '') ? '".self::C_ICON_TILE_ON."' : '".self::C_ICON_TILE_OFF."'}}",
                'aria-label' => $label,
                'title' => $title ?? $label,
                'aria-pressed' => "{{{$value} === ({$g}?.v ?? '') ? 'true' : 'false'}}",
                'data-testid' => $testid,
            ],
            'actions' => [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    // parent state first, then close (engine modal-usage rule); focus back on "Change"
                    ['handler' => 'setState', 'params' => ['target' => '$parent._local', 'sections' => '{{'.$this->iconWriteExpr($value).'}}', 'dirty' => true]],
                    ['handler' => 'closeModal', 'target' => self::ICON_MODAL],
                    ['handler' => 'g7-builder.reveal', 'params' => ['testid' => "{{{$g}?.t ?? ''}}", 'focus' => true]],
                ],
            ]],
        ];

        if ($if !== null) {
            $node = ['if' => $if] + $node;
        }

        if ($disabled !== null) {
            $node['props']['disabled'] = $disabled;
        }

        return $node;
    }

    /**
     * The dialog (engine Modal — Esc, click outside and focus trap are its defaults, like the add-block dialog).
     *
     * @return array<string, mixed>
     */
    private function iconModal(): array
    {
        $g = self::ICON_G;
        $q = "String(_global.gbIconQ ?? '').trim().toLowerCase()";
        $found = "(\$parent._local?.gbIcons ?? []).filter((o) => o.value.includes({$q}))";

        $none = [
            $this->iconPickTile("''", self::LANG.'icon_pick.no_icon', 'gbuilder-admin-icon-none', "{{{$g}?.r !== true}}"),
            $this->iconPickTile("''", self::LANG.'icon_pick.no_icon', 'gbuilder-admin-icon-none-off', "{{{$g}?.r === true}}", 'true', self::LANG.'icon_pick.required'),
        ];
        $none[1]['actions'] = [];

        $tile = $this->iconPickTile('ic.value', '{{ic.label}}', 'gbuilder-admin-icon-{{ic.value}}');
        $tile['iteration'] = ['source' => "{{{$found}}}", 'item_var' => 'ic'];
        $tile['children'] = [['type' => 'composite', 'name' => 'g7-builder.Icon', 'props' => ['name' => '{{ic.value}}', 'className' => 'gbuilder:size-6']]];
        foreach ($none as $k => $n) {
            $none[$k]['children'] = [['type' => 'basic', 'name' => 'Span', 'props' => ['className' => 'gbuilder:text-xs gbuilder:leading-tight', 'aria-hidden' => 'true'], 'text' => self::LANG.'icon_pick.none']];
        }

        return [
            'id' => self::ICON_MODAL,
            'type' => 'composite',
            'name' => 'Modal',
            'props' => [
                'title' => self::LANG.'modal.icon_title|block={{'.$this->iconTitleExpr().'}}',
                'size' => 'lg',
            ],
            'children' => [
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-3', [
                    [
                        'type' => 'basic',
                        'name' => 'Input',
                        'props' => [
                            'type' => 'search',
                            'className' => self::C_INPUT,
                            'value' => "{{_global.gbIconQ ?? ''}}",
                            'maxLength' => 40,
                            'aria-label' => self::LANG.'icon_pick.search',
                            'placeholder' => self::LANG.'icon_pick.search',
                            'data-testid' => 'gbuilder-admin-icon-search',
                        ],
                        'actions' => [['type' => 'change', 'handler' => 'setState', 'params' => ['target' => 'global', 'gbIconQ' => '{{$event.target.value}}']]],
                    ],
                    $this->text('P', self::C_MUTED, self::LANG.'icon_pick.no_result', "{{{$found}.length === 0}}"),
                    $this->div(self::C_ICON_SCROLL, [
                        $this->div(self::C_ICON_TILES, [...$none, $tile], [
                            'role' => 'group',
                            'aria-label' => self::LANG.'icon_pick.grid',
                            'data-testid' => 'gbuilder-admin-icon-grid',
                        ]) + ['responsive' => ['0-639' => ['props' => ['className' => self::C_ICON_TILES_M]]]],
                    ]),
                    $this->div('gbuilder:flex gbuilder:justify-end', [
                        $this->button(self::C_BTN, self::LANG.'modal.close', [['type' => 'click', 'handler' => 'closeModal', 'target' => self::ICON_MODAL]], ['data-testid' => 'gbuilder-admin-icon-close']),
                    ]),
                ]),
            ],
        ];
    }

    /**
     * Icon names for the dialog (screen state `_local.gbIcons`, set once — the names are the labels, no translation).
     *
     * @return list<array{value: string, label: string}>
     */
    public static function iconStateOptions(): array
    {
        $options = [];

        foreach (IconSet::names() as $name) {
            $options[] = ['value' => $name, 'label' => $name];
        }

        return $options;
    }
}
