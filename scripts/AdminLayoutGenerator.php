<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SectionSettings;
use Plugins\G7\Builder\Support\BuilderPermission;

/**
 * 관리자 편집 화면 생성기 — 블록 등록부(`BlockType::fields()`)와 섹션 설정(`SectionSettings::fields()`)의
 * 칸 선언에서 관리자 레이아웃 JSON(`resources/layouts/admin/builder_page.json`)을 만든다.
 *
 * 개발 도구다(아카이브 제외 `scripts/`). 실행은 `scripts/build-admin.php`, 대조는 `--check`.
 *
 * 화면 상태(`_local`)
 *   sections  편집 중인 섹션 배열(null 이면 초안 데이터 소스 값) — 배열은 setState 가 통째로 교체한다
 *   sel       고른 섹션 자리
 *   dirty     저장하지 않은 변경 여부(참이면 게시 버튼을 막는다)
 *   saveErrors 저장 실패 위치 목록, showHistory 이력 펼침
 * 모달은 부모 `_local` 을 `$parent._local` 로 고친다(closeModal 보다 먼저 — 엔진 modal-usage 규칙).
 */
final class AdminLayoutGenerator
{
    use AdminBundlePanel;
    use AdminBundleRename;
    use AdminFieldKinds;
    use AdminRepeatKinds;

    public const LAYOUT_NAME = 'builder_page';

    public const LANG = '$t:g7-builder.admin.';

    /** 2a: 편집 대상 페이지 키 — 서버 묶음 목록에서 고른 값(없으면 홈, {@see AdminBundlePanel}) */
    public const PAGE = "{{_global.gbuilderPage ?? 'home'}}";

    public const API = '/api/plugins/g7-builder/admin/pages/'.self::PAGE;

    /** 게시판 선택 칩 목록(관리자 API — 활성 게시판 id·이름) */
    public const BOARDS_API = '/api/plugins/g7-builder/admin/boards';

    /** 이 화면이 쓰는 부품(관리자 템플릿 sirsoft-admin_basic + 빌더 확장 컴포넌트 아이콘 미리보기) */
    public const ALLOWED_COMPONENTS = [
        'basic' => ['Div', 'Span', 'P', 'H2', 'H3', 'H4', 'Button', 'A', 'Input', 'Textarea', 'Select', 'Label', 'Img'],
        'composite' => ['Toggle', 'Modal', 'g7-builder.Icon'],
    ];

    /** 게시판 선택 칩 — 고름/안 고름 */
    private const C_CHIP_ON = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-full gbuilder:border gbuilder:border-blue-600 gbuilder:bg-blue-600 gbuilder:px-3 gbuilder:py-1 gbuilder:text-xs gbuilder:font-medium gbuilder:text-white gbuilder:dark:border-blue-400 gbuilder:dark:bg-blue-500';

    private const C_CHIP_OFF = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-full gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-1 gbuilder:text-xs gbuilder:text-gray-700 gbuilder:hover:bg-gray-100 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700';

    private const C_ICON_PREVIEW = 'gbuilder:size-5 gbuilder:shrink-0 gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    /** 이 화면이 쓰는 엔진 핸들러(코어 기본 핸들러만 — 확장 핸들러는 0) */
    public const ALLOWED_HANDLERS = ['setState', 'apiCall', 'openModal', 'closeModal', 'refetchDataSource', 'toast', 'sequence', 'showErrorPage', 'g7-builder.copyCode'];

    private const S = '(_local.sections ?? pageDraft?.data?.config?.sections ?? [])';

    private const C_PAGE = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-6';

    private const C_BAR = 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-2';

    private const C_H2 = 'gbuilder:text-xl gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100';

    private const C_H3 = 'gbuilder:text-base gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100';

    private const C_MUTED = 'gbuilder:text-sm gbuilder:text-gray-600 gbuilder:dark:text-gray-400';

    private const C_WARN = 'gbuilder:text-sm gbuilder:text-amber-700 gbuilder:dark:text-amber-300';

    private const C_ERR = 'gbuilder:text-sm gbuilder:text-red-700 gbuilder:dark:text-red-300';

    private const C_CARD = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-3 gbuilder:rounded-lg gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:p-4 gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-900';

    private const C_SUBCARD = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-2 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:bg-gray-50 gbuilder:p-3 gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    private const C_BTN = 'gbuilder:inline-flex gbuilder:items-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm gbuilder:text-gray-800 gbuilder:hover:bg-gray-100 gbuilder:disabled:opacity-50 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100 gbuilder:dark:hover:bg-gray-700';

    private const C_BTN_PRIMARY = 'gbuilder:inline-flex gbuilder:items-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:bg-blue-600 gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm gbuilder:font-medium gbuilder:text-white gbuilder:hover:bg-blue-700 gbuilder:disabled:opacity-50 gbuilder:dark:bg-blue-500 gbuilder:dark:hover:bg-blue-600';

    private const C_BTN_DANGER = 'gbuilder:inline-flex gbuilder:items-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:border gbuilder:border-red-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm gbuilder:text-red-700 gbuilder:hover:bg-red-50 gbuilder:dark:border-red-700 gbuilder:dark:bg-gray-800 gbuilder:dark:text-red-300 gbuilder:dark:hover:bg-gray-700';

    private const C_BTN_SMALL = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-2 gbuilder:py-0.5 gbuilder:text-xs gbuilder:text-gray-700 gbuilder:hover:bg-gray-100 gbuilder:disabled:opacity-40 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700';

    private const C_ROW = 'gbuilder:flex gbuilder:items-center gbuilder:gap-2 gbuilder:rounded-md gbuilder:border gbuilder:p-2';

    private const C_ROW_ON = 'gbuilder:border-blue-500 gbuilder:bg-blue-50 gbuilder:dark:border-blue-400 gbuilder:dark:bg-gray-800';

    private const C_ROW_OFF = 'gbuilder:border-gray-200 gbuilder:bg-white gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-900';

    private const C_HANDLE = 'gbuilder:cursor-grab gbuilder:select-none gbuilder:px-1 gbuilder:text-gray-400 gbuilder:dark:text-gray-500';

    private const C_ROW_LABEL = 'gbuilder:flex gbuilder:min-w-0 gbuilder:flex-1 gbuilder:items-center gbuilder:gap-1 gbuilder:truncate gbuilder:text-left gbuilder:text-sm gbuilder:text-gray-800 gbuilder:dark:text-gray-100';

    private const C_FIELD = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-1';

