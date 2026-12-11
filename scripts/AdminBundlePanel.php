<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * The admin template list's server side — the list data source, the create form and the delete dialog.
 *
 * Template keys in write addresses come only from the server list (`b.key`, create result `key`) or from the
 * shape-checked address key ({@see AdminTemplateList::KEY}). Display names are drawn as text bindings (escaped).
 * The list view itself lives in {@see AdminTemplateList}.
 */
trait AdminBundlePanel
{
    /** Template list and create API (the path keeps the older word "bundles") */
    public const BUNDLES_API = '/api/plugins/g7-builder/admin/bundles';

    /** Delete dialog */
    public const BUNDLE_DELETE_MODAL = 'gbuilder_bundle_delete_modal';

    /**
     * @return array<string, mixed>
     */
    private function bundleDataSource(): array
    {
        return [
            'id' => 'bundles',
            'label_key' => '$t:g7-builder.editor.data_source.bundles',
            'type' => 'api',
            'endpoint' => self::BUNDLES_API,
            'method' => 'GET',
            'auto_fetch' => true,
            'auth_required' => true,
            'loading_strategy' => 'progressive',
            'fallback' => ['data' => []],
            // 0.8.0: a failed list keeps the home box (AdminTemplateList::BOXES) and shows a notice
            'errorHandling' => [
                'default' => ['handler' => 'setState', 'params' => ['target' => 'local', 'gbListFailed' => true]],
            ],
        ];
    }

