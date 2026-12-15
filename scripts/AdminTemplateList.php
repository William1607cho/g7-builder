<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Template list view and address-driven selection.
 *
 * The address is the state: `?template=<key>` selects a box, `&view=edit` opens the edit view. The address value is
 * user input, so it is read only through {@see KEY} (shape check by string methods — the 7.2.0 expression evaluator
 * rejects regular expressions). The edit view (every write button) also needs the key in the server list ({@see KNOWN}).
 * A missing or malformed key falls back to home: the hidden {@see missingRedirect()} node shows a notice and clears the address.
 * Box selection, edit and back use `navigate` with `replace` (no history entries), values from the server list only.
 */
trait AdminTemplateList
{
    public const BUILDER_PATH = '/admin/plugins/g7-builder/pages';

    /** Address key shape: `home` or `embed-` + 1..32 of [a-z0-9-] */
    public const SHAPE = "(typeof query?.template === 'string' && (query.template === 'home' || (query.template.length >= 7 && query.template.length <= 38 && query.template.slice(0, 6) === 'embed-' && query.template.slice(6).split('').every((c) => 'abcdefghijklmnopqrstuvwxyz0123456789-'.includes(c)))))";

    /** Effective page key — the only page key that goes into data and write addresses */
    public const KEY = '('.self::SHAPE." ? query.template : 'home')";

    private const LIST = '(bundles?.data ?? [])';

    /** The server list has loaded (it always has the home row) */
    private const LOADED = '((bundles?.data?.length ?? 0) > 0)';

    /** Key confirmed by the server list */
    public const KNOWN = '('.self::KEY." === 'home' || ".self::LIST.'.some((x) => x.key === '.self::KEY.'))';

    public const EDITING = "(query?.view === 'edit' && ".self::KNOWN.')';

    public const MISSING = "((query?.template ?? '') !== '' && (!".self::SHAPE.' || ('.self::LOADED.' && !'.self::KNOWN.')))';

    /** Display name of the selected template (the server gives home its language string) */
    public const NAME = '('.self::LIST.'.find((x) => x.key === '.self::KEY.")?.label ?? '')";

    /**
     * Boxes to draw: the server list; when the list request failed, one home row instead so home stays reachable.
     * Only the boxes use it — address, edit and write checks ({@see KNOWN}, {@see MISSING}) read the real list.
     */
    public const BOXES = "((bundles?.data?.length ?? 0) > 0 ? bundles.data : (_local.gbListFailed === true ? [{key: 'home', home: true}] : []))";

    /** Row of the template in the edit view (empty object when the list has no such row) */
    private const CURRENT = '('.self::LIST.'.find((x) => x.key === '.self::KEY.') ?? {})';

    /** Edit header status: the list row, or — no row (list failed) — the edit data */
    public const EDIT_STATUS = '(typeof '.self::CURRENT.".published === 'boolean' ? ".self::CURRENT
        .' : {published: pageDraft?.data?.has_published === true, draft_pending: pageDraft?.data?.draft_pending === true})';

    /** List guide: a plain card under the boxes (gray-700 / dark gray-300 words — well above 4.5:1 on white / gray-800) */
    private const C_GUIDE = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-2 gbuilder:rounded-lg gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:p-4 gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    private const C_GUIDE_LIST = 'gbuilder:m-0 gbuilder:flex gbuilder:list-decimal gbuilder:flex-col gbuilder:gap-1 gbuilder:ps-5 gbuilder:break-keep gbuilder:text-sm gbuilder:leading-relaxed gbuilder:text-gray-700 gbuilder:dark:text-gray-300';

    private const C_BOX_GRID = 'gbuilder:grid gbuilder:grid-cols-[repeat(auto-fill,minmax(14rem,1fr))] gbuilder:gap-4';

    /** Selected box is highlighted through `data-selected` (the class string stays static) — border and ring only */
    private const C_BOX = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-2 gbuilder:rounded-lg gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:p-3 gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800 gbuilder:data-[selected=true]:border-blue-500 gbuilder:data-[selected=true]:ring-2 gbuilder:data-[selected=true]:ring-blue-500 gbuilder:dark:data-[selected=true]:border-blue-400 gbuilder:dark:data-[selected=true]:ring-blue-400';

    private const C_BOX_BODY = 'gbuilder:flex gbuilder:w-full gbuilder:flex-col gbuilder:gap-2 gbuilder:text-left';

    /** Box buttons: always the same three places at the box bottom */
    private const C_BOX_ACTIONS = 'gbuilder:mt-auto gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-2';

