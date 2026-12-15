<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Schema\PageSanitizer;

/**
 * 0.8.0: edit view tabs — "Section layout" (list, order, add, delete) and one tab per section (settings,
 * columns and blocks of that section). The open tab is in the address: `&tab=layout` or `&tab=<section number from 1>`.
 *
 * The address value is user input. It is read only in the layout `computed` value {@see TAB_COMPUTED} (string-method
 * shape check like the template key — the 7.2.0 evaluator rejects regular expressions): 1–2 digits, no leading zero,
 * not above the section count, and — once a tab was opened on this screen — still the same section (by id). Anything
 * else is the "Section layout" tab; the hidden {@see tabFix()} node then rewrites the address to `tab=layout`.
 * Tab moves use `navigate` with `replace` and refetch nothing (unsaved edits stay; same route, no remount).
 */
trait AdminSectionTabs
{
    /** Address tab shape: 1–2 digits, no leading zero (sections are 1..50) */
    public const TAB_SHAPE = "(typeof query?.tab === 'string' && query.tab.length >= 1 && query.tab.length <= 2 && query.tab.split('').every((c) => '0123456789'.includes(c)) && query.tab.slice(0, 1) !== '0')";

    /** Layout `computed.gbTab`: index of the open section tab, -1 = "Section layout" */
    public const TAB_COMPUTED = '(('.self::TAB_SHAPE.' && Number(query.tab) <= '.self::S.'.length && ((_local.gbTabSec ?? \'\') === \'\' || '.self::S.'[Number(query.tab) - 1]?.id === _local.gbTabSec)) ? Number(query.tab) - 1 : -1)';

    /** The open tab everywhere else in the layout */
    public const TAB = '(_computed?.gbTab ?? -1)';

    /** A data source id that does not exist: a tab move refetches nothing (an empty list would refetch every source) */
    public const NO_REFETCH = 'gbuilderNoRefetch';

    private const C_TABS = 'gbuilder:flex gbuilder:flex-nowrap gbuilder:items-end gbuilder:gap-1 gbuilder:overflow-x-auto gbuilder:border-b gbuilder:border-gray-200 gbuilder:px-1 gbuilder:dark:border-gray-700';

    /** One tab: selected state through `data-selected` (static class string) */
    private const C_TAB = 'gbuilder:flex gbuilder:max-w-60 gbuilder:shrink-0 gbuilder:items-center gbuilder:gap-1 gbuilder:rounded-t-md gbuilder:border gbuilder:border-b-0 gbuilder:border-transparent gbuilder:px-3 gbuilder:py-2 gbuilder:text-sm gbuilder:text-gray-600 gbuilder:hover:bg-gray-100 gbuilder:dark:text-gray-300 gbuilder:dark:hover:bg-gray-800 gbuilder:data-[selected=true]:border-gray-200 gbuilder:data-[selected=true]:bg-white gbuilder:data-[selected=true]:font-semibold gbuilder:data-[selected=true]:text-gray-900 gbuilder:dark:data-[selected=true]:border-gray-700 gbuilder:dark:data-[selected=true]:bg-gray-800 gbuilder:dark:data-[selected=true]:text-gray-100';

    /** Section name: "섹션 N" never shrinks, the first block title is cut at the end */
    private const C_SEC_NO = 'gbuilder:shrink-0 gbuilder:whitespace-nowrap';

    private const C_SEC_TITLE = 'gbuilder:min-w-0 gbuilder:truncate gbuilder:text-gray-500 gbuilder:dark:text-gray-400';

    /** 1.1.0: one place per section in the tab bar — the tab, or the name box while that tab is renamed */
    private const C_TAB_PLACE = 'gbuilder:flex gbuilder:shrink-0';

    /**
     * 1.1.0 (r2): while renamed, the tab stays the selected tab — the same tab classes ({@see C_TAB}, `data-selected`),
     * "섹션 N" fixed — and only the name's place is edited: an invisible copy of the text gives the place its width
     * (nothing else moves), a see-through box with no border, padding or margin, the title's colour and no focus outline
     * lies on it. The admin template gives every text box an outer focus ring (`.input:focus`, a 2px shadow): the name
     * place clips to the box (`overflow-hidden`) and the box has square corners, so no part of that ring shows.
     */
    private const C_NAME_PLACE = 'gbuilder:relative gbuilder:min-w-0 gbuilder:overflow-hidden gbuilder:whitespace-nowrap';

    private const C_NAME_COPY = 'gbuilder:invisible gbuilder:whitespace-nowrap';

