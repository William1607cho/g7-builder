<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * 관리자 화면의 블록 묶음 칸(2a, 명령서 5-4) — 목록·만들기·지우기·코드 복사·편집 대상 바꾸기.
 *
 * 편집 대상 페이지 키는 전역 상태 `_global.gbuilderPage`(없으면 홈)다. 값은 **서버 목록의 `key`** 에서만 넣는다
 * (주소창 값을 API 경로에 넣지 않는다). 편집 화면은 그 키로 같은 초안·이력·게시 API 를 부른다({@see AdminLayoutGenerator::API}).
 * 클래스는 기존 상수만 쓴다(빌드 CSS 그대로). 홈은 목록 맨 위(서버 순서)이고 지우기·코드 복사 입구가 없다.
 */
trait AdminBundlePanel
{
    /** 묶음 목록·만들기 API */
    public const BUNDLES_API = '/api/plugins/g7-builder/admin/bundles';

    /** 지우기 확인 모달 */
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
        ];
    }

    /**
     * 툴바 단추 — 묶음 칸 펼침.
     *
     * @return array<string, mixed>
     */
    private function bundleToggle(): array
    {
        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => ['type' => 'button', 'className' => self::C_BTN, 'data-testid' => 'gbuilder-admin-bundles-toggle'],
            'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'showBundles' => '{{_local.showBundles !== true}}']]],
            'children' => [
                $this->text('Span', '', self::LANG.'bundles.toggle', '{{_local.showBundles !== true}}'),
                $this->text('Span', '', self::LANG.'bundles.toggle_hide', '{{_local.showBundles === true}}'),
            ],
        ];
    }

    /**
     * 지금 편집 중인 페이지(홈 또는 묶음 표시 이름·키) — 표시 이름은 글자 바인딩으로만 그린다(이스케이프).
     * The publish dialog reuses this line with its own test id.
     *
     * @return array<string, mixed>
     */
    private function bundleEditing(string $testId = 'gbuilder-admin-editing'): array
    {
        $home = "(_global.gbuilderPage ?? 'home') === 'home'";
        $label = "(bundles?.data ?? []).filter((x) => x.key === _global.gbuilderPage)[0]?.label ?? ''";

        return $this->div(self::C_INLINE, [
            $this->text('Span', self::C_MUTED, self::LANG.'bundles.editing'),
            $this->text('Span', self::C_H3, self::LANG.'bundles.home_label', "{{{$home}}}"),
            $this->text('Span', self::C_H3, "{{{$label}}}", "{{!({$home})}}"),
            $this->text('Span', self::C_MUTED, '{{_global.gbuilderPage}}', "{{!({$home})}}"),
        ], ['data-testid' => $testId]);
    }

    /**
     * 묶음 칸 — 안내·만들기·목록.
     *
     * @return array<string, mixed>
     */
    private function bundlePanel(): array
    {
        return $this->div(self::C_CARD, [
            $this->text('H3', self::C_H3, self::LANG.'bundles.title'),
            $this->text('P', self::C_MUTED, self::LANG.'bundles.description'),
            $this->text('P', self::C_WARN, self::LANG.'bundles.restore_note'),
            // 2b: 페이지 모듈 관리 화면의 미리보기는 저장 원문을 그린다(펼치지 않음)
            $this->text('P', self::C_WARN, self::LANG.'bundles.preview_note'),
            $this->bundleCreate(),
            $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-2', [$this->bundleRow()]),
            $this->bundleRenameForm(),
        ], ['data-testid' => 'gbuilder-admin-bundles'], '{{_local.showBundles === true}}');
    }

    /**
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

        return $this->div(self::C_SUBCARD, [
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
            $this->div(self::C_BAR, [
                $this->button(self::C_BTN_PRIMARY, self::LANG.'bundles.create', [[
                    'type' => 'click',
                    'handler' => 'apiCall',
                    'auth_required' => true,
                    'target' => self::BUNDLES_API,
                    'params' => ['method' => 'POST', 'body' => ['name' => "{{_local.newBundleName ?? ''}}", 'label' => "{{_local.newBundleLabel ?? ''}}"]],
                    'onSuccess' => [[
                        'handler' => 'sequence',
                        'actions' => [
                            ['handler' => 'setState', 'params' => ['target' => 'local', 'newBundleName' => '', 'newBundleLabel' => '']],
                            ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.bundle_created']],
                            ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'bundles']],
                        ],
                    ]],
                    'onError' => [['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']]],
                ]], ['data-testid' => 'gbuilder-admin-bundle-create']),
            ]),
        ]);
    }

    /**
     * 목록 한 줄(반복) — 표시 이름·키·게시 여부·코드·편집·코드 복사·지우기.
     *
     * @return array<string, mixed>
     */
    private function bundleRow(): array
    {
        $current = "(_global.gbuilderPage ?? 'home') === b.key";
        $row = $this->div(self::C_ROW.' '.self::C_ROW_OFF, [
            $this->text('Span', self::C_ROW_LABEL, self::LANG.'bundles.home_label', '{{b.home === true}}'),
            $this->text('Span', self::C_ROW_LABEL, '{{b.label}}', '{{b.home !== true}}'),
            $this->text('Span', self::C_MUTED, '{{b.key}}'),
            $this->text('Span', self::C_BADGE, self::LANG.'bundles.unpublished', '{{b.published !== true}}'),
            $this->text('Span', self::C_MUTED, self::LANG.'bundles.published', '{{b.published === true}}'),
            $this->text('Span', self::C_MUTED, "{{b.published_at ?? ''}}", '{{b.published === true}}'),
            $this->text('Span', self::C_MUTED, '{{b.code}}', '{{b.home !== true}}'),
            $this->button(self::C_BTN_SMALL, self::LANG.'bundles.edit', [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderPage' => '{{b.key}}']],
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => null, 'dirty' => false, 'saveErrors' => null, 'saveNotes' => [], 'sel' => 0]],
                    ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageDraft']],
                    ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageHistory']],
                ],
            ]], [
                'data-testid' => 'gbuilder-admin-bundle-edit-{{b.key}}',
                // 저장하지 않은 변경이 있으면 다른 페이지로 넘어가지 않는다(덮어쓰기 방지)
                'disabled' => "{{_local.dirty === true || {$current}}}",
            ]),
            [
                'type' => 'basic',
                'name' => 'Button',
                'if' => '{{b.home !== true}}',
                'props' => ['type' => 'button', 'className' => self::C_BTN_SMALL, 'data-testid' => 'gbuilder-admin-bundle-copy-{{b.key}}'],
                'actions' => [[
                    'type' => 'click',
                    'handler' => 'g7-builder.copyCode',
                    'params' => ['text' => '{{b.code}}'],
                    'onSuccess' => [['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.code_copied']]],
                    'onError' => [['handler' => 'toast', 'params' => ['type' => 'error', 'message' => self::LANG.'messages.code_copy_failed']]],
                ]],
                'text' => self::LANG.'bundles.copy',
            ],
            $this->bundleRenameButton(),
            [
                'type' => 'basic',
                'name' => 'Button',
                'if' => '{{b.home !== true}}',
                'props' => ['type' => 'button', 'className' => self::C_BTN_SMALL, 'data-testid' => 'gbuilder-admin-bundle-delete-{{b.key}}', 'disabled' => '{{_local.dirty === true}}'],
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
        ], ['data-testid' => 'gbuilder-admin-bundle-row-{{b.key}}']);
        $row['iteration'] = ['source' => '{{bundles?.data ?? []}}', 'item_var' => 'b'];

        return $row;
    }

    /**
     * 지우기 확인 모달 — 엔진 모달(브라우저 confirm 아님). 지운 묶음을 편집 중이었으면 홈으로 돌린다.
     *
     * @return array<string, mixed>
     */
    private function bundleDeleteModal(): array
    {
        $id = self::BUNDLE_DELETE_MODAL;
        $back = "{{(_global.gbuilderPage ?? 'home') === _global.gbuilderDelete?.key ? 'home' : (_global.gbuilderPage ?? 'home')}}";

        return [
            'id' => $id,
            'type' => 'composite',
            'name' => 'Modal',
            'props' => ['title' => self::LANG.'modal.bundle_delete_title', 'size' => 'sm'],
            'children' => [
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-4', [
                    $this->text('P', 'gbuilder:text-sm gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100', "{{_global.gbuilderDelete?.label ?? ''}}"),
                    $this->text('P', self::C_MUTED, "{{_global.gbuilderDelete?.key ?? ''}}"),
                    $this->text('P', 'gbuilder:text-sm gbuilder:text-gray-800 gbuilder:dark:text-gray-100', self::LANG.'modal.bundle_delete_confirm'),
                    $this->div('gbuilder:flex gbuilder:justify-end gbuilder:gap-2', [
                        $this->button(self::C_BTN, self::LANG.'modal.cancel', [['type' => 'click', 'handler' => 'closeModal', 'target' => $id]]),
                        $this->button(self::C_BTN_DANGER, self::LANG.'modal.confirm', [[
                            'type' => 'click',
                            'handler' => 'apiCall',
                            'auth_required' => true,
                            'target' => self::BUNDLES_API."/{{_global.gbuilderDelete?.key ?? ''}}",
                            'params' => ['method' => 'DELETE'],
                            'onSuccess' => [['handler' => 'sequence', 'actions' => [
                                ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderPage' => $back]],
                                ['handler' => 'setState', 'params' => ['target' => '$parent._local', 'sections' => null, 'dirty' => false, 'saveErrors' => null, 'sel' => 0]],
                                ['handler' => 'closeModal', 'target' => $id],
                                ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.bundle_deleted']],
                                ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'bundles']],
                                ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageDraft']],
                                ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageHistory']],
                            ]]],
                            'onError' => [['handler' => 'sequence', 'actions' => [
                                ['handler' => 'closeModal', 'target' => $id],
                                ['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']],
                            ]]],
                        ]], ['data-testid' => $id.'-confirm']),
                    ]),
                ]),
            ],
        ];
    }
}