    /** A button that cannot be used here: dimmed, reason on hover (`title`), no action */
    private const C_BTN_OFF = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-2 gbuilder:py-0.5 gbuilder:text-xs gbuilder:text-gray-700 gbuilder:opacity-40 gbuilder:cursor-not-allowed gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200';

    private const C_BTN_OFF_MD = 'gbuilder:inline-flex gbuilder:items-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm gbuilder:text-gray-800 gbuilder:opacity-40 gbuilder:cursor-not-allowed gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100';

    /** The primary button that cannot be used here (same place and size, dimmed, reason on hover) */
    private const C_BTN_PRIMARY_OFF = 'gbuilder:inline-flex gbuilder:items-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:bg-blue-600 gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm gbuilder:font-medium gbuilder:text-white gbuilder:opacity-40 gbuilder:cursor-not-allowed gbuilder:dark:bg-blue-700';

    /** Status pills (list and edit view): green published, yellow draft pending, gray not published; dark = neutral background, colored text and ring */
    private const C_PILL = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-full gbuilder:px-2 gbuilder:py-0.5 gbuilder:text-xs gbuilder:font-medium gbuilder:ring-1 gbuilder:ring-inset gbuilder:dark:bg-gray-900';

    private const C_PILL_GREEN = self::C_PILL.' gbuilder:bg-green-100 gbuilder:text-green-800 gbuilder:ring-green-200 gbuilder:dark:text-green-300 gbuilder:dark:ring-green-700';

    private const C_PILL_YELLOW = self::C_PILL.' gbuilder:bg-yellow-100 gbuilder:text-yellow-800 gbuilder:ring-yellow-200 gbuilder:dark:text-yellow-200 gbuilder:dark:ring-yellow-700';

    private const C_PILL_GRAY = self::C_PILL.' gbuilder:bg-gray-100 gbuilder:text-gray-700 gbuilder:ring-gray-200 gbuilder:dark:text-gray-300 gbuilder:dark:ring-gray-600';

    /** linked pages slot — one text line */
    private const C_LINKS_SLOT = 'gbuilder:block gbuilder:h-5 gbuilder:w-full';

    private const C_BOX_ADD = 'gbuilder:flex gbuilder:min-h-40 gbuilder:flex-col gbuilder:items-center gbuilder:justify-center gbuilder:gap-1 gbuilder:rounded-lg gbuilder:border gbuilder:border-dashed gbuilder:border-gray-300 gbuilder:bg-white gbuilder:p-3 gbuilder:text-gray-600 gbuilder:hover:bg-gray-50 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-300 gbuilder:dark:hover:bg-gray-700';

    /**
     * `navigate` within the builder route — `replace`, data sources to refetch.
     *
     * @param  array<string, string>  $query
     * @param  string|null  $scroll  the engine's scroll option after the move (none: the engine default, to the top);
     *                               1.2.0 `preserve` for a section move (the page stays where it was)
     * @return array<string, mixed>
     */
    private function go(array $query, string $refetch, ?string $scroll = null): array
    {
        $params = [
            'path' => self::BUILDER_PATH,
            'replace' => true,
            'query' => $query === [] ? (object) [] : $query,
            'refetch_data_sources' => $refetch,
        ];
        if ($scroll !== null) {
            $params['scroll'] = $scroll;
        }

        return ['handler' => 'navigate', 'params' => $params];
    }

    /**
     * Local edit state reset when the selected template changes — everything that belongs to the template left behind,
     * its open "change display name" box too (it would write the new name to that template).
     *
     * @return array<string, mixed>
     */
    private function resetLocal(): array
    {
        return ['handler' => 'setState', 'params' => [
            'target' => 'local', 'sections' => null, 'dirty' => false, 'saveErrors' => null, 'saveNotes' => [], 'gbTabSec' => '', 'gbMissing' => false, 'showMore' => false, 'showHistory' => false,
            'gbLinkPage' => '', 'gbLinkWhere' => 'end', 'renameKey' => null, 'renameLabel' => '', 'gbMedia' => null,
            // 1.2.0: the last section move (its id and the screen reader line) belongs to the template left behind
            'gbMoved' => '', 'gbMoveFrom' => '', 'gbMoveTo' => '',
        ]];
    }

