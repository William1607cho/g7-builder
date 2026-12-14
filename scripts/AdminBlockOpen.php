<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Block cards fold: one block's form is open at a time, the others show their head band only.
 *
 * - State: `_local.gbOpen` — the id of the open block ('' = all folded). Screen state only: it is not in the save body
 *   (sections and options only) and never sets the unsaved mark. It starts empty and is emptied wherever another layout
 *   is loaded (every `setState` that clears the sections — {@see AdminLayoutGenerator::syncOpts()}); saving keeps it (the
 *   saved layout keeps the block ids), as do section tab moves, moving and dragging.
 * - Head: the part from the block icon to the buttons is one button (`aria-expanded`, Enter and Space as any button):
 *   icon · block name · a short summary of the block (folded only, cut with an ellipsis) · ▸/▾. The drag handle and the
 *   up · down · delete buttons stay outside it, so pressing those never folds or opens anything.
 * - Form: every node of the card's form gets "this block is open" added to its condition (no wrapper — the depth limit).
 * - A new block opens (its id is made once, by the "+ add block" box); up and down scroll the moved card into view.
 * - After a save whose notes point to an emptied address field, that block opens, its section tab opens and the field
 *   gets focus ({@see noteJump()}).
 */
trait AdminBlockOpen
{
    /** "this block is open" — inside an expression where `blk` is the block */
    public const OPEN = "(_local.gbOpen ?? '') === blk.id";

    /**
     * Folded head summary per block type: the fields tried in order (the first that is not empty is shown), `list.0.field`
     * for the first item of a list. No entry: the block name only.
     */
    public const BLOCK_SUMMARY = [
        'text' => ['title'],
        'recent' => ['title'],
        'popular' => ['title'],
        'ticker' => ['title'],
        'html' => [],
        'gallery' => ['title'],
        'webzine' => ['title'],
        'spacer' => [],
        'button' => ['buttons.0.label'],
        'image' => ['caption_title', 'alt'],
        'grid' => ['items.0.title'],
        'hero' => ['title'],
        'cta' => ['title'],
        'stats' => ['items.0.label'],
        'faq' => ['items.0.q'],
        'social' => ['items.0.label'],
        'youtube' => ['title'],
        'map' => ['title'],
        'slider' => ['items.0.caption_title'],
    ];

    /** The fold button: from the icon to the buttons; grows, and wraps the buttons to a second line before it gets narrower than its name */
    private const C_BLK_TOGGLE = 'gbuilder:flex gbuilder:flex-1 gbuilder:items-center gbuilder:gap-2 gbuilder:rounded gbuilder:text-left gbuilder:cursor-pointer gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-blue-500';

    /**
     * Summary box: takes the room left (one text line high) and holds the summary placed over it, so the summary's own
     * length never counts in the button's narrowest width — the buttons wrap by the name, the summary is cut instead.
     */
    private const C_BLK_SUM_BOX = 'gbuilder:relative gbuilder:h-5 gbuilder:min-w-0 gbuilder:flex-1';

    /** Summary: dimmed (light gray-600, dark gray-400 — 4.5:1 or more on the band), cut with an ellipsis */
    private const C_BLK_SUM = 'gbuilder:absolute gbuilder:inset-0 gbuilder:truncate gbuilder:text-sm gbuilder:text-gray-600 gbuilder:dark:text-gray-400';

    private const C_BLK_ARROW = 'gbuilder:shrink-0 gbuilder:text-sm gbuilder:text-gray-600 gbuilder:dark:text-gray-400';

    /**
     * A class string that differs while the block is folded: the card loses its inner padding (no blank strip under the
     * head band) and the band is no longer pulled to the card edges, has no line under it and is rounded at the bottom
     * too. Existing classes only.
     */
    /**
     * @param  array<string, string>  $swap  class word → its folded word ('' = dropped); every word must be there
     */
    private static function foldedClass(string $open, array $swap): string
    {
        $words = explode(' ', $open);
        foreach (array_keys($swap) as $w) {
            if (! in_array($w, $words, true)) {
                throw new \RuntimeException("no class word to swap: {$w}");
            }
        }
        $folded = implode(' ', array_filter(array_map(static fn (string $w): string => $swap[$w] ?? $w, $words), static fn (string $w): bool => $w !== ''));

        return '{{'.self::OPEN." ? '{$open}' : '{$folded}'}}";
    }

