<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Admin generator — uploaded icons (social links): the item controls, the "Uploaded icons" list and its delete dialog.
 *
 * - Item field `upload_icon` (leaves only — the item row sits at the depth limit): preview of the chosen icon,
 *   "Upload icon" (the file goes to the server as soon as it is picked — not through page state — and the item gets the
 *   returned address), "Pick an uploaded icon" (select over the uploaded list; the empty choice clears it).
 * - Item field `social_link`: address input with the https / mailto hint and the "not allowed" line.
 * - List card (header button "Uploaded icons"): every icon with its use — published, draft or preset slot / history
 *   only / not used. Delete is by hand only: dimmed with the reason while in use (the reason line keeps its place, so
 *   pressing buttons never moves anything); history-only asks again with a warning.
 */
trait AdminIconUploads
{
    public const ICONS_API = '/api/plugins/g7-builder/admin/icons';

    public const ICON_DELETE_MODAL = 'gbuilder_icon_delete_modal';

    private const C_ICON_THUMB = 'gbuilder:size-8 gbuilder:shrink-0 gbuilder:rounded gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:object-contain gbuilder:dark:border-gray-600';

    /**
     * @return array<string, mixed>
     */
    private function iconsDataSource(): array
    {
        return [
            'id' => 'gbuilderIcons',
            'label_key' => '$t:g7-builder.editor.data_source.gbuilderIcons',
            'type' => 'api',
            'endpoint' => self::ICONS_API,
            'method' => 'GET',
            'auto_fetch' => true,
            'auth_required' => true,
            'loading_strategy' => 'progressive',
            'fallback' => ['data' => ['icons' => []]],
        ];
    }

    /**
     * @param  callable(string): string  $set  new value expression → new sections expression
     * @return list<array<string, mixed>>
     */
    private function uploadIconControls(string $valueExpr, callable $set, string $testid): array
    {
        $state = static fn (string $value): array => ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{'.$set($value).'}}', 'dirty' => true]];

