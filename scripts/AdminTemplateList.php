<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * 0.8.0 step 1: template list view and address-driven selection.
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

    private const C_BOX_GRID = 'gbuilder:grid gbuilder:grid-cols-[repeat(auto-fill,minmax(14rem,1fr))] gbuilder:gap-4';

    /** Selected box is highlighted through `data-selected` (the class string stays static) */
    private const C_BOX = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-2 gbuilder:rounded-lg gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:p-3 gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800 gbuilder:data-[selected=true]:border-blue-500 gbuilder:data-[selected=true]:ring-2 gbuilder:data-[selected=true]:ring-blue-500 gbuilder:dark:data-[selected=true]:border-blue-400 gbuilder:dark:data-[selected=true]:ring-blue-400';

    private const C_BOX_BODY = 'gbuilder:flex gbuilder:w-full gbuilder:flex-col gbuilder:gap-2 gbuilder:text-left';

    /** ⑤ thumbnail slot — 16:10, full box width (min 14rem) */
    private const C_THUMB_SLOT = 'gbuilder:block gbuilder:aspect-[16/10] gbuilder:w-full gbuilder:rounded-md gbuilder:border gbuilder:border-dashed gbuilder:border-gray-200 gbuilder:bg-gray-50 gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-900';

    /** ④ linked pages slot — one text line */
    private const C_LINKS_SLOT = 'gbuilder:block gbuilder:h-5 gbuilder:w-full';

    private const C_BOX_ADD = 'gbuilder:flex gbuilder:min-h-40 gbuilder:flex-col gbuilder:items-center gbuilder:justify-center gbuilder:gap-1 gbuilder:rounded-lg gbuilder:border gbuilder:border-dashed gbuilder:border-gray-300 gbuilder:bg-white gbuilder:p-3 gbuilder:text-gray-600 gbuilder:hover:bg-gray-50 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-300 gbuilder:dark:hover:bg-gray-700';

    /**
     * `navigate` within the builder route — `replace`, data sources to refetch.
     *
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function go(array $query, string $refetch): array
    {
        return ['handler' => 'navigate', 'params' => [
            'path' => self::BUILDER_PATH,
            'replace' => true,
            'query' => $query === [] ? (object) [] : $query,
            'refetch_data_sources' => $refetch,
        ]];
    }

    /**
     * Local edit state reset when the selected template changes.
     *
     * @return array<string, mixed>
     */
    private function resetLocal(): array
    {
        return ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => null, 'dirty' => false, 'saveErrors' => null, 'saveNotes' => [], 'sel' => 0, 'gbMissing' => false, 'showMore' => false, 'showHistory' => false]];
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
            $this->div(self::C_BOX_GRID, [$this->templateBox(), $this->addBox()], ['data-testid' => 'gbuilder-admin-boxes']),
            $this->bundleCreate(),
        ], ['data-testid' => 'gbuilder-admin-list'], '{{!'.self::EDITING.'}}');
    }

    /**
     * One template box (repeated over the server list). Clicking selects it (address); the selected box shows
     * "preview · edit · delete" above its body (no delete for home).
     *
     * @return array<string, mixed>
     */
    private function templateBox(): array
    {
        $selected = self::KEY.' === b.key';
        $box = $this->div(self::C_BOX, [
            $this->div(self::C_INLINE, [
                [
                    'type' => 'basic',
                    'name' => 'A',
                    'if' => '{{b.home === true}}',
                    'props' => ['className' => self::C_BTN_SMALL, 'href' => '/?draft=1', 'target' => '_blank', 'rel' => 'noopener noreferrer', 'data-testid' => 'gbuilder-admin-box-preview-{{b.key}}'],
                    'text' => self::LANG.'bundles.preview',
                ],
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
            ], ['data-testid' => 'gbuilder-admin-box-actions-{{b.key}}'], "{{{$selected}}}"),
            [
                'type' => 'basic',
                'name' => 'Button',
                'props' => ['type' => 'button', 'className' => self::C_BOX_BODY, 'aria-pressed' => "{{{$selected}}}", 'data-testid' => 'gbuilder-admin-box-select-{{b.key}}'],
                'actions' => [[
                    'type' => 'click',
                    'handler' => 'sequence',
                    'actions' => [$this->resetLocal(), $this->go(['template' => '{{b.key}}'], 'pageDraft,pageHistory')],
                ]],
                'children' => [
                    $this->text('Span', self::C_H3, '{{b.label}}'),
                    $this->statusLine(),
                    ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_THUMB_SLOT, 'aria-hidden' => 'true', 'data-testid' => 'gbuilder-admin-box-thumb-{{b.key}}']],
                    ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_LINKS_SLOT, 'aria-hidden' => 'true', 'data-testid' => 'gbuilder-admin-box-links-{{b.key}}']],
                ],
            ],
        ], ['data-selected' => "{{{$selected}}}", 'data-testid' => 'gbuilder-admin-box-{{b.key}}']);
        $box['iteration'] = ['source' => '{{'.self::LIST.'}}', 'item_var' => 'b'];

        return $box;
    }

    /**
     * Status wording (0.8.0): published / draft pending / not published; both when there is no published layout yet.
     *
     * @return array<string, mixed>
     */
    private function statusLine(): array
    {
        return [
            'type' => 'basic',
            'name' => 'Span',
            'props' => ['className' => 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-1'],
            'children' => [
                $this->text('Span', self::C_MUTED, self::LANG.'bundles.published', '{{b.published === true && b.draft_pending !== true}}'),
                $this->text('Span', self::C_BADGE, self::LANG.'bundles.unpublished', '{{b.published !== true}}'),
                $this->text('Span', self::C_MUTED, '·', '{{b.published !== true && b.draft_pending === true}}'),
                $this->text('Span', self::C_BADGE, self::LANG.'bundles.draft_pending', '{{b.draft_pending === true}}'),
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