    /** The block card's classes (open / folded) */
    private static function cardClass(): string
    {
        return self::foldedClass(self::C_BLK_CARD, ['gbuilder:p-3' => 'gbuilder:p-0']);
    }

    /** The head band's classes (open / folded) */
    private static function headClass(): string
    {
        return self::foldedClass(self::C_BLK_HEAD, ['gbuilder:-mx-3' => '', 'gbuilder:-mt-3' => '', 'gbuilder:rounded-t-md' => 'gbuilder:rounded-md', 'gbuilder:border-b' => '']);
    }

    /** The first save note that has a place ({@see \Plugins\G7\Builder\Schema\SanitizeResult::notePlaces()}), else null */
    private const NOTE_PLACE = '((result.data?.note_places ?? []).find((p) => p !== null && p !== undefined) ?? null)';

    /**
     * The fold button of the head band.
     *
     * @param  array<string, mixed>  $icon  block icon node
     * @param  list<array<string, mixed>>  $names  block name nodes (one per type)
     * @return array<string, mixed>
     */
    private function blockToggle(array $icon, array $names): array
    {
        $summary = '{{'.self::OPEN." ? '' : ".$this->summaryExpr().'}}';

        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => [
                'type' => 'button',
                'className' => self::C_BLK_TOGGLE,
                'aria-expanded' => '{{'.self::OPEN.'}}',
                'data-testid' => 'gbuilder-admin-blk-toggle-{{ci + 1}}-{{bi + 1}}',
            ],
            // no unsaved mark: folding is screen state only
            'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'gbOpen' => "{{".self::OPEN." ? '' : blk.id}}"]]],
            'children' => [
                $icon,
                ...$names,
                ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_BLK_SUM_BOX, 'data-testid' => 'gbuilder-admin-blk-sumbox-{{ci + 1}}-{{bi + 1}}'], 'children' => [
                    // the whole summary as a tooltip too (the line may be cut) — folded only, like the text
                    ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_BLK_SUM, 'title' => $summary, 'data-testid' => 'gbuilder-admin-blk-sum-{{ci + 1}}-{{bi + 1}}'], 'text' => $summary],
                ]],
                ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_BLK_ARROW, 'aria-hidden' => 'true', 'data-testid' => 'gbuilder-admin-blk-arrow-{{ci + 1}}-{{bi + 1}}'], 'text' => '{{'.self::OPEN." ? '▾' : '▸'}}"],
            ],
        ];
    }

    /**
     * The summary of the block in `blk` (a string, '' for none). Every registered type must have an entry, and every
     * field named there must be declared (a list item field inside the list's item declaration).
     */
    private function summaryExpr(): string
    {
        $expr = "''";

        foreach (array_reverse($this->blocks->names()) as $type) {
            if (! array_key_exists($type, self::BLOCK_SUMMARY)) {
                throw new \RuntimeException("no summary entry for block type: {$type}");
            }
            $fields = $this->blocks->get($type)->fields();
            $parts = [];
            foreach (self::BLOCK_SUMMARY[$type] as $path) {
                $bits = explode('.', $path);
                $declared = count($bits) === 3
                    ? isset($fields[$bits[0]]['item'][$bits[2]]) && ($fields[$bits[0]]['kind'] ?? '') === 'list' && $bits[1] === '0'
                    : count($bits) === 1 && isset($fields[$bits[0]]);
                if (! $declared) {
                    throw new \RuntimeException("summary field not declared: {$type}.{$path}");
                }
                $read = count($bits) === 3 ? "blk.props?.{$bits[0]}?.[0]?.{$bits[2]}" : "blk.props?.{$bits[0]}";
                $parts[] = "String({$read} ?? '').trim()";
            }
            if ($parts !== []) {
                $expr = "(blk.type === '{$type}' ? (".implode(' || ', $parts).") : {$expr})";
            }
        }

        return $expr;
    }

    /**
     * A form node of a block card shown only while that block is open: " && this block is open" is added to its condition.
     * A condition that is not one `{{…}}` expression is refused (it would be dropped without a word otherwise).
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function onlyOpen(array $node): array
    {
        if (! array_key_exists('if', $node)) {
            return ['type' => $node['type'], 'name' => $node['name'], 'if' => '{{'.self::OPEN.'}}'] + $node;
        }
        $if = $node['if'];
        if (! is_string($if) || ! str_starts_with($if, '{{') || ! str_ends_with($if, '}}') || substr_count($if, '{{') !== 1) {
            throw new \RuntimeException('a block form condition is not one expression: '.json_encode($if));
        }
        $node['if'] = '{{('.substr($if, 2, -2).') && '.self::OPEN.'}}';

        return $node;
    }

    /**
     * Up / down: move the block, then scroll its card (new place) into view — focus stays on the pressed button.
     *
     * @param  int  $step  -1 up, +1 down
     * @return array<string, mixed>
     */
    private function moveAndShow(string $sectionsExpr, int $step): array
    {
        $edit = $this->edit($sectionsExpr);

        return [
            'type' => 'click',
            'handler' => 'sequence',
            'actions' => [
                ['handler' => 'setState', 'params' => $edit['params']],
                ['handler' => 'g7-builder.reveal', 'params' => ['testid' => 'gbuilder-admin-blk-{{ci + 1}}-{{bi + '.(1 + $step).'}}', 'focus' => false]],
            ],
        ];
    }

    /**
     * The field a place points to (a builder test id): `gbuilder-admin-f-<type>-<field>`, for a list item
     * `…-<field>-<item field>-<item + 1>`. A field whose test id the reveal handler does not take (an underscore) — the
     * block card instead. `$p` is the place expression, `$sections` the saved sections.
     */
    private static function noteTarget(string $p, string $sections): string
    {
        $blocks = "({$sections}?.[{$p}.section]?.columns?.[{$p}.column]?.blocks ?? [])";
        $type = "({$blocks}.find((b) => b.id === {$p}.block)?.type ?? '')";
        $field = "('gbuilder-admin-f-' + {$type} + '-' + {$p}.field + ({$p}.item !== null && {$p}.item !== undefined ? '-' + {$p}.item_field + '-' + ({$p}.item + 1) : ''))";
        $card = "('gbuilder-admin-blk-' + ({$p}.column + 1) + '-' + ({$blocks}.findIndex((b) => b.id === {$p}.block) + 1))";

        return "({$field}.includes('_') ? {$card} : {$field})";
    }

    /**
     * After a save: when a note points to a place, open that block, its section tab (the open section id is let go —
     * the tab comes from the address) and move focus to the field. Nothing happens when no note has a place.
     *
     * @return list<array<string, mixed>>
     */
    private function noteJump(): array
    {
        $p = self::NOTE_PLACE;
        $has = "{{{$p} !== null}}";

        return [
            ['handler' => 'setState', 'if' => $has, 'params' => ['target' => 'local', 'gbOpen' => "{{{$p}?.block ?? ''}}", 'gbTabSec' => '']],
            ['if' => $has] + $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => "{{String(({$p}?.section ?? 0) + 1)}}", 'mode' => '{{'.self::MODE.'}}'], self::NO_REFETCH),
            ['handler' => 'g7-builder.reveal', 'if' => $has, 'params' => ['testid' => '{{'.self::noteTarget($p, 'result.data?.config?.sections').'}}', 'focus' => true]],
        ];
    }

    /**
     * The same for the direct save dialog: the open block and the tab's section id go into the parent state with the saved
     * layout (before the dialog closes); the tab move and the focus come after it closed.
     *
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>}  [parent state fields, actions after closing]
     */
    private function noteJumpFromDialog(): array
    {
        $p = self::NOTE_PLACE;
        $has = "{{{$p} !== null}}";

        return [
            ['gbOpen' => "{{{$p} !== null ? {$p}.block : (\$parent._local?.gbOpen ?? '')}}", 'gbTabSec' => "{{{$p} !== null ? '' : (\$parent._local?.gbTabSec ?? '')}}"],
            [
                // the dialog opens in direct edit only: the mode is written as the word (a dialog action does not read the
                // page's computed values)
                ['if' => $has] + $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => "{{String(({$p}?.section ?? 0) + 1)}}", 'mode' => 'direct'], self::NO_REFETCH),
                ['handler' => 'g7-builder.reveal', 'if' => $has, 'params' => ['testid' => '{{'.self::noteTarget($p, 'result.data?.config?.sections').'}}', 'focus' => true]],
            ],
        ];
    }
}
