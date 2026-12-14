<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * 0.8.0: the block card and its head band, drawn in one place for every block type.
 *
 * Head band (first child of the card): drag handle · the fold button (block icon — same icon as the add-block grid —,
 * bold block name, folded summary, ▸/▾ — {@see AdminBlockOpen}) · "up · down · delete" on the right. The band is pulled
 * to the card edges with negative margins, so the card keeps one level of children (depth limit) and the band spans the
 * full card width.
 * Light: gray-100 band on a white card. Dark: gray-800 band on a gray-900 card (one step lighter).
 */
trait AdminBlockHead
{
    /** Block card: darker border than other cards (gray-400 / dark gray-500) so one block's extent reads at a glance */
    private const C_BLK_CARD = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-3 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-400 gbuilder:bg-white gbuilder:p-3 gbuilder:dark:border-gray-500 gbuilder:dark:bg-gray-900';

    /** flex-wrap: in a narrow column the buttons move to a second line inside the band (the name is never cut) */
    private const C_BLK_HEAD = 'gbuilder:-mx-3 gbuilder:-mt-3 gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-2 gbuilder:rounded-t-md gbuilder:border-b gbuilder:border-gray-300 gbuilder:bg-gray-100 gbuilder:px-3 gbuilder:py-2 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800';

    private const C_BLK_HANDLE = 'gbuilder:cursor-grab gbuilder:select-none gbuilder:px-1 gbuilder:text-gray-500 gbuilder:dark:text-gray-400';

    private const C_BLK_ICON = 'gbuilder:size-4 gbuilder:shrink-0 gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    /** inside the fold button: never cut (the summary after it takes the room left) */
    private const C_BLK_NAME = 'gbuilder:shrink-0 gbuilder:whitespace-nowrap gbuilder:text-left gbuilder:text-sm gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100';

    /** Gap between block cards (was gap-2) */
    private const C_BLK_LIST = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-5';

    /**
     * @param  list<array<string, mixed>>  $buttons  up · down · delete (in this order)
     * @return array<string, mixed>
     */
    private function blockHead(array $buttons): array
    {
        $map = [];

        foreach (self::BLOCK_ICONS as $type => $icon) {
            $map[] = "{$type}: '{$icon}'";
        }

        $names = [];

        foreach ($this->blocks->names() as $type) {
            $names[] = $this->text('Span', self::C_BLK_NAME, self::LANG.'block_type.'.$type, "{{blk.type === '{$type}'}}");
        }

        $icon = ['type' => 'composite', 'name' => 'g7-builder.Icon', 'props' => ['name' => '{{({'.implode(', ', $map).'})[blk.type] ?? \'\'}}', 'className' => self::C_BLK_ICON, 'aria-hidden' => 'true']];

        // folded: not pulled to the card edges, no line under it, rounded all round (AdminBlockOpen)
        return $this->div(self::headClass(), [
            ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_BLK_HANDLE, 'data-drag-handle' => true, 'title' => self::LANG.'drag', 'aria-hidden' => 'true'], 'text' => '⋮⋮'],
            $this->blockToggle($icon, $names),
            ...$buttons,
        ], ['data-testid' => 'gbuilder-admin-blk-head-{{ci + 1}}-{{bi + 1}}']);
    }
}