    private const C_LABEL = 'gbuilder:text-sm gbuilder:font-medium gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    private const C_INPUT = 'gbuilder:w-full gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-2 gbuilder:text-sm gbuilder:text-gray-900 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100';

    private const C_COLOR = 'gbuilder:h-9 gbuilder:w-14 gbuilder:cursor-pointer gbuilder:rounded gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800';

    private const C_INLINE = 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-2';

    private const C_GRID_FORM = 'gbuilder:grid gbuilder:grid-cols-2 gbuilder:gap-4';

    private const C_GRID_FORM_M = 'gbuilder:grid gbuilder:grid-cols-1 gbuilder:gap-3';

    private const C_MAIN = 'gbuilder:grid gbuilder:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] gbuilder:items-start gbuilder:gap-6';

    private const C_MAIN_M = 'gbuilder:grid gbuilder:grid-cols-1 gbuilder:gap-4';

    private const C_COLS = 'gbuilder:grid gbuilder:grid-cols-[repeat(auto-fit,minmax(16rem,1fr))] gbuilder:gap-4';

    /** 1d-2 프리셋 칸 */
    private const C_PRESET_GRID = 'gbuilder:grid gbuilder:grid-cols-4 gbuilder:gap-4';

    private const C_PRESET_GRID_M = 'gbuilder:grid gbuilder:grid-cols-1 gbuilder:gap-3';

    private const C_THUMB = 'gbuilder:block gbuilder:w-full gbuilder:h-auto gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:dark:border-gray-700';

    private const C_BADGE = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-full gbuilder:bg-amber-100 gbuilder:px-2 gbuilder:py-0.5 gbuilder:text-xs gbuilder:font-medium gbuilder:text-amber-900 gbuilder:dark:bg-amber-900 gbuilder:dark:text-amber-100';

    /** @var list<array{id: string, name: string, description: string, thumbnail: string}> 프리셋 카드(1d-2) */
    private readonly array $presets;

    /**
     * @param  list<array{id: string, name: string, description: string, thumbnail: string}>|null  $presets  프리셋 카드(없으면 저장소 프리셋 파일 — PresetRegistry::cards())
     */
    public function __construct(private readonly BlockRegistry $blocks, ?array $presets = null)
    {
        $this->presets = $presets ?? (new PresetRegistry)->cards();
    }

    /**
     * 생성물 파일 형식 — 실행 스크립트와 시험이 같이 쓴다.
     *
     * 1d-1 순서 10: 들여쓰기 4칸 → 1칸(깊은 중첩에서 줄 앞 공백이 파일의 3/4 를 차지했다). 내용(JSON 값)은 그대로다 —
     * JSON 문자열 안의 줄바꿈은 이스케이프돼 있어 줄 앞 공백은 모두 들여쓰기다.
     *
     * @param  array<string, mixed>  $layout
     */
    public static function encode(array $layout): string
    {
        $json = json_encode($layout, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";

        return (string) preg_replace_callback('/^(?: {4})+/m', static fn (array $m): string => str_repeat(' ', intdiv(strlen($m[0]), 4)), $json);
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'version' => '1.0.0',
            'layout_name' => self::LAYOUT_NAME,
            'extends' => '_admin_base',
            'meta' => [
                'title' => self::LANG.'title',
                'description' => self::LANG.'description',
            ],
            'permissions' => [BuilderPermission::MANAGE],
            'state' => [
                'sections' => null,
                'sel' => 0,
                'dirty' => false,
                'saveErrors' => null,
                'saveNotes' => [],
                'showHistory' => false,
                // 1d-1 순서 10: 아이콘 선택지 한 벌(아이콘 칸마다 되풀이하지 않는다)
                'gbIcons' => self::iconStateOptions(),
                // 1d-2: 프리셋 칸(펼침·카드 목록 — 이름·설명·썸네일만)
                'showPresets' => false,
                'gbPresets' => $this->presets,
                // 2a: 묶음 칸(펼침·만들기 입력)
                'showBundles' => false,
                'newBundleName' => '',
                'newBundleLabel' => '',
            ],
            'transition_overlay' => ['wait_for' => ['pageDraft']],
            'data_sources' => [
                [
                    'id' => 'pageDraft',
                    'label_key' => '$t:g7-builder.editor.data_source.pageDraft',
                    'type' => 'api',
                    'endpoint' => self::API.'/draft',
                    'method' => 'GET',
                    'auto_fetch' => true,
                    'auth_required' => true,
                    'loading_strategy' => 'progressive',
                    'errorHandling' => ['403' => ['handler' => 'showErrorPage', 'params' => ['target' => 'content']]],
                    'fallback' => ['data' => ['source' => 'empty', 'config' => ['_meta' => ['version' => 1], 'sections' => []], 'revision' => 0]],
                ],
                [
                    'id' => 'pageHistory',
                    'label_key' => '$t:g7-builder.editor.data_source.pageHistory',
                    'type' => 'api',
                    'endpoint' => self::API.'/history',
                    'method' => 'GET',
                    'auto_fetch' => true,
                    'auth_required' => true,
                    'loading_strategy' => 'progressive',
                    'fallback' => ['data' => []],
                ],
                [
                    'id' => 'adminBoards',
                    'label_key' => '$t:g7-builder.editor.data_source.adminBoards',
                    'type' => 'api',
                    'endpoint' => self::BOARDS_API,
                    'method' => 'GET',
                    'auto_fetch' => true,
                    'auth_required' => true,
                    'loading_strategy' => 'progressive',
                    'fallback' => ['data' => []],
                ],
                $this->bundleDataSource(),
            ],
            'modals' => [
                // Publish dialog names the page being published (home or bundle) and refetches the bundle list on success
                $this->confirmModal('gbuilder_publish_modal', 'publish', 'POST', self::API.'/publish', 'published', self::C_BTN_PRIMARY, ['sections' => null],
                    null, $this->bundleEditing('gbuilder_publish_modal-target'), ['bundles']),
                $this->confirmModal('gbuilder_discard_modal', 'discard', 'DELETE', self::API.'/draft', 'discarded', self::C_BTN_DANGER, ['sections' => null, 'dirty' => false, 'saveErrors' => null, 'sel' => 0]),
                $this->confirmModal('gbuilder_restore_modal', 'restore', 'POST', self::API.'/history/{{_global.gbuilderRestore?.id}}/restore', 'restored', self::C_BTN_PRIMARY, ['sections' => null, 'dirty' => false, 'saveErrors' => null, 'sel' => 0]),
                // 1d-2: 프리셋 「초안에 적용」 — 엔진 모달로 한 번 확인(브라우저 confirm 아님)
                $this->confirmModal('gbuilder_preset_modal', 'preset', 'POST', self::API.'/preset', 'preset_applied', self::C_BTN_PRIMARY,
                    ['sections' => null, 'dirty' => false, 'saveErrors' => null, 'saveNotes' => [], 'sel' => 0, 'showHistory' => true],
                    ['preset' => '{{_global.gbuilderPreset?.id ?? \'\'}}'],
                    $this->text('P', 'gbuilder:text-sm gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100', '{{_global.gbuilderPreset?.name ?? \'\'}}')),
                $this->bundleDeleteModal(),
            ],
            'slots' => [
                'content' => [$this->page()],
            ],
        ];
    }

