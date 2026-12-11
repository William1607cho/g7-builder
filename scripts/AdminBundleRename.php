<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Changing a template's display name (API `PATCH admin/bundles/{page}`).
 *
 * "Change display name" in the edit view's header ({@see AdminEditView::editHeader()}) puts the template's **server list
 * `key` and `label`** into local state (`renameKey`, `renameLabel`), and this small box saves the new display name (an
 * address bar value is never put into the API path). There is no way in to change the name (key). The display name is
 * drawn only through text bindings (escaped). Classes come from the existing constants only.
 */
trait AdminBundleRename
{
    /**
     * The display name box (only while a template is picked).
     *
     * @return array<string, mixed>
     */
    private function bundleRenameForm(): array
    {
        $reset = ['handler' => 'setState', 'params' => ['target' => 'local', 'renameKey' => null, 'renameLabel' => '']];

        return $this->div(self::C_SUBCARD, [
            $this->text('Label', self::C_LABEL, self::LANG.'bundles.rename_title'),
            $this->text('Span', self::C_MUTED, "{{_local.renameKey ?? ''}}"),
            [
                'type' => 'basic',
                'name' => 'Input',
                'props' => ['className' => self::C_INPUT, 'type' => 'text', 'value' => "{{_local.renameLabel ?? ''}}", 'maxLength' => 50, 'autoComplete' => 'off', 'data-testid' => 'gbuilder-admin-bundle-rename-input'],
                'actions' => [['type' => 'change', 'handler' => 'setState', 'params' => ['target' => 'local', 'renameLabel' => '{{$event.target.value}}']]],
            ],
            $this->text('P', self::C_MUTED, self::LANG.'bundles.label_hint'),
            $this->div(self::C_INLINE, [
                $this->button(self::C_BTN_PRIMARY, self::LANG.'bundles.rename_save', [[
                    'type' => 'click',
                    'handler' => 'apiCall',
                    'auth_required' => true,
                    'target' => self::BUNDLES_API."/{{_local.renameKey ?? ''}}",
                    'params' => ['method' => 'PATCH', 'body' => ['label' => "{{_local.renameLabel ?? ''}}"]],
                    'onSuccess' => [[
                        'handler' => 'sequence',
                        'actions' => [
                            $reset,
                            ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.label_saved']],
                            ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'bundles']],
                        ],
                    ]],
                    'onError' => [['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']]],
                ]], ['data-testid' => 'gbuilder-admin-bundle-rename-save']),
                $this->button(self::C_BTN, self::LANG.'bundles.rename_cancel', [['type' => 'click'] + $reset], ['data-testid' => 'gbuilder-admin-bundle-rename-cancel']),
            ]),
        ], ['data-testid' => 'gbuilder-admin-bundle-rename'], "{{(_local.renameKey ?? '') !== ''}}");
    }
}