        return [
            [
                'type' => 'basic',
                'name' => 'Img',
                'if' => "{{String({$valueExpr} ?? '') !== ''}}",
                'props' => ['src' => "{{{$valueExpr}}}", 'alt' => '', 'className' => self::C_ICON_THUMB, 'data-testid' => $testid.'-preview'],
            ],
            [
                'type' => 'basic',
                'name' => 'FileInput',
                'props' => [
                    'accept' => '.png,.webp,.jpg,.jpeg',
                    'buttonText' => self::LANG.'icon_upload',
                    'placeholder' => self::LANG.'icon_upload_hint',
                    'className' => 'gbuilder:min-w-0',
                    'data-testid' => $testid.'-upload',
                ],
                'actions' => [[
                    'type' => 'change',
                    // clearing the file choice sends a change with no file — nothing to upload then
                    'if' => '{{$event?.target?.value != null}}',
                    'handler' => 'apiCall',
                    'auth_required' => true,
                    'target' => self::ICONS_API,
                    'params' => ['method' => 'POST', 'contentType' => 'multipart/form-data', 'body' => ['icon' => '{{$event.target.value}}']],
                    'onSuccess' => [
                        $state('response.data.url'),
                        ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'gbuilderIcons']],
                    ],
                    'onError' => [['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']]],
                ]],
            ],
            [
                'type' => 'basic',
                'name' => 'Select',
                'props' => [
                    'className' => self::C_INPUT,
                    'value' => "{{{$valueExpr} ?? ''}}",
                    'options' => "{{[{value: '', label: '—'}].concat((gbuilderIcons?.data?.icons ?? []).map((i) => ({value: i.url, label: i.name})))}}",
                    'aria-label' => self::LANG.'uploaded_icon_pick',
                    'data-testid' => $testid,
                ],
                'actions' => [$this->edit($set('$event.target.value'), [], 'change')],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function socialLinkControls(string $valueExpr, callable $set, string $testid): array
    {
        $v = "String({$valueExpr} ?? '').trim().toLowerCase()";

        return [
            $this->input('Input', ['type' => 'text', 'inputMode' => 'url', 'maxLength' => 2048, 'spellCheck' => 'false', 'placeholder' => 'https://'], "{{{$valueExpr} ?? ''}}", $set('$event.target.value'), $testid),
            $this->text('P', self::C_WARN, self::LANG.'social_link_rejected', "{{!({$v} === '' || {$v}.startsWith('https://') || {$v}.startsWith('mailto:'))}}"),
        ];
    }

    /**
     * Header button that opens the "Uploaded icons" card (next to "Presets").
     *
     * @return array<string, mixed>
     */
    private function iconsToggle(): array
    {
        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => ['type' => 'button', 'className' => self::C_BTN, 'aria-expanded' => '{{_local.showIcons === true}}', 'data-testid' => 'gbuilder-admin-icons-toggle'],
            'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'showIcons' => '{{_local.showIcons !== true}}']]],
            'text' => self::LANG.'icons_title',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function iconsPanel(): array
    {
        $usage = [];
        foreach (['current', 'history', 'unused'] as $u) {
            $node = $this->text('Span', $u === 'current' ? self::C_ROW_LABEL : self::C_MUTED, self::LANG.'icon_usage.'.$u, "{{ic.usage === '{$u}'}}");
            $node['props']['data-testid'] = 'gbuilder-admin-icon-usage-'.$u.'-{{ic.name}}';
            $usage[] = $node;
        }

        $row = $this->div(self::C_ROW, [
            ['type' => 'basic', 'name' => 'Img', 'props' => ['src' => '{{ic.url}}', 'alt' => '', 'className' => self::C_ICON_THUMB]],
            $this->text('Span', self::C_MUTED.' gbuilder:font-mono', '{{ic.name}}'),
            ...$usage,
            $this->button(self::C_BTN_SMALL, self::LANG.'icon_delete', [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderIconDel' => null]],
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderIconDel' => ['name' => '{{ic.name}}', 'usage' => '{{ic.usage}}']]],
                    ['handler' => 'openModal', 'target' => self::ICON_DELETE_MODAL],
                ],
            ]], ['data-testid' => 'gbuilder-admin-icon-delete-{{ic.name}}', 'disabled' => "{{ic.usage === 'current'}}"]),
            // the reason keeps its place (invisible when not dimmed) so the row never shifts
            [
                'type' => 'basic',
                'name' => 'Span',
                'props' => ['className' => "{{ic.in_use === true ? '".self::C_MUTED."' : '".self::C_MUTED." gbuilder:invisible'}}", 'data-testid' => 'gbuilder-admin-icon-reason-{{ic.name}}'],
                'text' => self::LANG.'icon_in_use_reason',
            ],
        ]);
        $row['iteration'] = ['source' => '{{gbuilderIcons?.data?.icons ?? []}}', 'item_var' => 'ic'];

        return $this->div(self::C_CARD, [
            $this->text('H3', self::C_H3, self::LANG.'icons_title'),
            $this->text('P', self::C_MUTED, self::LANG.'icons_hint'),
            $this->text('P', self::C_MUTED, self::LANG.'icons_empty', '{{(gbuilderIcons?.data?.icons?.length ?? 0) === 0}}'),
            $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-2', [$row]),
        ], ['data-testid' => 'gbuilder-admin-icons'], '{{_local.showIcons === true}}');
    }

    /**
     * @return array<string, mixed>
     */
    private function iconDeleteModal(): array
    {
        $who = '_global.gbuilderIconDel';

        return $this->confirmModal(self::ICON_DELETE_MODAL, 'icon_delete', 'DELETE',
            self::ICONS_API."/{{{$who}?.name}}{{{$who}?.usage === 'history' ? '?confirm=history' : ''}}",
            'icon_deleted', self::C_BTN_DANGER, ['showIcons' => true],
            null, $this->text('P', self::C_WARN, self::LANG.'icon_delete_history_warn', "{{{$who}?.usage === 'history'}}"),
            ['gbuilderIcons']);
    }
}