    // ------------------------------------------------------------------ 화면

    /**
     * @return array<string, mixed>
     */
    private function page(): array
    {
        return $this->div(self::C_PAGE, [
            $this->toolbar(),
            $this->bundleEditing(),
            $this->status(),
            $this->errors(),
            $this->saveNotes(),
            $this->bundlePanel(),
            $this->presetPanel(),
            $this->historyPanel(),
            [
                'type' => 'basic',
                'name' => 'Div',
                'props' => ['className' => self::C_MAIN, 'data-testid' => 'gbuilder-admin-main'],
                'responsive' => ['mobile' => ['props' => ['className' => self::C_MAIN_M]]],
                'children' => [$this->sectionList(), $this->sectionEditor()],
            ],
        ], ['data-testid' => 'gbuilder-admin']);
    }

    /**
     * @return array<string, mixed>
     */
    private function toolbar(): array
    {
        return $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-3', [
            $this->text('H2', self::C_H2, self::LANG.'title'),
            $this->text('P', self::C_MUTED, self::LANG.'description'),
            $this->div(self::C_BAR, [
                $this->button(self::C_BTN_PRIMARY, self::LANG.'save', [$this->saveAction()], ['data-testid' => 'gbuilder-admin-save']),
                $this->button(self::C_BTN, self::LANG.'publish', [['type' => 'click', 'handler' => 'openModal', 'target' => 'gbuilder_publish_modal']], [
                    'data-testid' => 'gbuilder-admin-publish',
                    'disabled' => '{{_local.dirty === true}}',
                ]),
                $this->button(self::C_BTN_DANGER, self::LANG.'discard', [['type' => 'click', 'handler' => 'openModal', 'target' => 'gbuilder_discard_modal']], [
                    'data-testid' => 'gbuilder-admin-discard',
                    'disabled' => "{{pageDraft?.data?.source !== 'draft'}}",
                ]),
                [
                    'type' => 'basic',
                    'name' => 'A',
                    // 2a: 초안 미리보기는 홈만(묶음은 공개 경로에서 게시본만 나온다)
                    'if' => "{{(_global.gbuilderPage ?? 'home') === 'home'}}",
                    'props' => [
                        'className' => self::C_BTN,
                        'href' => '/?draft=1',
                        'target' => '_blank',
                        'rel' => 'noopener noreferrer',
                        'data-testid' => 'gbuilder-admin-preview',
                    ],
                    'text' => self::LANG.'preview',
                ],
                $this->bundleToggle(),
                [
                    'type' => 'basic',
                    'name' => 'Button',
                    'props' => ['type' => 'button', 'className' => self::C_BTN, 'data-testid' => 'gbuilder-admin-presets-toggle'],
                    'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'showPresets' => '{{_local.showPresets !== true}}']]],
                    'children' => [
                        $this->text('Span', '', self::LANG.'presets', '{{_local.showPresets !== true}}'),
                        $this->text('Span', '', self::LANG.'presets_hide', '{{_local.showPresets === true}}'),
                    ],
                ],
                [
                    'type' => 'basic',
                    'name' => 'Button',
                    'props' => ['type' => 'button', 'className' => self::C_BTN, 'data-testid' => 'gbuilder-admin-history-toggle'],
                    'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'showHistory' => '{{_local.showHistory !== true}}']]],
                    'children' => [
                        $this->text('Span', '', self::LANG.'history', '{{_local.showHistory !== true}}'),
                        $this->text('Span', '', self::LANG.'history_hide', '{{_local.showHistory === true}}'),
                    ],
                ],
            ]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function status(): array
    {
        $lines = [];

        foreach (['draft', 'published'] as $source) {
            $cond = "(pageDraft?.data?.source ?? 'empty') === '{$source}'";

            if ($source === 'draft') {
                // 게시 직후처럼 저장된 초안이 게시본과 같으면 「게시본과 같습니다」(1c 관리자 다듬기)
                $lines[] = $this->text('P', self::C_MUTED, self::LANG.'source.same', "{{{$cond} && pageDraft?.data?.same_as_published === true}}");
                $cond .= ' && pageDraft?.data?.same_as_published !== true';
            }

            $lines[] = $this->text('P', self::C_MUTED, self::LANG.'source.'.$source, "{{{$cond}}}");
        }

        // "No configuration yet" follows the sections being edited (local edits, else loaded draft or published);
        // missing, null and empty lists all count as zero sections.
        $lines[] = $this->text('P', self::C_MUTED, self::LANG.'source.empty', '{{('.self::S.'?.length ?? 0) === 0}}');

        $lines[] = $this->text('P', self::C_WARN, self::LANG.'dirty', '{{_local.dirty === true}}');

        return $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-1', $lines, ['data-testid' => 'gbuilder-admin-status']);
    }

    /**
     * @return array<string, mixed>
     */
    private function errors(): array
    {
        return $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-1 gbuilder:rounded-md gbuilder:border gbuilder:border-red-300 gbuilder:bg-red-50 gbuilder:p-3 gbuilder:dark:border-red-700 gbuilder:dark:bg-gray-900', [
            $this->text('P', self::C_ERR.' gbuilder:font-medium', self::LANG.'errors_title'),
            [
                'type' => 'basic',
                'name' => 'P',
                'iteration' => ['source' => '{{_local.saveErrors ?? []}}', 'item_var' => 'err'],
                'props' => ['className' => self::C_ERR],
                'text' => '{{err}}',
            ],
        ], ['data-testid' => 'gbuilder-admin-errors'], '{{(_local.saveErrors?.length ?? 0) > 0}}');
    }