    private const C_NAME_INPUT = 'gbuilder:absolute gbuilder:inset-0 gbuilder:m-0 gbuilder:h-full gbuilder:w-full gbuilder:border-0 gbuilder:bg-transparent gbuilder:p-0 gbuilder:rounded-none gbuilder:text-sm gbuilder:font-semibold gbuilder:text-gray-500 gbuilder:focus-visible:outline-none gbuilder:dark:text-gray-400';

    /** The invisible copy: the typed text with spaces that do not fold (an empty name keeps a space-wide place for the caret) */
    private const NAME_COPY_TEXT = "{{String(_local.gbRenText ?? '') === '' ? '\u{00A0}' : String(_local.gbRenText ?? '').split(' ').join('\u{00A0}')}}";

    /** Section name limit in characters — the server's (the server cleaning is the rule) */
    public const NAME_MAX = PageSanitizer::SECTION_NAME_MAX;

    /** Letters a tag name may start with (the 7.2.0 evaluator has no regular expressions) */
    private const TAG_START = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** This section (iteration `sec`) is being renamed */
    public const RENAMING_THIS = "(_local.gbRen ?? '') !== '' && _local.gbRen === sec.id";

    /**
     * The typed name cleaned like the server's single-line plain text (tags, line breaks and tabs, repeated spaces,
     * surrounding spaces, 30 characters — code points as the server counts them). The server cleaning stays the rule.
     */
    public static function cleanNameExpr(string $text): string
    {
        $l = "'".self::TAG_START."'";
        $oneLine = "String({$text} ?? '').split('\\t').join(' ').split('\\r').join(' ').split('\\n').join(' ')";
        // control characters (C0 other than the line breaks made spaces above, DEL, C1) go
        $noControl = "[...({$oneLine})].filter((c) => c.charCodeAt(0) > 31 && (c.charCodeAt(0) < 127 || c.charCodeAt(0) > 159)).join('')";
        // comments first (`<!-- … -->`), then tags that start with a letter (`<b …>`, `</b>`); `1<2` stays
        $noComments = "{$noControl}.split('<!--').map((p, k) => k > 0 && p.includes('-->') ? p.slice(p.indexOf('-->') + 3) : (k > 0 ? '<!--' + p : p)).join('')";
        $noTags = "{$noComments}.split('<').map((p, k) => (k > 0 && p.includes('>') && ((p.length > 0 && {$l}.includes(p.slice(0, 1))) || (p.slice(0, 1) === '/' && p.length > 1 && {$l}.includes(p.slice(1, 2))))) ? p.slice(p.indexOf('>') + 1) : (k > 0 ? '<' + p : p)).join('')";
        $spaces = "{$noTags}.split(' ').filter((w) => w !== '').join(' ')";

        return "[...({$spaces})].slice(0, ".self::NAME_MAX.").join('').trim()";
    }

    /** The cleaned name being typed */
    private static function typedName(): string
    {
        return self::cleanNameExpr('_local.gbRenText');
    }