    /**
     * Create form under the boxes (opened by the "+" box). On success the new template is selected (server key).
     *
     * @return array<string, mixed>
     */
    private function bundleCreate(): array
    {
        $field = fn (string $key, string $state, string $testid, array $extra = []): array => $this->div(self::C_FIELD, [
            $this->text('Label', self::C_LABEL, self::LANG."bundles.{$key}_label"),
            [
                'type' => 'basic',
                'name' => 'Input',
                'props' => ['className' => self::C_INPUT, 'type' => 'text', 'value' => "{{_local.{$state} ?? ''}}", 'data-testid' => $testid] + $extra,
                'actions' => [['type' => 'change', 'handler' => 'setState', 'params' => ['target' => 'local', $state => '{{$event.target.value}}']]],
            ],
            $this->text('P', self::C_MUTED, self::LANG."bundles.{$key}_hint"),
        ]);

        return $this->div(self::C_CARD, [
            $this->text('H3', self::C_H3, self::LANG.'bundles.add'),
            $this->text('P', self::C_MUTED, self::LANG.'bundles.description'),
            $this->text('P', self::C_WARN, self::LANG.'bundles.restore_note'),
            // the page module's own preview draws the stored text as it is (codes are not expanded)
            $this->text('P', self::C_WARN, self::LANG.'bundles.preview_note'),
            [
                'type' => 'basic',
                'name' => 'Div',
                'props' => ['className' => self::C_GRID_FORM, 'data-testid' => 'gbuilder-admin-bundle-form'],
                'responsive' => ['mobile' => ['props' => ['className' => self::C_GRID_FORM_M]]],
                'children' => [
                    $field('name', 'newBundleName', 'gbuilder-admin-bundle-name', ['maxLength' => 32, 'autoComplete' => 'off']),
                    $field('label', 'newBundleLabel', 'gbuilder-admin-bundle-label', ['maxLength' => 50, 'autoComplete' => 'off']),
                ],
            ],
            $this->div(self::C_INLINE, [
                $this->button(self::C_BTN_PRIMARY, self::LANG.'bundles.create', [[
                    'type' => 'click',
                    'handler' => 'apiCall',
                    'auth_required' => true,
                    'target' => self::BUNDLES_API,
                    'params' => ['method' => 'POST', 'body' => ['name' => "{{_local.newBundleName ?? ''}}", 'label' => "{{_local.newBundleLabel ?? ''}}"]],
                    'onSuccess' => [[
                        'handler' => 'sequence',
                        'actions' => [
                            ['handler' => 'setState', 'params' => ['target' => 'local', 'newBundleName' => '', 'newBundleLabel' => '', 'showCreate' => false]],
                            ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.bundle_created']],
                            $this->resetLocal(),
                            $this->go(['template' => '{{result.data?.key}}'], 'bundles,pageDraft,pageHistory'),
                        ],
                    ]],
                    'onError' => [['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']]],
                ]], ['data-testid' => 'gbuilder-admin-bundle-create']),
            ]),
        ], ['data-testid' => 'gbuilder-admin-bundle-new'], '{{_local.showCreate === true}}');
    }

    /**
     * Delete dialog (an engine modal, not the browser's confirm): "delete with codes" or "delete template only". When
     * the template in view is deleted the screen goes home.
     *
     * @return array<string, mixed>
     */
    private function bundleDeleteModal(): array
    {
        $id = self::BUNDLE_DELETE_MODAL;
        $wasSelected = '{{'.self::KEY." === (_global.gbuilderDelete?.key ?? '')}}";

        return [
            'id' => $id,
            'type' => 'composite',
            'name' => 'Modal',
            'props' => ['title' => self::LANG.'modal.bundle_delete_title', 'size' => 'sm'],
            'children' => [
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-4', [
                    $this->text('P', 'gbuilder:text-sm gbuilder:text-gray-800 gbuilder:dark:text-gray-100', self::LANG."modal.bundle_delete_named|name={{_global.gbuilderDelete?.label ?? ''}}"),
                    $this->text('P', self::C_MUTED, "{{_global.gbuilderDelete?.key ?? ''}}"),
                    $this->text('P', self::C_MUTED, self::LANG.'modal.delete_codes_hint'),
                    $this->div('gbuilder:flex gbuilder:flex-wrap gbuilder:justify-end gbuilder:gap-2', [
                        $this->button(self::C_BTN, self::LANG.'modal.cancel', [['type' => 'click', 'handler' => 'closeModal', 'target' => $id]]),
                        // page linking: "remove the codes too" unlinks the pages first; pages left are named in a warning
                        $this->button(self::C_BTN_DANGER, self::LANG.'modal.delete_with_codes', [$this->deleteCall('?codes=1', $wasSelected)], ['data-testid' => $id.'-confirm-codes']),
                        $this->button(self::C_BTN_DANGER, self::LANG.'modal.delete_only', [$this->deleteCall('', $wasSelected)], ['data-testid' => $id.'-confirm']),
                    ]),
                ]),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function deleteCall(string $query, string $wasSelected): array
    {
        $id = self::BUNDLE_DELETE_MODAL;

        return [
            'type' => 'click',
            'handler' => 'apiCall',
            'auth_required' => true,
            'target' => self::BUNDLES_API."/{{_global.gbuilderDelete?.key ?? ''}}".$query,
            'params' => ['method' => 'DELETE'],
            'onSuccess' => [['handler' => 'sequence', 'actions' => [
                ['handler' => 'closeModal', 'target' => $id],
                ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.bundle_deleted']],
                [
                    'handler' => 'toast',
                    'if' => '{{(result.data?.codes_left?.length ?? 0) > 0}}',
                    'params' => ['type' => 'warning', 'message' => self::LANG."messages.codes_left|names={{(result.data?.codes_left ?? []).join(', ')}}"],
                ],
                ['handler' => 'toast', 'if' => '{{result.data?.codes_module_missing === true}}', 'params' => ['type' => 'warning', 'message' => self::LANG.'messages.codes_module_missing']],
                ['handler' => 'toast', 'if' => '{{result.data?.codes_truncated === true}}', 'params' => ['type' => 'warning', 'message' => self::LANG.'messages.codes_truncated']],
                ['if' => $wasSelected] + $this->go([], 'bundles,pageDraft,pageHistory'),
                ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'bundles']],
                ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageLinks']],
            ]]],
            'onError' => [['handler' => 'sequence', 'actions' => [
                ['handler' => 'closeModal', 'target' => $id],
                ['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']],
            ]]],
        ];
    }
}
