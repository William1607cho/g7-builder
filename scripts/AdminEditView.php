<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * 0.8.0 step 1: page header (both views), edit view header and the bottom button bar.
 *
 * - Header: title "페이지 빌더", small "by William", "빌더 홈", the "프리셋" toggle — same place in every view (step 2).
 * - Edit header: template name, code / copy / rename (templates only), "초안을 템플릿으로 발행" at the right end.
 * - Bottom bar: sticky at the bottom of the admin scroll area — "미리보기" (home only, as before), "초안 저장",
 *   "더보기" holding "초안 버리기" and "이력".
 * Every edit-view node carries {@see AdminTemplateList::EDITING} itself (no extra wrapper: the form depth limit).
 */
trait AdminEditView
{
    /** Bottom bar: sticky inside the scroll area, background and top border, dark variant */
    private const C_BOTTOM_BAR = 'gbuilder:sticky gbuilder:bottom-0 gbuilder:z-10 gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:justify-end gbuilder:gap-2 gbuilder:border-t gbuilder:border-gray-200 gbuilder:bg-white gbuilder:py-3 gbuilder:pl-4 gbuilder:pr-20 gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    /** "More" menu: opens upward, right edge on the "More" button */
    private const C_MORE_MENU = 'gbuilder:absolute gbuilder:bottom-full gbuilder:right-0 gbuilder:z-20 gbuilder:mb-2 gbuilder:flex gbuilder:flex-col gbuilder:items-stretch gbuilder:gap-2 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:p-2 gbuilder:shadow-lg gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    private const C_H1 = 'gbuilder:text-2xl gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100';

    private const C_H1_M = 'gbuilder:text-xl gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100';