    /**
     * Hidden node: a missing or malformed address key shows the notice and clears the address (home). No writes.
     * The engine runs a node's `lifecycle.onMount` even when that node's own `if` is false (measured on 7.2.0),
     * so the condition sits here and the actions on the only child, which exists only when this node renders.
     *
     * @return array<string, mixed>
     */
    private function missingRedirect(): array
    {
        return [
            'id' => 'gbuilder_missing_redirect',
            'type' => 'basic',
            'name' => 'Div',
            'if' => '{{'.self::MISSING.'}}',
            'props' => ['className' => 'gbuilder:hidden', 'data-testid' => 'gbuilder-admin-missing-redirect'],
            'children' => [[
                'type' => 'basic',
                'name' => 'Span',
                'props' => ['className' => 'gbuilder:hidden'],
                'lifecycle' => ['onMount' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'gbMissing' => true]],
                    $this->go([], 'pageDraft,pageHistory'),
                ]],
            ]],
        ];
    }

    /**
     * List view: notice, template boxes, "+" box, create form.
     *
     * @return array<string, mixed>
     */
    private function listView(): array
    {
        return $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-4', [
            $this->text('P', self::C_WARN, self::LANG.'address_missing', '{{_local.gbMissing === true}}'),
            [
                'type' => 'basic',
                'name' => 'P',
                // the list request failed (engine fallback = empty list); a later successful fetch hides it
                'if' => '{{_local.gbListFailed === true && (bundles?.data?.length ?? 0) === 0}}',
                'props' => ['className' => self::C_WARN, 'role' => 'status', 'data-testid' => 'gbuilder-admin-list-failed'],
                'text' => self::LANG.'list_failed',
            ],
            $this->orphanNotice(),
            $this->div(self::C_BOX_GRID, [$this->templateBox(), $this->addBox()], ['data-testid' => 'gbuilder-admin-boxes']),
            $this->bundleCreate(),
            $this->listGuide(),
        ], ['data-testid' => 'gbuilder-admin-list'], '{{!'.self::EDITING.'}}');
    }

    /**
     * Short text guide under the boxes (always open, words only): home, other templates, the two edit modes and the
     * history, presets, preview, and why "Builder home" is dimmed. Line 6 uses the same words as the dimmed-state line
     * next to the mode buttons ("unsaved changes" — `mode_locked`). Line 7: the three section widths.
     *
     * @return array<string, mixed>
     */
    private function listGuide(): array
    {
        $items = [];
        foreach (range(1, 7) as $n) {
            $items[] = $this->text('Li', '', self::LANG.'guide.item'.$n);
        }

        return $this->div(self::C_GUIDE, [
            $this->text('H3', 'gbuilder:text-base gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100', self::LANG.'guide.title'),
            ['name' => 'Ol'] + $this->div(self::C_GUIDE_LIST, $items),
        ], ['data-testid' => 'gbuilder-admin-guide']);
    }

    /**
     * One template box (repeated over {@see BOXES}). Clicking the body selects it (address); selection changes only the
     * border.
     *
     * @return array<string, mixed>
     */
    private function templateBox(): array
    {
        $selected = self::KEY.' === b.key';
        $box = $this->div(self::C_BOX, [$this->boxBody($selected), $this->boxActions()], ['data-selected' => "{{{$selected}}}", 'data-testid' => 'gbuilder-admin-box-{{b.key}}']);
        $box['iteration'] = ['source' => '{{'.self::BOXES.'}}', 'item_var' => 'b'];

        return $box;
    }

    /**
     * The body of a template box: name, status, sketch, linked pages — one button that selects the template.
     *
     * @return array<string, mixed>
     */
    private function boxBody(string $selected): array
    {
        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => ['type' => 'button', 'className' => self::C_BOX_BODY, 'aria-pressed' => "{{{$selected}}}", 'data-testid' => 'gbuilder-admin-box-select-{{b.key}}'],
            'actions' => [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [$this->resetLocal(), $this->go(['template' => '{{b.key}}'], 'pageDraft,pageHistory')],
            ]],
            'children' => [
                $this->text('Span', self::C_H3, '{{b.label}}', "{{(b.label ?? '') !== ''}}"),
                // home row drawn when the list failed has no server label
                [
                    'type' => 'basic',
                    'name' => 'Span',
                    'if' => "{{(b.label ?? '') === '' && b.home === true}}",
                    'props' => ['className' => self::C_H3, 'data-testid' => 'gbuilder-admin-box-home-label-{{b.key}}'],
                    'text' => self::LANG.'bundles.home_label',
                ],
                $this->statusPills('b', ['data-testid' => 'gbuilder-admin-box-status-{{b.key}}']),
                // layout sketch (structure only); an empty template keeps the dashed empty frame
                $this->sketchNode('b.sketch', 'gbuilder-admin-box-thumb-{{b.key}}'),
                $this->boxLinks(),
            ],
        ];
    }

    /**
     * The buttons of a template box: "preview · edit · delete" in the same places on every box; a button that cannot be
     * used there is dimmed with the reason on hover (home: no delete; other templates: no preview).
     *
     * @return array<string, mixed>
     */
    private function boxActions(): array
    {
        return $this->div(self::C_BOX_ACTIONS, [
            [
                'type' => 'basic',
                'name' => 'A',
                'if' => '{{b.home === true}}',
                'props' => ['className' => self::C_BTN_SMALL, 'href' => '/?draft=1', 'target' => '_blank', 'rel' => 'noopener noreferrer', 'data-testid' => 'gbuilder-admin-box-preview-{{b.key}}'],
                'text' => self::LANG.'bundles.preview',
            ],
            $this->offButton(self::C_BTN_OFF, 'bundles.preview', 'bundles.preview_later', 'gbuilder-admin-box-preview-off-{{b.key}}', '{{b.home !== true}}'),
            $this->button(self::C_BTN_SMALL, self::LANG.'bundles.edit', [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [$this->resetLocal(), $this->go(['template' => '{{b.key}}', 'view' => 'edit'], 'pageDraft,pageHistory')],
            ]], ['data-testid' => 'gbuilder-admin-box-edit-{{b.key}}']),
            [
                'type' => 'basic',
                'name' => 'Button',
                'if' => '{{b.home !== true}}',
                'props' => ['type' => 'button', 'className' => self::C_BTN_SMALL, 'data-testid' => 'gbuilder-admin-box-delete-{{b.key}}'],
                'actions' => [[
                    'type' => 'click',
                    'handler' => 'sequence',
                    'actions' => [
                        ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderDelete' => null]],
                        ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderDelete' => ['key' => '{{b.key}}', 'label' => '{{b.label}}']]],
                        ['handler' => 'openModal', 'target' => self::BUNDLE_DELETE_MODAL],
                    ],
                ]],
                'text' => self::LANG.'bundles.delete',
            ],
            $this->offButton(self::C_BTN_OFF, 'bundles.delete', 'bundles.home_no_delete', 'gbuilder-admin-box-delete-off-{{b.key}}', '{{b.home === true}}'),
        ], ['data-testid' => 'gbuilder-admin-box-actions-{{b.key}}']);
    }

    /**
     * A button that cannot be used in this place: same wording and place as the real one, dimmed, `aria-disabled`,
     * the reason as `title` (shown on hover), no action. Not `disabled`, so it still takes focus and shows the reason.
     *
     * @return array<string, mixed>
     */
    private function offButton(string $class, string $textKey, string $reasonKey, string $testId, string $if): array
    {
        return [
            'type' => 'basic',
            'name' => 'Button',
            'if' => $if,
            'props' => ['type' => 'button', 'className' => $class, 'aria-disabled' => 'true', 'title' => self::LANG.$reasonKey, 'data-testid' => $testId],
            'text' => self::LANG.$textKey,
        ];
    }

    /**
     * Status pills — same look in the list and the edit view: published (green) / not published (gray) /
     * draft pending (yellow); with a pending draft both pills and "·" ("published · draft pending",
     * "not published · draft pending"). `published` unknown (no row) shows no published/not-published pill.
     *
     * @param  string  $row  expression of the template row (`b` in the list, the current row in the edit view)
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function statusPills(string $row, array $props): array
    {
        return [
            'type' => 'basic',
            'name' => 'Span',
            'props' => ['className' => 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-1'] + $props,
            'children' => [
                $this->text('Span', self::C_PILL_GREEN, self::LANG.'bundles.published', "{{{$row}.published === true}}"),
                $this->text('Span', self::C_PILL_GRAY, self::LANG.'bundles.unpublished', "{{{$row}.published === false}}"),
                $this->text('Span', self::C_MUTED, '·', "{{({$row}.published === true || {$row}.published === false) && {$row}.draft_pending === true}}"),
                $this->text('Span', self::C_PILL_YELLOW, self::LANG.'bundles.draft_pending', "{{{$row}.draft_pending === true}}"),
            ],
        ];
    }

    /**
     * "+" box — opens the create form (same rules as before: name, display name, server limit 50).
     *
     * @return array<string, mixed>
     */
    private function addBox(): array
    {
        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => ['type' => 'button', 'className' => self::C_BOX_ADD, 'aria-label' => self::LANG.'bundles.add', 'aria-expanded' => '{{_local.showCreate === true}}', 'data-testid' => 'gbuilder-admin-box-add'],
            'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'showCreate' => '{{_local.showCreate !== true}}']]],
            'children' => [
                $this->text('Span', 'gbuilder:text-3xl gbuilder:leading-none', '+'),
                $this->text('Span', 'gbuilder:text-sm', self::LANG.'bundles.add'),
            ],
        ];
    }
}
