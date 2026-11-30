<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * 0.8.0 step 2: edit view tabs — "Section layout" (list, order, add, delete) and one tab per section (settings,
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
                // 0.8.0 step 3: the edit mode travels with the tab
                $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => $tab, 'mode' => '{{'.self::MODE.'}}'], self::NO_REFETCH),
            ],
        ];
    }

    /**
     * Tab bar: "Section layout", then one tab per section (horizontal scroll when it overflows).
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
            'iteration' => ['source' => '{{'.self::S.'}}', 'item_var' => 'sec', 'index_var' => 'si'],
            'props' => [
                'type' => 'button',
                'role' => 'tab',
                'className' => self::C_TAB,
                'aria-selected' => '{{'.self::TAB.' === si}}',
                'data-selected' => '{{'.self::TAB.' === si}}',
                'data-testid' => 'gbuilder-admin-tab-{{si + 1}}',
            ],
            'actions' => [$this->goTab('{{String(si + 1)}}', '{{sec.id}}')],
            'children' => $this->sectionName(),
        ];

        return $this->div(self::C_TABS, [$layoutTab, $sectionTab], ['role' => 'tablist', 'aria-label' => self::LANG.'tabs_label', 'data-testid' => 'gbuilder-admin-tabs']);
    }

    /**
     * Section name parts (tab and layout list row): "섹션" N, then the first block title cut at the end.
     *
     * @return list<array<string, mixed>>
     */
    private function sectionName(): array
    {
        return [
            $this->text('Span', self::C_SEC_NO, self::LANG.'section'),
            $this->text('Span', self::C_SEC_NO, '{{si + 1}}'),
            $this->text('Span', self::C_SEC_TITLE, "{{sec.columns?.[0]?.blocks?.[0]?.props?.title ?? ''}}", "{{(sec.columns?.[0]?.blocks?.[0]?.props?.title ?? '') !== ''}}"),
        ];
    }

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