    /**
     * Go to a tab: remember which section it shows, then the address (replace, no refetch).
     *
     * @return array<string, mixed>
     */
    private function goTab(string $tab, string $sectionId): array
    {
        return [
            'type' => 'click',
            'handler' => 'sequence',
            'actions' => [
                ['handler' => 'setState', 'params' => ['target' => 'local', 'gbTabSec' => $sectionId]],
                // 0.8.0: the edit mode travels with the tab
                $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => $tab, 'mode' => '{{'.self::MODE.'}}'], self::NO_REFETCH),
            ],
        ];
    }

    /** The section moved last on this screen (its id — kept by the move steps) */
    private const MOVED_INDEX = self::S.'.findIndex((x) => x.id === _local.gbMoved)';

    /** The move steps after the order changed run only for a section moved by this very press or drop */
    private const MOVED_NOW = "(_local.gbMoved ?? '') !== '' && ".self::MOVED_INDEX.' >= 0';

    /** 1.2.0: the object particle after the old section number in the move notice (Korean; the last digit decides) */
    public const MOVE_JOSA = "(['을', '을', '를', '을', '를', '를', '을', '을', '을', '를'][Number(_local.gbMoveFrom ?? 0) % 10] ?? '을')";

    /**
     * Tab bar: "Section layout", then one tab per section (horizontal scroll when it overflows).
     *
     * 1.2.0: the section tabs are an engine sortable (horizontal) — "Section layout" stays outside it, first: it cannot be
     * dragged and nothing can be dropped before it. The handle is the text inside a section tab (not the tab button, which
     * keeps Enter and Space for choosing and renaming; not the tab being renamed, which has no handle). Dropping where it
     * was calls nothing (the engine), so it never marks the layout unsaved.
     *
     * @return array<string, mixed>
     */
    private function tabBar(): array
    {
        $layoutTab = [
            'type' => 'basic',
            'name' => 'Button',
            'props' => [
                'type' => 'button',
                'role' => 'tab',
                'className' => self::C_TAB,
                'aria-selected' => '{{'.self::TAB.' === -1}}',
                'data-selected' => '{{'.self::TAB.' === -1}}',
                'data-testid' => 'gbuilder-admin-tab-layout',
            ],
            'actions' => [$this->goTab('layout', '')],
            'text' => self::LANG.'tab_layout',
        ];
        $sectionTab = [
            'type' => 'basic',
            'name' => 'Button',
            'if' => '{{!('.self::RENAMING_THIS.')}}',
            'props' => [
                'type' => 'button',
                'role' => 'tab',
                'className' => self::C_TAB,
                'aria-selected' => '{{'.self::TAB.' === si}}',
                'data-selected' => '{{'.self::TAB.' === si}}',
                'data-testid' => 'gbuilder-admin-tab-{{si + 1}}',
            ],
            'actions' => [$this->tabPress()],
            // 1.2.0: the drag handle is the text (it takes no focus — key presses stay with the tab button)
            'children' => array_map(static function (array $part): array {
                $part['props']['data-drag-handle'] = true;

                return $part;
            }, $this->sectionName()),
        ];
        $place = [
            'type' => 'basic',
            'name' => 'Span',
            'props' => ['role' => 'presentation', 'className' => self::C_TAB_PLACE, 'data-testid' => 'gbuilder-admin-tab-place-{{si + 1}}'],
            'children' => [$sectionTab, $this->nameBox()],
        ];
        // the engine does not draw this node itself (only one wrapper per item, straight in the tab bar) — its class and
        // test id are not in the page; the wrappers take no class (the places inside keep `shrink-0`)
        $sort = [
            'type' => 'basic',
            'name' => 'Div',
            'props' => ['className' => 'gbuilder:flex gbuilder:gap-1', 'data-testid' => 'gbuilder-admin-tab-sort'],
            'sortable' => [
                'source' => '{{'.self::S.'}}',
                'itemKey' => 'id',
                'strategy' => 'horizontalList',
                'handle' => '[data-drag-handle]',
                'itemVar' => 'sec',
                'indexVar' => 'si',
            ],
            'itemTemplate' => $place,
            'actions' => [['event' => 'onSortEnd', 'handler' => 'sequence', 'actions' => $this->dropSteps()]],
        ];

        return $this->div(self::C_TABS, [$layoutTab, $sort], ['role' => 'tablist', 'aria-label' => self::LANG.'tabs_label', 'data-testid' => 'gbuilder-admin-tabs']);
    }

    /**
     * 1.2.0: a section tab dropped at a new place. The new order is the engine's sorted list; the moved section's id is
     * kept, the open section id is let go for a moment (the address number is trusted — no bounce to "Section layout"),
     * the address gets the section's new number, then the open section id is filled again, so the moved section stays
     * chosen (a tab not chosen before is chosen now). A name box still open is closed (its name was already kept when the
     * drag began: pressing elsewhere takes focus off the box first). Nothing is saved.
     *
     * @return list<array<string, mixed>>
     */
    private function dropSteps(): array
    {
        return [
            ...$this->forgetMoved(),
            ['handler' => 'setState', 'if' => '{{$sortEvent.newIndex !== $sortEvent.oldIndex}}', 'params' => [
                'target' => 'local',
                'sections' => '{{$sortedItems}}',
                'dirty' => true,
                'gbTabSec' => '',
                'gbRen' => '',
                'gbRenText' => '',
                'gbMoved' => "{{\$sortedItems[\$sortEvent.newIndex]?.id ?? ''}}",
                'gbMoveFrom' => '{{String($sortEvent.oldIndex + 1)}}',
                'gbMoveTo' => '{{String($sortEvent.newIndex + 1)}}',
            ]],
            ...$this->followMoved(),
            // the moved tab in view in the tab bar (focus stays where it is)
            ['handler' => 'g7-builder.reveal', 'if' => '{{'.self::MOVED_NOW.'}}', 'params' => ['testid' => 'gbuilder-admin-tab-{{'.self::MOVED_INDEX.' + 1}}', 'focus' => false]],
        ];
    }

    /**
     * 1.2.0: the id of an earlier move is let go first, so the steps after a move run only for a section moved now.
     *
     * @return list<array<string, mixed>>
     */
    private function forgetMoved(): array
    {
        return [['handler' => 'setState', 'if' => "{{(_local.gbMoved ?? '') !== ''}}", 'params' => ['target' => 'local', 'gbMoved' => '']]];
    }

    /**
     * 1.2.0: after the order changed — the address gets the moved section's new number (found by its id; the page does
     * not scroll), then the open section id is that section again.
     *
     * @return list<array<string, mixed>>
     */
    private function followMoved(): array
    {
        $now = '{{'.self::MOVED_NOW.'}}';
        $go = $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => '{{String('.self::MOVED_INDEX.' + 1)}}', 'mode' => '{{'.self::MODE.'}}'], self::NO_REFETCH, 'preserve');

        return [
            ['if' => $now] + $go,
            ['handler' => 'setState', 'if' => $now, 'params' => ['target' => 'local', 'gbTabSec' => '{{_local.gbMoved}}']],
        ];
    }

    /**
     * 1.2.0: the open section can move one place earlier (-1) or later (+1) — it is not at that end.
     */
    public static function moveOk(int $step): string
    {
        $t = self::TAB;
        $s = self::S;

        return $step < 0 ? "{$t} > 0 && {$t} <= {$s}.length - 1" : "{$t} >= 0 && {$t} < {$s}.length - 1";
    }

    /**
     * 1.2.0: "◀ 앞으로" / "뒤로 ▶" for the section card head (keyboard, phones) — the open section and its neighbour
     * swap. At the end the button is only marked (aria-disabled — it keeps focus, unlike `disabled`) and dimmed on the same
     * node, and pressing it does nothing: every step has a condition and the swap falls back to the sections as they are.
     * After a move: the moved section stays chosen (as after a drop), the page does not scroll, focus stays on the button
     * — or goes to the other one when this one just became the end one.
     *
     * @return list<array<string, mixed>>
     */
    private function moveButtons(): array
    {
        $t = self::TAB;
        $s = self::S;
        $out = [];

        foreach ([-1 => ['prev', 'next', '0'], 1 => ['next', 'prev', "{$s}.length - 1"]] as $step => [$name, $other, $endIndex]) {
            $ok = self::moveOk($step);
            $nb = $step < 0 ? "{$t} - 1" : "{$t} + 1";
            $swap = "({$ok}) ? {$s}.map((x, i) => i === {$nb} ? {$s}[{$t}] : (i === {$t} ? {$s}[{$nb}] : x)) : {$s}";
            $steps = [
                ...$this->forgetMoved(),
                ['handler' => 'setState', 'if' => "{{{$ok}}}", 'params' => [
                    'target' => 'local',
                    'sections' => "{{{$swap}}}",
                    'dirty' => true,
                    'gbTabSec' => '',
                    'gbRen' => '',
                    'gbRenText' => '',
                    'gbMoved' => "{{{$s}[{$t}]?.id ?? ''}}",
                    'gbMoveFrom' => "{{String({$t} + 1)}}",
                    'gbMoveTo' => "{{String({$nb} + 1)}}",
                ]],
                ...$this->followMoved(),
                // this button just became the end one (marked): focus goes to the other button, nothing scrolls
                ['handler' => 'g7-builder.reveal', 'if' => '{{'.self::MOVED_NOW.' && '.self::MOVED_INDEX." === {$endIndex}}}", 'params' => ['testid' => 'gbuilder-admin-sec-move-'.$other, 'focus' => true, 'scroll' => false]],
            ];
            $out[] = [
                'type' => 'basic',
                'name' => 'Button',
                'props' => [
                    'type' => 'button',
                    'className' => "{{'".self::C_BTN_SMALL."' + (!({$ok}) ? ' gbuilder:opacity-40' : '')}}",
                    'aria-disabled' => "{{!({$ok}) ? 'true' : 'false'}}",
                    'aria-label' => self::LANG.'section_move_'.$name.'_label',
                    'data-testid' => 'gbuilder-admin-sec-move-'.$name,
                ],
                'actions' => [['type' => 'click', 'handler' => 'sequence', 'actions' => $steps]],
                'text' => self::LANG.'section_move_'.$name,
            ];
        }

        return $out;
    }

    /**
     * 1.2.0: one line for screen readers after a move ("섹션 3을 2번째로 옮겼습니다") — always there, the text appears
     * after a move.
     *
     * @return array<string, mixed>
     */
    private function moveNotice(): array
    {
        return [
            'type' => 'basic',
            'name' => 'P',
            'props' => ['className' => 'gbuilder:sr-only', 'aria-live' => 'polite', 'aria-atomic' => 'true', 'data-testid' => 'gbuilder-admin-move-live'],
            'children' => [$this->text('Span', '', self::LANG.'section_moved|from={{_local.gbMoveFrom}}|obj={{'.self::MOVE_JOSA.'}}|to={{_local.gbMoveTo}}', "{{(_local.gbMoveTo ?? '') !== ''}}")],
        ];
    }

    /**
     * 1.1.0: pressing a section tab — a tab that is not open opens (as before); the open tab turns into its name box
     * (keyboard: the tab is a real button, so Enter and Space press it). Opening the box writes no sections and no dirty.
     *
     * @return array<string, mixed>
     */
    private function tabPress(): array
    {
        $open = '{{'.self::TAB.' === si}}';
        $closed = '{{'.self::TAB.' !== si}}';
        $go = $this->goTab('{{String(si + 1)}}', '{{sec.id}}');

        return [
            'type' => 'click',
            'handler' => 'sequence',
            'actions' => [
                // the box opens holding what the tab showed (its name, else the automatic name), all selected, nothing scrolls
                ['handler' => 'setState', 'if' => $open, 'params' => ['target' => 'local', 'gbRen' => '{{sec.id}}', 'gbRenText' => '{{'.self::SECTION_LABEL.'}}']],
                ['handler' => 'g7-builder.reveal', 'if' => $open, 'params' => ['testid' => 'gbuilder-admin-tab-name-{{si + 1}}', 'focus' => true, 'scroll' => false, 'select' => true]],
                ['if' => $closed] + $go['actions'][0],
                ['if' => $closed] + $go['actions'][1],
            ],
        ];
    }

    /**
     * 1.1.0: the name box in place of the tab being renamed.
     *
     * The box opens holding what the tab showed — the name, else the automatic name (first block title) — all selected, so
     * the tab keeps its width and typing replaces the text. Closing goes through one path — leaving the box (blur): it
     * closes the box and writes the name and dirty only when the text changed (not the opened text, not the section's
     * name, and for a section without a name not its automatic name — so that never becomes a stored name). Enter and Esc
     * do not write themselves: `g7-builder.leave` takes focus off the box a frame and a tick later, so the blur reads the
     * redrawn text — Esc first puts the opened text back, so that blur writes nothing. Then the section tab gets focus
     * again. Nothing scrolls on the way in or out (the tab bar keeps its place, also when it overflows on narrow screens).
     *
     * @return array<string, mixed>
     */
    private function nameBox(): array
    {
        $s = self::S;
        $typed = self::typedName();
        // leave the box (a frame and a tick later — its blur reads the redrawn text), then focus the tab again; nothing scrolls
        $back = [
            ['handler' => 'g7-builder.leave', 'params' => ['testid' => 'gbuilder-admin-tab-name-{{si + 1}}']],
            ['handler' => 'g7-builder.reveal', 'params' => ['testid' => 'gbuilder-admin-tab-{{si + 1}}', 'focus' => true, 'scroll' => false]],
        ];
        $label = self::SECTION_LABEL;
        $auto = self::AUTO_LABEL;
        // written only when the box text is not what it opened with, the cleaned text is not the section's name, and — for a
        // section without a name — not its automatic name either (that never becomes a stored name)
        $changed = "String(_local.gbRenText ?? '') !== ({$label}) && ({$typed}) !== (sec.name ?? '') && (".self::HAS_NAME." || ({$typed}) !== ({$auto}))";
        $named = "{$s}.map((x, k) => k === si ? (({$typed}) === '' ? Object.fromEntries(Object.entries(x).filter((e) => e[0] !== 'name')) : {...x, name: ({$typed})}) : x)";

        $input = [
            'type' => 'basic',
            'name' => 'Input',
            'props' => [
                'type' => 'text',
                'className' => self::C_NAME_INPUT,
                'value' => "{{_local.gbRenText ?? ''}}",
                'maxLength' => 200,
                'autoComplete' => 'off',
                'spellCheck' => false,
                'aria-label' => self::LANG.'section_name_label|n={{si + 1}}',
                'data-testid' => 'gbuilder-admin-tab-name-{{si + 1}}',
            ],
            'actions' => [
                ['type' => 'change', 'handler' => 'setState', 'params' => ['target' => 'local', 'gbRenText' => '{{$event.target.value}}']],
                ['type' => 'keydown', 'key' => 'Enter', 'handler' => 'sequence', 'actions' => $back],
                ['type' => 'keydown', 'key' => 'Escape', 'handler' => 'sequence', 'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'gbRenText' => '{{'.$label.'}}']],
                    ...$back,
                ]],
                ['type' => 'blur', 'handler' => 'sequence', 'actions' => [
                    // the box text as it was opened (Esc puts it back) writes nothing — even a stored name the screen
                    // cleaning would change (the server's cleaning is not always a fixed point of the screen's)
                    ['handler' => 'setState', 'if' => "{{{$changed}}}", 'params' => ['target' => 'local', 'sections' => "{{{$named}}}", 'dirty' => true]],
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'gbRen' => '', 'gbRenText' => '']],
                ]],
            ],
        ];
        $name = $this->sectionName();

        return [
            'type' => 'basic',
            'name' => 'Span',
            'if' => '{{'.self::RENAMING_THIS.'}}',
            'props' => ['role' => 'tab', 'className' => self::C_TAB, 'aria-selected' => 'true', 'data-selected' => 'true', 'data-testid' => 'gbuilder-admin-tab-edit-{{si + 1}}'],
            'children' => [
                $name[0],
                $name[1],
                [
                    'type' => 'basic',
                    'name' => 'Span',
                    'props' => ['className' => self::C_NAME_PLACE, 'data-testid' => 'gbuilder-admin-tab-name-place-{{si + 1}}'],
                    'children' => [
                        ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_NAME_COPY, 'aria-hidden' => 'true', 'data-testid' => 'gbuilder-admin-tab-name-copy-{{si + 1}}'], 'text' => self::NAME_COPY_TEXT],
                        $input,
                    ],
                ],
            ],
        ];
    }

    /**
     * Section name parts (tab and layout list row): "섹션" N, then the section's name, else the first block title — cut at the end.
     *
     * @return list<array<string, mixed>>
     */
    private function sectionName(): array
    {
        $label = self::SECTION_LABEL;
        $title = $this->text('Span', self::C_SEC_TITLE, "{{{$label}}}", "{{({$label}) !== ''}}");
        // 1.1.0: the whole name on hover (a long one is cut at the end)
        $title['props']['title'] = "{{{$label}}}";

        return [
            $this->text('Span', self::C_SEC_NO, self::LANG.'section'),
            $this->text('Span', self::C_SEC_NO, '{{si + 1}}'),
            $title,
        ];
    }

    /** 1.1.0: what follows "섹션 N" — the section's own name, else (as before) the first block's title */
    public const SECTION_LABEL = "((typeof sec.name === 'string' && sec.name !== '') ? sec.name : (sec.columns?.[0]?.blocks?.[0]?.props?.title ?? ''))";

    /** The section has its own name */
    public const HAS_NAME = "(typeof sec.name === 'string' && sec.name !== '')";

    /** The automatic name: the first block's title */
    public const AUTO_LABEL = "(sec.columns?.[0]?.blocks?.[0]?.props?.title ?? '')";

    /**
     * Hidden node: an address tab that does not open a section (malformed, out of range, or another section now)
     * rewrites the address to `tab=layout`. Waits for the draft so a reload does not lose a valid tab. No writes.
     * The condition sits here and the actions on the only child (the engine runs `onMount` even when `if` is false).
     *
     * @return array<string, mixed>
     */
    private function tabFix(): array
    {
        $cond = self::EDITING." && pageDraft?.data !== undefined && (query?.tab ?? '') !== '' && query.tab !== 'layout' && ".self::TAB.' === -1';

        return [
            'id' => 'gbuilder_tab_fix',
            'type' => 'basic',
            'name' => 'Div',
            'if' => '{{'.$cond.'}}',
            'props' => ['className' => 'gbuilder:hidden', 'data-testid' => 'gbuilder-admin-tab-fix'],
            'children' => [[
                'type' => 'basic',
                'name' => 'Span',
                'props' => ['className' => 'gbuilder:hidden'],
                'lifecycle' => ['onMount' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'gbTabSec' => '']],
                    $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => 'layout', 'mode' => '{{'.self::MODE.'}}'], self::NO_REFETCH),
                ]],
            ]],
        ];
    }
}
