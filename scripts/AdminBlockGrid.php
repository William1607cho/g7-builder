<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * 0.8.0: "add block" as an icon grid (was a select box): the block types in four groups
 * (text · boards · media · layout); each tile is a button with the bundled Font Awesome icon above the block name.
 * Pressing a tile appends a block of that type with its default props at the end of the column (same values as before).
 * Keyboard: tiles are buttons (Tab moves focus, Enter/Space presses), groups carry `role=group` and a name.
 * 0.8.0: the grid moved into one dialog opened by a "+ add block" box per column; after a pick the new block
 * card gets focus and scrolls into view (`g7-builder.reveal`).
 */
trait AdminBlockGrid
{
    /** Block type → icon (bundled Font Awesome Free 6.4.0 Solid, `resources/icons/icons.json`) — registry order */
    public const BLOCK_ICONS = [
        'text' => 'file-lines',
        'recent' => 'clock',
        'popular' => 'fire',
        'ticker' => 'bullhorn',
        'html' => 'code',
        'gallery' => 'images',
        'webzine' => 'newspaper',
        'spacer' => 'arrows-up-down',
        'button' => 'hand-pointer',
        'image' => 'image',
        'grid' => 'table-cells-large',
        'hero' => 'panorama',
        'cta' => 'flag',
        'stats' => 'chart-line',
        'faq' => 'circle-info',
        'social' => 'users',
        'youtube' => 'video',
        'map' => 'globe',
        'slider' => 'film',
    ];

    /** Groups shown in the grid, in this order */
    public const BLOCK_GROUPS = [
        'text' => ['text', 'html', 'faq', 'stats'],
        'board' => ['recent', 'popular', 'ticker', 'gallery', 'webzine'],
        // one "Image · text overlay" tile adds an image block; its form switches to the banner (hero) shape
        'media' => ['image', 'slider', 'youtube', 'map'],
        'layout' => ['spacer', 'grid', 'button', 'cta', 'social'],
    ];

    private const C_TILE_GROUPS = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-3';

    private const C_TILES = 'gbuilder:grid gbuilder:grid-cols-[repeat(auto-fill,minmax(6rem,1fr))] gbuilder:gap-2';

    /** Tile: icon above, name below; same background as the card, visible keyboard focus */
    private const C_TILE = 'gbuilder:flex gbuilder:flex-col gbuilder:items-center gbuilder:justify-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:px-2 gbuilder:py-3 gbuilder:text-center gbuilder:text-xs gbuilder:text-gray-800 gbuilder:hover:border-blue-400 gbuilder:hover:bg-blue-50 gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-blue-500 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100 gbuilder:dark:hover:border-blue-400 gbuilder:dark:hover:bg-gray-700';

    private const C_TILE_ICON = 'gbuilder:size-6 gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    /** 0.8.0: the add-block dialog */
    public const ADD_BLOCK_MODAL = 'gbuilder_add_block_modal';

    /** "+ add block" box at the end of a column — the same dashed look as the list's "+ add template" box, lower */
    private const C_BLK_ADD = 'gbuilder:flex gbuilder:w-full gbuilder:items-center gbuilder:justify-center gbuilder:gap-1 gbuilder:rounded-lg gbuilder:border gbuilder:border-dashed gbuilder:border-gray-300 gbuilder:bg-white gbuilder:p-3 gbuilder:text-sm gbuilder:text-gray-600 gbuilder:hover:bg-gray-50 gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-blue-500 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-300 gbuilder:dark:hover:bg-gray-700';

    /** The section being edited, read by the dialog through `$parent` (the page `_local`) */
    private const PARENT_S = '($parent._local?.sections ?? pageDraft?.data?.config?.sections ?? [])';

