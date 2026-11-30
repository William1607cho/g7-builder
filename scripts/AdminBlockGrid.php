<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * 0.8.0 step 2: "add block" as an icon grid (was a select box). Per column, the block types in four groups
 * (text · boards · media · layout); each tile is a button with the bundled Font Awesome icon above the block name.
 * Pressing a tile appends a block of that type with its default props at the end of the column (same values as before).
 * Keyboard: tiles are buttons (Tab moves focus, Enter/Space presses), groups carry `role=group` and a name.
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
    ];

    /** Groups shown in the grid, in this order */
    public const BLOCK_GROUPS = [
        'text' => ['text', 'html'],
        'board' => ['recent', 'popular', 'ticker', 'gallery', 'webzine'],
        'media' => ['image', 'hero'],
        'layout' => ['spacer', 'grid', 'button'],
    ];

    private const C_TILE_GROUPS = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-3';

    private const C_TILE_GROUP = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-1';

    private const C_TILES = 'gbuilder:grid gbuilder:grid-cols-[repeat(auto-fill,minmax(6rem,1fr))] gbuilder:gap-2';

    /** Tile: icon above, name below; same background as the card, visible keyboard focus */
    private const C_TILE = 'gbuilder:flex gbuilder:flex-col gbuilder:items-center gbuilder:justify-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:px-2 gbuilder:py-3 gbuilder:text-center gbuilder:text-xs gbuilder:text-gray-800 gbuilder:hover:border-blue-400 gbuilder:hover:bg-blue-50 gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-blue-500 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100 gbuilder:dark:hover:border-blue-400 gbuilder:dark:hover:bg-gray-700';

    private const C_TILE_ICON = 'gbuilder:size-6 gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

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

            $groups[] = $this->div(self::C_TILE_GROUP, [
                $this->text('Span', self::C_LABEL, self::LANG.'block_group.'.$group),
                $this->div(self::C_TILES, $tiles),
            ], ['role' => 'group', 'aria-label' => self::LANG.'block_group.'.$group]);
        }

        return $this->div(self::C_TILE_GROUPS, $groups, ['data-testid' => 'gbuilder-admin-add-block-{{ci + 1}}']);
    }

    /**
     * @return array<string, mixed>
     */
    private function blockTile(string $type): array
    {
        $props = $this->defaultsLiteral($this->blocks->get($type)->fields());
        $new = "{id: 'b' + Date.now(), type: '{$type}', props: {$props}}";

        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => ['type' => 'button', 'className' => self::C_TILE, 'data-testid' => "gbuilder-admin-add-{$type}-{{ci + 1}}"],
            'actions' => [$this->edit($this->mapColumn("{...c, blocks: [...(c.blocks ?? []), {$new}]}"))],
            'children' => [
                ['type' => 'composite', 'name' => 'g7-builder.Icon', 'props' => ['name' => self::BLOCK_ICONS[$type], 'className' => self::C_TILE_ICON]],
                // Korean names wrap between words ("HTML 직접 입력" broke inside a word)
                $this->text('Span', 'gbuilder:break-keep', self::LANG.'block_type.'.$type),
            ],
        ];
    }
}