    /**
     * 저장하면서 바꾼 것(1d-1) — 저장 결과 `notes`(허용되지 않는 주소를 비운 위치 등). 다음 저장 때 새로 바뀐다.
     *
     * @return array<string, mixed>
     */
    private function saveNotes(): array
    {
        return $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-1 gbuilder:rounded-md gbuilder:border gbuilder:border-amber-300 gbuilder:bg-amber-50 gbuilder:p-3 gbuilder:dark:border-amber-700 gbuilder:dark:bg-gray-900', [
            $this->text('P', self::C_WARN.' gbuilder:font-medium', self::LANG.'notes_title'),
            [
                'type' => 'basic',
                'name' => 'P',
                'iteration' => ['source' => '{{_local.saveNotes ?? []}}', 'item_var' => 'note'],
                'props' => ['className' => self::C_WARN],
                'text' => '{{note}}',
            ],
        ], ['data-testid' => 'gbuilder-admin-notes'], '{{(_local.saveNotes?.length ?? 0) > 0}}');
    }

    /**
     * @return array<string, mixed>
     */
    private function historyPanel(): array
    {
        $row = $this->div(self::C_ROW.' '.self::C_ROW_OFF, [
            // 1d-2: 「프리셋 적용 전 백업」은 따로 보인다(판 번호 0 = 초안을 백업한 것)
            $this->text('Span', self::C_BADGE, self::LANG.'history_backup', '{{h.is_backup === true && h.kind !== \'import_backup\'}}'),
            // 1e: 「가져오기 전 백업」(home-widgets 구성 가져오기 — 표식 h.preset = home-widgets)
            $this->text('Span', self::C_BADGE, self::LANG.'history_import_backup', '{{h.kind === \'import_backup\'}}'),
            $this->text('Span', self::C_MUTED, '{{h.preset ?? \'\'}}', '{{h.is_backup === true && (h.preset ?? \'\') !== \'\'}}'),
            $this->text('Span', self::C_MUTED, self::LANG.'revision'),
            $this->text('Span', self::C_ROW_LABEL, '{{h.revision}}'),
            $this->text('Span', self::C_MUTED, '{{h.archived_at ?? h.published_at ?? \'\'}}'),
            $this->text('Span', self::C_MUTED, self::LANG.'editor_id'),
            $this->text('Span', self::C_MUTED, '{{h.updated_by_name}}', "{{(h.updated_by_name ?? '') !== ''}}"),
            $this->text('Span', self::C_MUTED, self::LANG.'editor_unknown', "{{(h.updated_by_name ?? '') === ''}}"),
            $this->button(self::C_BTN_SMALL, self::LANG.'restore', [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderRestore' => null]],
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderRestore' => ['id' => '{{h.id}}', 'revision' => '{{h.revision}}']]],
                    ['handler' => 'openModal', 'target' => 'gbuilder_restore_modal'],
                ],
            ]], ['data-testid' => 'gbuilder-admin-restore-{{h.id}}']),
        ]);
        $row['iteration'] = ['source' => '{{pageHistory?.data ?? []}}', 'item_var' => 'h'];

        return $this->div(self::C_CARD, [
            $this->text('H3', self::C_H3, self::LANG.'history_title'),
            $this->text('P', self::C_MUTED, self::LANG.'history_empty', '{{(pageHistory?.data?.length ?? 0) === 0}}'),
            $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-2', [$row]),
        ], ['data-testid' => 'gbuilder-admin-history'], '{{_local.showHistory === true}}');
    }

    /**
     * 1d-2(명령서 4-6): 프리셋 칸 — 카드 4종(이름·설명·썸네일), 「미리보기」(`/?preset=<id>` 새 창, noopener noreferrer),
     * 「초안에 적용」(엔진 모달로 확인 — {@see confirmModal()}). 저장하지 않은 변경이 있으면 적용을 막는다(덮어쓰기 전에 저장하라고 안내).
     *
     * @return array<string, mixed>
     */
    private function presetPanel(): array
    {
        $card = $this->div(self::C_SUBCARD, [
            [
                'type' => 'basic',
                'name' => 'Img',
                'if' => "{{(pc.thumbnail ?? '') !== ''}}",
                'props' => ['src' => '{{pc.thumbnail}}', 'alt' => '', 'className' => self::C_THUMB, 'loading' => 'lazy'],
            ],
            $this->text('H4', self::C_H3, '{{pc.name}}'),
            $this->text('P', self::C_MUTED, '{{pc.description}}'),
            $this->div(self::C_INLINE, [
                [
                    'type' => 'basic',
                    'name' => 'A',
                    'props' => [
                        'className' => self::C_BTN_SMALL,
                        'href' => '/?preset={{pc.id}}',
                        'target' => '_blank',
                        'rel' => 'noopener noreferrer',
                        'data-testid' => 'gbuilder-admin-preset-preview-{{pc.id}}',
                    ],
                    'text' => self::LANG.'preset_preview',
                ],
                $this->button(self::C_BTN_SMALL, self::LANG.'preset_apply', [[
                    'type' => 'click',
                    'handler' => 'sequence',
                    'actions' => [
                        ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderPreset' => null]],
                        ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderPreset' => ['id' => '{{pc.id}}', 'name' => '{{pc.name}}']]],
                        ['handler' => 'openModal', 'target' => 'gbuilder_preset_modal'],
                    ],
                ]], ['data-testid' => 'gbuilder-admin-preset-apply-{{pc.id}}', 'disabled' => '{{_local.dirty === true}}']),
            ]),
        ]);
        $card['iteration'] = ['source' => '{{_local.gbPresets ?? []}}', 'item_var' => 'pc'];

        return $this->div(self::C_CARD, [
            $this->text('H3', self::C_H3, self::LANG.'presets_title'),
            $this->text('P', self::C_MUTED, self::LANG.'presets_backup_note'),
            $this->text('P', self::C_WARN, self::LANG.'presets_dirty', '{{_local.dirty === true}}'),
            [
                'type' => 'basic',
                'name' => 'Div',
                'props' => ['className' => self::C_PRESET_GRID, 'data-testid' => 'gbuilder-admin-presets-grid'],
                'responsive' => ['mobile' => ['props' => ['className' => self::C_PRESET_GRID_M]]],
                'children' => [$card],
            ],
        ], ['data-testid' => 'gbuilder-admin-presets'], '{{_local.showPresets === true}}');
    }

    /**
     * 왼쪽: 섹션 목록 — 끌어서 순서 바꾸기(엔진 sortable) + 위·아래·삭제 버튼(키보드 접근).
     *
     * @return array<string, mixed>
     */
    private function sectionList(): array
    {
        $s = self::S;
        $sel = $this->sel();
        $row = $this->div("{{si === {$sel} ? '".self::C_ROW.' '.self::C_ROW_ON."' : '".self::C_ROW.' '.self::C_ROW_OFF."'}}", [
            ['type' => 'basic', 'name' => 'Span', 'props' => [
                'className' => self::C_HANDLE,
                'data-drag-handle' => true,
                'title' => self::LANG.'drag',
                'aria-hidden' => 'true',
            ], 'text' => '⋮⋮'],
            [
                'type' => 'basic',
                'name' => 'Button',
                'props' => ['type' => 'button', 'className' => self::C_ROW_LABEL, 'data-testid' => 'gbuilder-admin-sec-{{si + 1}}'],
                'actions' => [['type' => 'click', 'handler' => 'setState', 'params' => ['target' => 'local', 'sel' => '{{si}}']]],
                'children' => [
                    $this->text('Span', '', self::LANG.'section'),
                    $this->text('Span', '', '{{si + 1}}'),
                    $this->text('Span', self::C_MUTED, '{{sec.columns?.length ?? 0}}'),
                    $this->text('Span', self::C_MUTED, self::LANG.'cols_unit'),
                    $this->text('Span', self::C_MUTED, self::LANG.'hidden_mobile', '{{sec.settings?.hide_mobile === true}}'),
                    $this->text('Span', self::C_MUTED.' gbuilder:truncate', "{{sec.columns?.[0]?.blocks?.[0]?.props?.title ?? ''}}"),
                ],
            ],
            $this->button(self::C_BTN_SMALL, self::LANG.'move_up', [$this->edit(
                "si > 0 ? {$s}.map((x, i) => i === si - 1 ? {$s}[si] : (i === si ? {$s}[si - 1] : x)) : {$s}",
                ['sel' => '{{si > 0 ? si - 1 : si}}'],
            )], ['disabled' => '{{si === 0}}', 'aria-label' => self::LANG.'move_up']),
            $this->button(self::C_BTN_SMALL, self::LANG.'move_down', [$this->edit(
                "si < {$s}.length - 1 ? {$s}.map((x, i) => i === si + 1 ? {$s}[si] : (i === si ? {$s}[si + 1] : x)) : {$s}",
                ['sel' => "{{si < {$s}.length - 1 ? si + 1 : si}}"],
            )], ['disabled' => "{{si === {$s}.length - 1}}", 'aria-label' => self::LANG.'move_down']),
            $this->button(self::C_BTN_SMALL, self::LANG.'remove', [$this->edit(
                "{$s}.filter((x, i) => i !== si)",
                ['sel' => "{{Math.max(0, Math.min({$sel}, {$s}.length - 2))}}"],
            )], ['aria-label' => self::LANG.'remove', 'data-testid' => 'gbuilder-admin-sec-remove-{{si + 1}}']),
        ]);

        $newSection = "{id: 's' + Date.now(), settings: ".$this->defaultsLiteral(SectionSettings::fields())
            .", columns: [{id: 'c' + Date.now(), width: 1, blocks: []}]}";

        return $this->div(self::C_CARD, [
            $this->text('H3', self::C_H3, self::LANG.'sections'),
            $this->text('P', self::C_MUTED, self::LANG.'no_sections', "{{{$s}.length === 0}}"),
            [
                'type' => 'basic',
                'name' => 'Div',
                'props' => ['className' => 'gbuilder:flex gbuilder:flex-col gbuilder:gap-2', 'data-testid' => 'gbuilder-admin-sections'],
                'sortable' => [
                    'source' => "{{{$s}}}",
                    'itemKey' => 'id',
                    'strategy' => 'verticalList',
                    'handle' => '[data-drag-handle]',
                    'itemVar' => 'sec',
                    'indexVar' => 'si',
                ],
                'itemTemplate' => $row,
                'actions' => [[
                    'event' => 'onSortEnd',
                    'handler' => 'setState',
                    'params' => [
                        'target' => 'local',
                        'sections' => '{{$sortedItems}}',
                        'dirty' => true,
                        'sel' => "{{\$oldIndex === {$sel} ? \$newIndex : {$sel}}}",
                    ],
                ]],
            ],
            $this->button(self::C_BTN, self::LANG.'add_section', [$this->edit(
                "[...{$s}, {$newSection}]",
                ['sel' => "{{{$s}.length}}"],
            )], ['data-testid' => 'gbuilder-admin-add-section', 'disabled' => "{{{$s}.length >= ".PageSanitizer::MAX_SECTIONS.'}}']),
        ], ['data-testid' => 'gbuilder-admin-section-list']);
    }

    /**
     * 오른쪽: 고른 섹션의 설정·열 수·열별 블록.
     *
     * @return array<string, mixed>
     */
    private function sectionEditor(): array
    {
        $s = self::S;
        $sect = $this->sect();
        $fields = [];

        foreach (SectionSettings::fields() as $name => $field) {
            $fields[] = $this->field('section', $name, $field, "{$sect}.settings?.{$name}", fn (string $value): string => $this->mapSection("{...x, settings: {...x.settings, {$name}: {$value}}}"), 4);
        }

        $fields[] = $this->div(self::C_FIELD, [
            $this->text('Label', self::C_LABEL, self::LANG.'columns'),
            [
                'type' => 'basic',
                'name' => 'Select',
                'props' => [
                    'className' => self::C_INPUT,
                    'value' => "{{String({$sect}.columns?.length ?? 1)}}",
                    'options' => array_map(static fn (int $n): array => ['value' => (string) $n, 'label' => (string) $n], range(PageSanitizer::MIN_COLUMNS, PageSanitizer::MAX_COLUMNS)),
                    'data-testid' => 'gbuilder-admin-columns',
                ],
                'actions' => [$this->edit($this->mapSection(
                    "{...x, columns: [0, 1, 2, 3].slice(0, Number(\$event.target.value)).map((k) => x.columns[k] ?? {id: 'c' + Date.now() + k, width: 1, blocks: []})}"
                ), [], 'change')],
            ],
            $this->text('P', self::C_MUTED, self::LANG.'columns_hint'),
        ]);

        $settings = [
            'type' => 'basic',
            'name' => 'Div',
            'props' => ['className' => self::C_GRID_FORM, 'data-testid' => 'gbuilder-admin-section-form'],
            'responsive' => ['mobile' => ['props' => ['className' => self::C_GRID_FORM_M]]],
            'children' => $fields,
        ];

        $column = $this->div(self::C_SUBCARD, [
            $this->div(self::C_INLINE, [
                $this->text('H4', self::C_H3, self::LANG.'column'),
                $this->text('Span', self::C_H3, '{{ci + 1}}'),
            ]),
            $this->blockList(),
            $this->text('P', self::C_MUTED, self::LANG.'no_blocks', '{{(col.blocks?.length ?? 0) === 0}}'),
            $this->div(self::C_INLINE, $this->addBlockButtons()),
        ], ['data-testid' => 'gbuilder-admin-col-{{ci + 1}}']);
        $column['iteration'] = ['source' => "{{{$sect}.columns ?? []}}", 'item_var' => 'col', 'index_var' => 'ci'];

        // 깊이 상한(10) 안에 두려고 편집 카드 아래에 감싸개를 두지 않고 각 노드에 조건을 단다.
        $has = "{{{$s}.length > 0}}";
        $settings['if'] = $has;

        return $this->div(self::C_CARD, [
            $this->text('P', self::C_MUTED, self::LANG.'select_section', "{{{$s}.length === 0}}"),
            $this->div(self::C_INLINE, [
                $this->text('H3', self::C_H3, self::LANG.'section_settings'),
                $this->text('Span', self::C_H3, '{{'.$this->sel().' + 1}}'),
            ], [], $has),
            $settings,
            $this->div(self::C_COLS, [$column], ['data-testid' => 'gbuilder-admin-columns-area'], $has),
        ], ['data-testid' => 'gbuilder-admin-section-editor']);
    }

    /**
     * 열 안의 블록 목록 — 끌어서 순서 바꾸기 + 위·아래·삭제 버튼, 블록 종류별 폼(칸 선언에서 생성).
     *
     * @return array<string, mixed>
     */
    private function blockList(): array
    {
        // 블록 종류별 폼 — 감싸개 없이 칸마다 종류 조건을 단다(깊이 상한 10).
        $forms = [];
        $typeNames = [];

        foreach ($this->blocks->names() as $type) {
            $typeNames[] = $this->text('Span', self::C_ROW_LABEL, self::LANG.'block_type.'.$type, "{{blk.type === '{$type}'}}");

            foreach ($this->blocks->get($type)->fields() as $name => $field) {
                $node = $this->field($type, $name, $field, "blk.props?.{$name}", fn (string $value): string => $this->mapBlock("{...b, props: {...b.props, {$name}: {$value}}}"), 7);
                $node['if'] = "{{blk.type === '{$type}'}}";
                $forms[] = $node;
            }
        }

        $card = $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-3 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:p-3 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-900', [
            $this->div(self::C_INLINE, [
                ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_HANDLE, 'data-drag-handle' => true, 'title' => self::LANG.'drag', 'aria-hidden' => 'true'], 'text' => '⋮⋮'],
                ...$typeNames,
                $this->button(self::C_BTN_SMALL, self::LANG.'move_up', [$this->edit($this->mapColumn(
                    'bi > 0 ? {...c, blocks: c.blocks.map((b, j) => j === bi - 1 ? c.blocks[bi] : (j === bi ? c.blocks[bi - 1] : b))} : c'
                ))], ['disabled' => '{{bi === 0}}', 'aria-label' => self::LANG.'move_up']),
                $this->button(self::C_BTN_SMALL, self::LANG.'move_down', [$this->edit($this->mapColumn(
                    'bi < c.blocks.length - 1 ? {...c, blocks: c.blocks.map((b, j) => j === bi + 1 ? c.blocks[bi] : (j === bi ? c.blocks[bi + 1] : b))} : c'
                ))], ['disabled' => '{{bi === (col.blocks?.length ?? 0) - 1}}', 'aria-label' => self::LANG.'move_down']),
                $this->button(self::C_BTN_SMALL, self::LANG.'remove', [$this->edit($this->mapColumn(
                    '{...c, blocks: c.blocks.filter((b, j) => j !== bi)}'
                ))], ['aria-label' => self::LANG.'remove']),
            ]),
            ...$forms,
        ], ['data-testid' => 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}']);

        return [
            'type' => 'basic',
            'name' => 'Div',
            'props' => ['className' => 'gbuilder:flex gbuilder:flex-col gbuilder:gap-2'],
            'sortable' => [
                'source' => '{{col.blocks ?? []}}',
                'itemKey' => 'id',
                'strategy' => 'verticalList',
                'handle' => '[data-drag-handle]',
                'itemVar' => 'blk',
                'indexVar' => 'bi',
            ],
            'itemTemplate' => $card,
            'actions' => [[
                'event' => 'onSortEnd',
                'handler' => 'setState',
                'params' => [
                    'target' => 'local',
                    'sections' => '{{'.$this->mapSection('{...x, columns: x.columns.map((c, k) => k === ci ? {...c, blocks: $sortedItems} : c)}').'}}',
                    'dirty' => true,
                ],
            ]],
        ];
    }

    /**
     * 블록 추가 — 종류 선택형(1c 관리자 다듬기). 선택 상자에서 종류를 고르면 그 종류의 기본값 블록이 열 끝에 붙는다.
     * 값은 늘 빈 자리표시로 돌아온다(고를 때마다 하나씩 추가). 종류 목록·기본값은 블록 등록부에서 만든다.
     *
     * @return list<array<string, mixed>>
     */
    private function addBlockButtons(): array
    {
        $defaults = [];
        $options = [['value' => '', 'label' => self::LANG.'add_block_placeholder']];

        foreach ($this->blocks->names() as $type) {
            $defaults[] = "{$type}: ".$this->defaultsLiteral($this->blocks->get($type)->fields());
            $options[] = ['value' => $type, 'label' => self::LANG.'block_type.'.$type];
        }

        $table = '({'.implode(', ', $defaults).'})';
        $pick = '$event.target.value';
        $new = "{id: 'b' + Date.now(), type: {$pick}, props: {$table}[{$pick}]}";
        $sections = "{$table}[{$pick}] ? ".$this->mapColumn("{...c, blocks: [...(c.blocks ?? []), {$new}]}").' : '.self::S;

        return [
            $this->text('Label', self::C_LABEL, self::LANG.'add_block_label'),
            [
                'type' => 'basic',
                'name' => 'Select',
                'props' => [
                    'className' => self::C_INPUT,
                    'value' => '',
                    'options' => $options,
                    'aria-label' => self::LANG.'add_block_label',
                    'data-testid' => 'gbuilder-admin-add-block-{{ci + 1}}',
                ],
                'actions' => [[
                    'type' => 'change',
                    'handler' => 'setState',
                    'params' => ['target' => 'local', 'sections' => '{{'.$sections.'}}', 'dirty' => "{{{$table}[{$pick}] ? true : (_local.dirty === true)}}"],
                ]],
            ],
        ];
    }

    // ------------------------------------------------------------------ 칸 → 입력 부품

    /**
     * 칸 선언 하나 → 라벨 + 입력 부품.
     *
     * @param  array<string, mixed>  $field  칸 선언({@see \Plugins\G7\Builder\Schema\FieldSanitizer} 형식)
     * @param  string  $valueExpr  현재 값 식
     * @param  callable(string): string  $update  새 값 식 → 새 sections 식
     * @param  int  $depth  이 칸 감싸개의 깊이(색 칸의 줄 감싸개를 둘 수 있는지 판단)
     * @return array<string, mixed>
     */
    private function field(string $scope, string $name, array $field, string $valueExpr, callable $update, int $depth): array
    {
        $label = $this->text('Label', self::C_LABEL, self::LANG."field.{$scope}.{$name}");
        $testid = "gbuilder-admin-f-{$scope}-{$name}";
        $kind = (string) ($field['kind'] ?? '');

        $controls = match ($kind) {
            'text' => [
                $this->input('Input', ['type' => 'text', 'maxLength' => (int) ($field['max'] ?? 200)], "{{{$valueExpr} ?? ''}}", $update('$event.target.value'), $testid),
                $this->text('P', self::C_MUTED, self::LANG.'text_hint'),
            ],
            'multiline' => [
                $this->input('Textarea', ['rows' => 4, 'maxLength' => (int) ($field['max'] ?? 5000)], "{{{$valueExpr} ?? ''}}", $update('$event.target.value'), $testid),
                $this->text('P', self::C_MUTED, self::LANG.'text_hint'),
            ],
            'int' => [$this->input('Input', ['type' => 'number', 'min' => (int) ($field['min'] ?? 0), 'max' => (int) ($field['max'] ?? 0)], "{{String({$valueExpr} ?? '')}}", $update('Number($event.target.value)'), $testid)],
            'enum' => [$this->select($scope, $name, (array) ($field['values'] ?? []), "{{{$valueExpr} ?? '".(string) ($field['default'] ?? '')."'}}", $update('$event.target.value'), $testid)],
            'bool' => [[
                'type' => 'composite',
                'name' => 'Toggle',
                'props' => ['checked' => "{{{$valueExpr} === true}}", 'size' => 'sm', 'ariaLabel' => self::LANG."field.{$scope}.{$name}", 'data-testid' => $testid],
                'actions' => [$this->edit($update('$event.target.checked === true'), [], 'change')],
            ]],
            'color' => $this->colorControls($valueExpr, $update, $testid),
            'html' => [
                $this->input('Textarea', ['rows' => 8, 'maxLength' => (int) ($field['max'] ?? 20000), 'spellCheck' => 'false'], "{{{$valueExpr} ?? ''}}", $update('$event.target.value'), $testid),
                $this->text('P', self::C_MUTED, self::LANG.'html_hint'),
            ],
            'icon' => [$this->div(self::C_INLINE, $this->iconControls($valueExpr, $update, $testid, (string) ($field['default'] ?? '')))],
            'boards' => $this->boardControls($valueExpr, $update, $testid),
            'link', 'image' => $this->urlControls($valueExpr, $update, $testid, $kind === 'image'),
            'list' => $this->listControls($scope, $name, $field, $valueExpr, $update, $testid),
            default => throw new \RuntimeException("알 수 없는 칸 종류: {$scope}.{$name} ({$kind})"),
        };

        if ($kind === 'color' && $depth + 2 >= 10) {
            // 깊이 상한 안에 두려고 색 칸은 줄 감싸개 없이 라벨 옆에 바로 놓는다.
            return $this->div(self::C_INLINE, [$label, ...$controls]);
        }

        if ($kind === 'color') {
            return $this->div(self::C_FIELD, [$label, $this->div(self::C_INLINE, $controls)]);
        }

        return $this->div(self::C_FIELD, [$label, ...$controls]);
    }

    /**
     * @param  callable(string): string  $update
     * @return list<array<string, mixed>>
     */
    private function colorControls(string $valueExpr, callable $update, string $testid): array
    {
        return [
            $this->input('Input', ['type' => 'color', 'className' => self::C_COLOR], "{{{$valueExpr} || '#ffffff'}}", $update('$event.target.value'), $testid),
            $this->button(self::C_BTN_SMALL, self::LANG.'color_none', [$this->edit($update("''"))], ['data-testid' => $testid.'-none']),
            $this->text('Span', self::C_MUTED, self::LANG.'none', "{{({$valueExpr} ?? '') === ''}}"),
            $this->text('Span', self::C_MUTED, "{{{$valueExpr}}}", "{{({$valueExpr} ?? '') !== ''}}"),
        ];
    }

    /**
     * @param  array<string, mixed>  $extraProps
     * @return array<string, mixed>
     */
    private function input(string $name, array $extraProps, string $value, string $sectionsExpr, string $testid): array
    {
        return [
            'type' => 'basic',
            'name' => $name,
            'props' => ['className' => self::C_INPUT] + $extraProps + ['value' => $value, 'data-testid' => $testid],
            'actions' => [$this->edit($sectionsExpr, [], 'change')],
        ];
    }

    /**
     * @param  list<string>  $values
     * @return array<string, mixed>
     */
    private function select(string $scope, string $name, array $values, string $value, string $sectionsExpr, string $testid): array
    {
        $options = [];

        foreach ($values as $v) {
            $options[] = ['value' => (string) $v, 'label' => self::LANG."option.{$scope}.{$name}.{$v}"];
        }

        return [
            'type' => 'basic',
            'name' => 'Select',
            'props' => ['className' => self::C_INPUT, 'value' => $value, 'options' => $options, 'data-testid' => $testid],
            'actions' => [$this->edit($sectionsExpr, [], 'change')],
        ];
    }

    // ------------------------------------------------------------------ 상태 식

    /** 고른 섹션 자리(범위 안으로 자름) */
    private function sel(): string
    {
        $s = self::S;

        return "Math.min(_local.sel ?? 0, Math.max(0, {$s}.length - 1))";
    }

    /** 고른 섹션 */
    private function sect(): string
    {
        return '('.self::S.'['.$this->sel().'] ?? {})';
    }

    /** 고른 섹션만 바꾼 sections 식. 본문에서 x 가 고른 섹션이다. */
    private function mapSection(string $body): string
    {
        return self::S.'.map((x, i) => i === '.$this->sel().' ? ('.$body.') : x)';
    }

    /** 고른 섹션의 ci 번째 열만 바꾼 sections 식. 본문에서 c 가 그 열이다. */
    private function mapColumn(string $body): string
    {
        return $this->mapSection('{...x, columns: x.columns.map((c, k) => k === ci ? ('.$body.') : c)}');
    }

    /** 고른 섹션 ci 열의 bi 번째 블록만 바꾼 sections 식. 본문에서 b 가 그 블록이다. */
    private function mapBlock(string $body): string
    {
        return $this->mapColumn('{...c, blocks: c.blocks.map((b, j) => j === bi ? ('.$body.') : b)}');
    }

    /**
     * sections 를 바꾸는 setState 액션(편집 표시 dirty 를 함께 켠다).
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function edit(string $sectionsExpr, array $extra = [], string $event = 'click'): array
    {
        return [
            'type' => $event,
            'handler' => 'setState',
            'params' => ['target' => 'local', 'sections' => '{{'.$sectionsExpr.'}}', 'dirty' => true] + $extra,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function saveAction(): array
    {
        return [
            'type' => 'click',
            'handler' => 'apiCall',
            'auth_required' => true,
            'target' => self::API.'/draft',
            'params' => [
                'method' => 'PUT',
                'body' => ['config' => ['_meta' => ['version' => 1], 'sections' => '{{'.self::S.'}}']],
            ],
            'onSuccess' => [[
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{result.data?.config?.sections ?? null}}', 'dirty' => false, 'saveErrors' => null, 'saveNotes' => '{{result.data?.notes ?? []}}']],
                    ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.saved']],
                    ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageDraft']],
                ],
            ]],
            'onError' => [[
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'saveErrors' => '{{error.errors?.config ?? [error.message]}}']],
                    ['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']],
                ],
            ]],
        ];
    }

    /**
     * 확인 모달(게시·버리기·되돌리기) — 브라우저 confirm 이 아니라 엔진 모달.
     *
     * @param  array<string, mixed>  $parentState  성공 때 부모 `_local` 에 쓸 값
     * @param  array<string, mixed>|null  $body  요청 본문(1d-2 프리셋 적용 — `preset`)
     * @param  array<string, mixed>|null  $extra  확인 문구 위에 둘 노드(1d-2 — 고른 프리셋 이름)
     * @param  list<string>  $refetch  Extra data sources to refetch on success, after draft and history (publish: bundle list)
     * @return array<string, mixed>
     */
    private function confirmModal(string $id, string $key, string $method, string $target, string $message, string $confirmClass, array $parentState, ?array $body = null, ?array $extra = null, array $refetch = []): array
    {
        $onSuccess = [
            ['handler' => 'setState', 'params' => ['target' => '$parent._local'] + $parentState],
            ['handler' => 'closeModal', 'target' => $id],
            ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.'.$message]],
            ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageDraft']],
            ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageHistory']],
        ];

        foreach ($refetch as $source) {
            $onSuccess[] = ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => $source]];
        }

        return [
            'id' => $id,
            'type' => 'composite',
            'name' => 'Modal',
            'props' => ['title' => self::LANG."modal.{$key}_title", 'size' => 'sm'],
            'children' => [
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-4', [
                    ...($extra !== null ? [$extra] : []),
                    $this->text('P', 'gbuilder:text-sm gbuilder:text-gray-800 gbuilder:dark:text-gray-100', self::LANG."modal.{$key}_confirm"),
                    $this->div('gbuilder:flex gbuilder:justify-end gbuilder:gap-2', [
                        $this->button(self::C_BTN, self::LANG.'modal.cancel', [['type' => 'click', 'handler' => 'closeModal', 'target' => $id]]),
                        $this->button($confirmClass, self::LANG.'modal.confirm', [[
                            'type' => 'click',
                            'handler' => 'apiCall',
                            'auth_required' => true,
                            'target' => $target,
                            'params' => ['method' => $method] + ($body !== null ? ['body' => $body] : []),
                            'onSuccess' => [['handler' => 'sequence', 'actions' => $onSuccess]],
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

    // ------------------------------------------------------------------ 노드 도우미

    /**
     * @param  array<string, array<string, mixed>>  $fields
     */
    private function defaultsLiteral(array $fields): string
    {
        $parts = [];

        foreach ($fields as $name => $field) {
            if (($field['kind'] ?? '') === 'boards' && is_string($field['default_slug'] ?? null)) {
                // 1d-1(4-3): 새 블록의 기본 게시판(티커 notice)은 게시판 목록에서 그 slug 의 id 를 바로 채운다(없으면 빈 선택 — 원본과 같다).
                $slug = json_encode($field['default_slug'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $parts[] = $name.": {mode: 'only', ids: (adminBoards?.data ?? []).filter((x) => x.slug === {$slug}).map((x) => x.id).slice(0, 1)}";

                continue;
            }

            $parts[] = $name.': '.json_encode($field['default'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return '{'.implode(', ', $parts).'}';
    }

    /**
     * @param  list<array<string, mixed>>  $children
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function div(string $class, array $children, array $props = [], ?string $if = null): array
    {
        $node = ['type' => 'basic', 'name' => 'Div'];

        if ($if !== null) {
            $node['if'] = $if;
        }

        $node['props'] = ['className' => $class] + $props;
        $node['children'] = $children;

        return $node;
    }

    /**
     * @return array<string, mixed>
     */
    private function text(string $name, string $class, string $text, ?string $if = null): array
    {
        $node = ['type' => 'basic', 'name' => $name];

        if ($if !== null) {
            $node['if'] = $if;
        }

        if ($class !== '') {
            $node['props'] = ['className' => $class];
        }

        $node['text'] = $text;

        return $node;
    }

    /**
     * @param  list<array<string, mixed>>  $actions
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function button(string $class, string $text, array $actions, array $props = []): array
    {
        return [
            'type' => 'basic',
            'name' => 'Button',
            'props' => ['type' => 'button', 'className' => $class] + $props,
            'actions' => $actions,
            'text' => $text,
        ];
    }
}