    /**
     * 0.8.0: "+ add block" box — remembers section · column · new block number, pins the edited sections in
     * `_local` (the dialog reads them through `$parent`), then opens the dialog. No edit mark until a tile is picked.
     *
     * @return array<string, mixed>
     */
    private function addBlockBox(): array
    {
        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => ['type' => 'button', 'className' => self::C_BLK_ADD, 'aria-haspopup' => 'dialog', 'data-testid' => 'gbuilder-admin-add-box-{{ci + 1}}'],
            'actions' => [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    // the new block's id is made here, once: the tile gives the block this id and opens it (AdminBlockOpen)
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbAddCol' => ['s' => '{{'.self::TAB.'}}', 'c' => '{{ci}}', 'n' => '{{(col.blocks?.length ?? 0) + 1}}', 'id' => "{{'b' + Date.now()}}"]]],
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.self::S.'}}']],
                    ['handler' => 'openModal', 'target' => self::ADD_BLOCK_MODAL],
                ],
            ]],
            'children' => [
                ['type' => 'basic', 'name' => 'Span', 'props' => ['aria-hidden' => 'true'], 'text' => '+'],
                ['type' => 'basic', 'name' => 'Span', 'text' => self::LANG.'add_block'],
            ],
        ];
    }

    /**
     * 0.8.0: the add-block dialog (engine Modal — Esc, click outside and focus trap are its defaults).
     *
     * @return array<string, mixed>
     */
    private function addBlockModal(): array
    {
        return [
            'id' => self::ADD_BLOCK_MODAL,
            'type' => 'composite',
            'name' => 'Modal',
            'props' => [
                'title' => self::LANG.'modal.add_block_title|section={{(_global.gbAddCol?.s ?? 0) + 1}}|column={{(_global.gbAddCol?.c ?? 0) + 1}}',
                'size' => 'lg',
            ],
            'children' => [
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-4', [
                    $this->addBlockGrid(),
                    $this->div('gbuilder:flex gbuilder:justify-end', [
                        $this->button(self::C_BTN, self::LANG.'modal.close', [['type' => 'click', 'handler' => 'closeModal', 'target' => self::ADD_BLOCK_MODAL]], ['data-testid' => 'gbuilder-admin-add-block-close']),
                    ]),
                ]),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function addBlockGrid(): array
    {
        $groups = [];

        foreach (self::BLOCK_GROUPS as $group => $types) {
            $tiles = [];

            foreach ($types as $type) {
                $tiles[] = $this->blockTile($type);
            }

            $groups[] = $this->div(self::C_FIELD, [
                $this->text('Span', self::C_LABEL, self::LANG.'block_group.'.$group),
                // narrow screens: three columns (engine `responsive`, like the icon dialog)
                $this->div(self::C_TILES, $tiles) + ['responsive' => ['0-639' => ['props' => ['className' => self::C_TILES_M]]]],
            ], ['role' => 'group', 'aria-label' => self::LANG.'block_group.'.$group]);
        }

        return $this->div(self::C_TILE_GROUPS, $groups, ['data-testid' => 'gbuilder-admin-add-block-grid']);
    }

    /**
     * @return array<string, mixed>
     */
    private function blockTile(string $type): array
    {
        $props = $this->defaultsLiteral($this->blocks->get($type)->fields());
        // the id the "+" box made (one value read twice — the block and the open card are the same id)
        $new = "{id: (_global.gbAddCol?.id ?? ('b' + Date.now())), type: '{$type}', props: {$props}}";
        // 0.8.0: inside the dialog — the parent's sections, the column remembered by the "+" box
        $sections = self::PARENT_S.'.map((x, i) => i === (_global.gbAddCol?.s ?? -1) ? {...x, columns: x.columns.map((c, k) => k === (_global.gbAddCol?.c ?? -1) ? '
            ."{...c, blocks: [...(c.blocks ?? []), {$new}]} : c)} : x)";

        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => ['type' => 'button', 'className' => self::C_TILE, 'data-testid' => "gbuilder-admin-add-{$type}"],
            'actions' => [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    // parent state first, then close (engine modal-usage rule)
                    // only the new block is open
                    ['handler' => 'setState', 'params' => ['target' => '$parent._local', 'sections' => '{{'.$sections.'}}', 'dirty' => true, 'gbOpen' => "{{_global.gbAddCol?.id ?? ''}}"]],
                    ['handler' => 'closeModal', 'target' => self::ADD_BLOCK_MODAL],
                    ['handler' => 'g7-builder.reveal', 'params' => ['testid' => 'gbuilder-admin-blk-{{(_global.gbAddCol?.c ?? 0) + 1}}-{{_global.gbAddCol?.n ?? 0}}', 'focus' => true]],
                ],
            ]],
            'children' => [
                ['type' => 'composite', 'name' => 'g7-builder.Icon', 'props' => ['name' => self::BLOCK_ICONS[$type], 'className' => self::C_TILE_ICON]],
                // Korean names wrap between words ("HTML 직접 입력" broke inside a word)
                $this->text('Span', 'gbuilder:break-keep', $type === 'image' ? self::LANG.'add_media_tile' : self::LANG.'block_type.'.$type),
            ],
        ];
    }
}
