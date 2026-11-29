<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * 관리자 묶음 목록의 표시 이름 바꾸기 입구(2b, 2a D-29 후속 — API `PATCH admin/bundles/{page}` 는 2a 에 있음).
 *
 * 목록 줄의 「표시 이름 바꾸기」가 그 줄의 **서버 목록 `key`·`label`** 을 지역 상태(`renameKey`·`renameLabel`)에 넣고,
 * 묶음 칸 아래 작은 칸에서 새 표시 이름을 저장한다(주소창 값은 API 경로에 넣지 않는다 — 2a D-10 과 같음).
 * 이름(키)을 바꾸는 입구는 없다. 표시 이름은 글자 바인딩으로만 그린다(이스케이프). 클래스는 기존 상수만 쓴다.
 */
trait AdminBundleRename
{
    /**
     * 목록 한 줄의 단추(홈 줄에는 없음).
     *
     * @return array<string, mixed>
     */
    private function bundleRenameButton(): array
    {
        return [
            'type' => 'basic',
            'name' => 'Button',
            'if' => '{{b.home !== true}}',
            'props' => ['type' => 'button', 'className' => self::C_BTN_SMALL, 'data-testid' => 'gbuilder-admin-bundle-rename-{{b.key}}'],
            'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'renameKey' => '{{b.key}}', 'renameLabel' => '{{b.label}}']]],
            'text' => self::LANG.'bundles.rename',
        ];
    }

    /**
     * 표시 이름 바꾸기 칸(고를 줄이 있을 때만).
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
            $this->div(self::C_BAR, [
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