    /**
     * Header row (0.8.0 step 2): "Page builder" · small "by William" · "Builder home" · "Presets" — one node for every view.
     * "Builder home" goes to the list with the template in view still selected and folds the presets; like the old
     * "Back to list" it is blocked while the edit view has unsaved changes (no warning dialog).
     *
     * @return array<string, mixed>
     */
    private function header(): array
    {
        return $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-1', [
            $this->div(self::C_INLINE, [
                [
                    'type' => 'basic',
                    'name' => 'H1',
                    'props' => ['className' => self::C_H1],
                    'responsive' => ['0-639' => ['props' => ['className' => self::C_H1_M]]],
                    'text' => self::LANG.'title',
                ],
                $this->text('Span', self::C_MUTED, self::LANG.'by'),
                $this->button(self::C_BTN, self::LANG.'builder_home', [[
                    'type' => 'click',
                    'handler' => 'sequence',
                    'actions' => [
                        ['handler' => 'setState', 'params' => ['target' => 'local', 'showPresets' => false, 'showMore' => false]],
                        $this->go(['template' => '{{'.self::KEY.'}}'], 'bundles'),
                    ],
                ]], [
                    'data-testid' => 'gbuilder-admin-home',
                    'disabled' => '{{'.self::EDITING.' && _local.dirty === true}}',
                ]),
                [
                    'type' => 'basic',
                    'name' => 'Button',
                    'props' => ['type' => 'button', 'className' => self::C_BTN, 'aria-expanded' => '{{_local.showPresets === true}}', 'data-testid' => 'gbuilder-admin-presets-toggle'],
                    'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'showPresets' => '{{_local.showPresets !== true}}']]],
                    'text' => self::LANG.'presets',
                ],
            ]),
            $this->text('P', self::C_MUTED, self::LANG.'description'),
        ], ['data-testid' => 'gbuilder-admin-header']);
    }

    /**
     * @return array<string, mixed>
     */
    private function editHeader(): array
    {
        $template = '{{'.self::KEY.' !== \'home\'}}';
        $current = self::LIST.'.find((x) => x.key === '.self::KEY.')';

        // the name side shrinks; the publish side keeps its width at the right end and wraps to its own line when narrow
        return $this->div('gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:justify-between gbuilder:gap-3', [
            $this->div(self::C_INLINE.' gbuilder:min-w-0 gbuilder:flex-1', [
                $this->text('H2', self::C_H2, '{{'.self::NAME.'}}'),
                // list row first; when the list could not be loaded, the edit data (no empty pills)
                $this->statusPills(self::EDIT_STATUS, ['data-testid' => 'gbuilder-admin-edit-status']),
                $this->text('Span', self::C_MUTED, "{{{$current}?.code ?? ''}}", $template),
                [
                    'type' => 'basic',
                    'name' => 'Button',
                    'if' => $template,
                    'props' => ['type' => 'button', 'className' => self::C_BTN_SMALL, 'data-testid' => 'gbuilder-admin-copy'],
                    'actions' => [[
                        'type' => 'click',
                        'handler' => 'g7-builder.copyCode',
                        'params' => ['text' => "{{{$current}?.code ?? ''}}"],
                        'onSuccess' => [['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.code_copied']]],
                        'onError' => [['handler' => 'toast', 'params' => ['type' => 'error', 'message' => self::LANG.'messages.code_copy_failed']]],
                    ]],
                    'text' => self::LANG.'bundles.copy',
                ],
                [
                    'type' => 'basic',
                    'name' => 'Button',
                    'if' => $template,
                    'props' => ['type' => 'button', 'className' => self::C_BTN_SMALL, 'data-testid' => 'gbuilder-admin-rename'],
                    'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'renameKey' => "{{{$current}?.key ?? ''}}", 'renameLabel' => "{{{$current}?.label ?? ''}}"]]],
                    'text' => self::LANG.'bundles.rename',
                ],
                // 0.8.0 step 3: edit mode (AdminEditMode)
                $this->modeSwitch(),
            ]),
            $this->div(self::C_BAR.' gbuilder:ml-auto gbuilder:shrink-0', [
                // 0.8.0 step 3: draft edit only — copy the published layout into the draft, publish the draft
                ...$this->copyButtons(),
                ['type' => 'basic', 'name' => 'Button', 'if' => '{{'.self::MODE." === 'draft' && pageDraft?.data?.has_draft === true}}"] + $this->button(self::C_BTN_PRIMARY.' gbuilder:whitespace-nowrap', self::LANG.'publish_template', [['type' => 'click', 'handler' => 'openModal', 'target' => 'gbuilder_publish_modal']], [
                    'data-testid' => 'gbuilder-admin-publish',
                    'disabled' => '{{_local.dirty === true}}',
                ]),
                // no saved draft (home included): same place, dimmed with the reason (the server still refuses `no_draft`)
                $this->offButton(self::C_BTN_PRIMARY_OFF.' gbuilder:whitespace-nowrap', 'publish_template', 'no_draft_reason', 'gbuilder-admin-publish-off', '{{'.self::MODE." === 'draft' && pageDraft?.data?.has_draft !== true}}"),
            ]),
        ], ['data-testid' => 'gbuilder-admin-edit-header'], '{{'.self::EDITING.'}}');
    }

    /**
     * Bottom bar (step 2): right-aligned "More" · "Preview" · "Save draft" (primary at the right end, like the core
     * settings bar). "More" opens upward above its button, so the bar never grows or pushes buttons. Fixed padding:
     * 16px left, 12px top/bottom, 80px right — room for the core layout editor button, which stays visible.
     *
     * @return array<string, mixed>
     */
    /**
     * The "More" menu: opens upward above its button, right-aligned to it; on narrow screens (engine range 0–639)
     * left-aligned instead, so the longer slot items never run past the left edge.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function moreMenu(array $items, array $props, string $if): array
    {
        $menu = $this->div(self::C_MORE_MENU, $items, $props, $if);
        $menu['responsive'] = ['0-639' => ['props' => ['className' => str_replace('gbuilder:right-0', 'gbuilder:left-0', self::C_MORE_MENU)]]];

        return $menu;
    }

    private function bottomBar(): array
    {
        return $this->div(self::C_BOTTOM_BAR, [
            $this->div('gbuilder:relative', [
                $this->button(self::C_BTN, self::LANG.'more', [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'showMore' => '{{_local.showMore !== true}}']]], [
                    'data-testid' => 'gbuilder-admin-more',
                    'aria-expanded' => '{{_local.showMore === true}}',
                ]),
                $this->moreMenu([
                    $this->button(self::C_BTN_DANGER.' gbuilder:whitespace-nowrap', self::LANG.'discard', [['type' => 'click', 'handler' => 'openModal', 'target' => 'gbuilder_discard_modal']], [
                        'data-testid' => 'gbuilder-admin-discard',
                        'disabled' => "{{pageDraft?.data?.source !== 'draft'}}",
                    ]),
                    [
                        'type' => 'basic',
                        'name' => 'Button',
                        'props' => ['type' => 'button', 'className' => self::C_BTN.' gbuilder:whitespace-nowrap', 'aria-expanded' => '{{_local.showHistory === true}}', 'data-testid' => 'gbuilder-admin-history-toggle'],
                        'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'showHistory' => '{{_local.showHistory !== true}}']]],
                        'children' => [
                            $this->text('Span', '', self::LANG.'history', '{{_local.showHistory !== true}}'),
                            $this->text('Span', '', self::LANG.'history_hide', '{{_local.showHistory === true}}'),
                        ],
                    ],
                    // preset slots: overwrite slot 1–4 with this layout (AdminPresetSlots)
                    ...$this->slotMenuItems(),
                ], ['data-testid' => 'gbuilder-admin-more-menu'], '{{_local.showMore === true}}'),
            ], ['data-testid' => 'gbuilder-admin-more-wrap']),
            [
                'type' => 'basic',
                'name' => 'A',
                // draft preview: home only for now (other templates open through a linked page)
                'if' => '{{'.self::KEY." === 'home' && ".self::MODE." === 'draft'}}",
                'props' => ['className' => self::C_BTN, 'href' => '/?draft=1', 'target' => '_blank', 'rel' => 'noopener noreferrer', 'data-testid' => 'gbuilder-admin-preview'],
                'text' => self::LANG.'preview',
            ],
            $this->offButton(self::C_BTN_OFF_MD, 'preview', 'bundles.preview_later', 'gbuilder-admin-preview-off', '{{'.self::KEY." !== 'home' && ".self::MODE." === 'draft'}}"),
            // direct edit: same place, dimmed — saving shows the change to visitors at once
            $this->offButton(self::C_BTN_OFF_MD, 'preview', 'preview_direct_reason', 'gbuilder-admin-preview-direct-off', '{{'.self::MODE." === 'direct'}}"),
            // 0.8.0 step 3: the primary button follows the edit mode — "Save draft" / "Save" (dialog first)
            ['type' => 'basic', 'name' => 'Button', 'if' => '{{'.self::MODE." === 'draft'}}"] + $this->button(self::C_BTN_PRIMARY, self::LANG.'save', [$this->saveAction()], ['data-testid' => 'gbuilder-admin-save']),
            // nothing edited, or the published layout could not be read (`invalid` — saving would replace it with the
            // empty layout shown): "Save" is dimmed
            ['type' => 'basic', 'name' => 'Button', 'if' => '{{'.self::MODE." === 'direct'}}"] + $this->button(self::C_BTN_PRIMARY, self::LANG.'save_direct', [['type' => 'click', 'handler' => 'openModal', 'target' => 'gbuilder_direct_modal']], [
                'data-testid' => 'gbuilder-admin-save-direct',
                'disabled' => "{{_local.dirty !== true || pageDraft?.data?.source === 'invalid'}}",
            ]),
        ], ['data-testid' => 'gbuilder-admin-bottom-bar'], '{{'.self::EDITING.'}}');
    }

    /**
     * Adds the edit-view condition to a node built elsewhere (keeps its own condition).
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function inEdit(array $node): array
    {
        $own = $node['if'] ?? null;
        $cond = self::EDITING;

        if (is_string($own) && str_starts_with($own, '{{') && str_ends_with($own, '}}')) {
            $cond .= ' && ('.substr($own, 2, -2).')';
        }

        // re-insert "if" first so the node reads the same way as the other generated nodes
        unset($node['if']);

        return ['type' => $node['type'], 'name' => $node['name'], 'if' => '{{'.$cond.'}}'] + $node;
    }

    /**
     * 0.8.0 step 3: publishing home while another plugin that draws home (g7-home-widgets) is active — one warning
     * line in the dialog; it does not block. Judged only from the active plugin list; an unknown list shows nothing.
     *
     * @return array<string, mixed>
     */
    private function homeWidgetsNotice(string $testId): array
    {
        return [
            'type' => 'basic',
            'name' => 'P',
            'if' => '{{'.self::KEY." === 'home' && (_global.activePlugins?.includes('g7-home-widgets') ?? false)}}",
            'props' => ['className' => self::C_WARN, 'role' => 'note', 'data-testid' => $testId],
            'text' => self::LANG.'modal.home_widgets_notice',
        ];
    }
}
