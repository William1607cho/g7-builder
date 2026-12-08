<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SchemaMigrator;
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
 *   gbTabSec  이 화면에서 연 섹션 탭의 섹션 id(0.8.0 — 연 탭 자체는 주소 `tab` 과 계산 값 `_computed.gbTab`)
 *   dirty     저장하지 않은 변경 여부(참이면 게시 버튼을 막는다)
 *   saveErrors 저장 실패 위치 목록, showHistory 이력 펼침
 * 모달은 부모 `_local` 을 `$parent._local` 로 고친다(closeModal 보다 먼저 — 엔진 modal-usage 규칙).
 */
final class AdminLayoutGenerator
{
    use AdminBlockGrid;
    use AdminBlockHead;
    use AdminBundlePanel;
    use AdminBundleRename;
    use AdminEditMode;
    use AdminEditView;
    use AdminFieldKinds;
    use AdminIconPicker;
    use AdminIconUploads;
    use AdminImageUploads;
    use AdminLinkPanel;
    use AdminMediaKinds;
    use AdminPresetSlots;
    use AdminShapeSwitch;
    use AdminSketch;
    use AdminRepeatKinds;
    use AdminSectionTabs;
    use AdminSettingsRow;
    use AdminSliderItems;
    use AdminTemplateList;

    public const LAYOUT_NAME = 'builder_page';

    public const LANG = '$t:g7-builder.admin.';

    /** 0.8.0: page key from the address, shape-checked ({@see AdminTemplateList::KEY}) — home when absent or malformed */
    public const PAGE = '{{'.self::KEY.'}}';

    public const API = '/api/plugins/g7-builder/admin/pages/'.self::PAGE;

    /** 게시판 선택 칩 목록(관리자 API — 활성 게시판 id·이름) */
    public const BOARDS_API = '/api/plugins/g7-builder/admin/boards';

    /** 이 화면이 쓰는 부품(관리자 템플릿 sirsoft-admin_basic + 빌더 확장 컴포넌트 아이콘 미리보기) */
    public const ALLOWED_COMPONENTS = [
        // Ol·Li: the list guide (both registered in sirsoft-admin_basic components.json)
        // Input also serves as the file input of the social link icon box (`type: file`)
        'basic' => ['Div', 'Span', 'P', 'H1', 'H2', 'H3', 'H4', 'Button', 'A', 'Input', 'Textarea', 'Select', 'Label', 'Img', 'Ol', 'Li'],
        'composite' => ['Toggle', 'Modal', 'g7-builder.Icon'],
    ];

    /** 게시판 선택 칩 — 고름/안 고름 */
    private const C_CHIP_ON = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-full gbuilder:border gbuilder:border-blue-600 gbuilder:bg-blue-600 gbuilder:px-3 gbuilder:py-1 gbuilder:text-xs gbuilder:font-medium gbuilder:text-white gbuilder:dark:border-blue-400 gbuilder:dark:bg-blue-700';

    private const C_CHIP_OFF = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-full gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-1 gbuilder:text-xs gbuilder:text-gray-700 gbuilder:hover:bg-gray-100 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700';

    private const C_ICON_PREVIEW = 'gbuilder:size-5 gbuilder:shrink-0 gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    /** 이 화면이 쓰는 엔진 핸들러(코어 기본 핸들러만 — 확장 핸들러는 0) */
    public const ALLOWED_HANDLERS = ['setState', 'apiCall', 'openModal', 'closeModal', 'refetchDataSource', 'toast', 'sequence', 'showErrorPage', 'navigate', 'g7-builder.copyCode', 'g7-builder.reveal', 'g7-builder.setIcon', 'g7-builder.setImage'];

    private const S = '(_local.sections ?? pageDraft?.data?.config?.sections ?? [])';

    /**
     * 0.9.0 template settings being edited (`_local.gbOpts`, next to the sections) — else the loaded layout's, else none
     * (fields missing = their defaults, e.g. "hide the title of linked pages" on).
     */
    public const OPTS = '(_local.gbOpts ?? pageDraft?.data?.config?.options ?? {})';

    /** the same, read from inside a dialog */
    private const PARENT_OPTS = '($parent._local?.gbOpts ?? pageDraft?.data?.config?.options ?? {})';

    /** 0.8.0: outer wrapper — padding 32px from 1024px, 24px for 640–1023px, 16px below 640px; gray-50 (dark gray-900) */
    private const C_PAGE = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-6 gbuilder:bg-gray-50 gbuilder:p-8 gbuilder:dark:bg-gray-900';

    private const C_PAGE_T = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-6 gbuilder:bg-gray-50 gbuilder:p-6 gbuilder:dark:bg-gray-900';

    private const C_PAGE_M = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-6 gbuilder:bg-gray-50 gbuilder:p-4 gbuilder:dark:bg-gray-900';

    private const C_BAR = 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-2';

    private const C_H2 = 'gbuilder:text-xl gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100';

    /** card titles 18px (0.8.0) */
    private const C_H3 = 'gbuilder:text-lg gbuilder:font-semibold gbuilder:text-gray-900 gbuilder:dark:text-gray-100';

    private const C_MUTED = 'gbuilder:text-sm gbuilder:text-gray-600 gbuilder:dark:text-gray-400';

    private const C_WARN = 'gbuilder:text-sm gbuilder:text-amber-700 gbuilder:dark:text-amber-300';

    private const C_ERR = 'gbuilder:text-sm gbuilder:text-red-700 gbuilder:dark:text-red-300';

    /** card: padding 16, gap 16 (0.8.0, was 12), dark gray-800 so it stands out from the gray-900 wrapper */
    private const C_CARD = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-4 gbuilder:rounded-lg gbuilder:border gbuilder:border-gray-200 gbuilder:bg-white gbuilder:p-4 gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    private const C_SUBCARD = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-2 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:bg-gray-50 gbuilder:p-3 gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-900';

    private const C_BTN = 'gbuilder:inline-flex gbuilder:items-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm gbuilder:text-gray-800 gbuilder:hover:bg-gray-100 gbuilder:disabled:opacity-50 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100 gbuilder:dark:hover:bg-gray-700';

    private const C_BTN_PRIMARY = 'gbuilder:inline-flex gbuilder:items-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:bg-blue-600 gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm gbuilder:font-medium gbuilder:text-white gbuilder:hover:bg-blue-700 gbuilder:disabled:opacity-50 gbuilder:dark:bg-blue-700 gbuilder:dark:hover:bg-blue-600';

    private const C_BTN_DANGER = 'gbuilder:inline-flex gbuilder:items-center gbuilder:gap-1 gbuilder:rounded-md gbuilder:border gbuilder:border-red-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-1.5 gbuilder:text-sm gbuilder:text-red-700 gbuilder:hover:bg-red-50 gbuilder:dark:border-red-700 gbuilder:dark:bg-gray-800 gbuilder:dark:text-red-300 gbuilder:dark:hover:bg-gray-700';

    private const C_BTN_SMALL = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-2 gbuilder:py-0.5 gbuilder:text-xs gbuilder:text-gray-700 gbuilder:hover:bg-gray-100 gbuilder:disabled:opacity-40 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700';

    private const C_ROW = 'gbuilder:flex gbuilder:items-center gbuilder:gap-2 gbuilder:rounded-md gbuilder:border gbuilder:p-2';

    private const C_ROW_OFF = 'gbuilder:border-gray-200 gbuilder:bg-white gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-900';

    private const C_HANDLE = 'gbuilder:cursor-grab gbuilder:select-none gbuilder:px-1 gbuilder:text-gray-400 gbuilder:dark:text-gray-500';

    private const C_ROW_LABEL = 'gbuilder:flex gbuilder:min-w-0 gbuilder:flex-1 gbuilder:items-center gbuilder:gap-1 gbuilder:truncate gbuilder:text-left gbuilder:text-sm gbuilder:text-gray-800 gbuilder:dark:text-gray-100';

    private const C_FIELD = 'gbuilder:flex gbuilder:flex-col gbuilder:gap-1';

    private const C_LABEL = 'gbuilder:text-sm gbuilder:font-medium gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    private const C_INPUT = 'gbuilder:w-full gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-2 gbuilder:text-sm gbuilder:text-gray-900 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100';

    private const C_COLOR = 'gbuilder:h-9 gbuilder:w-14 gbuilder:cursor-pointer gbuilder:rounded gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800';

    /** Empty colour swatch behind a transparent picker box (same size as C_COLOR) */
    private const C_COLOR_EMPTY = 'gbuilder:absolute gbuilder:inset-0 gbuilder:rounded gbuilder:border-2 gbuilder:border-dashed gbuilder:border-gray-400 gbuilder:bg-white gbuilder:dark:border-gray-500 gbuilder:dark:bg-gray-800';

    private const C_INLINE = 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-2';

    private const C_GRID_FORM = 'gbuilder:grid gbuilder:grid-cols-2 gbuilder:gap-4';

    private const C_GRID_FORM_M = 'gbuilder:grid gbuilder:grid-cols-1 gbuilder:gap-3';

    /** Section list row label (layout tab): "섹션 N" and the column count stay, the first block title is cut */
    private const C_SEC_ROW_LABEL = 'gbuilder:flex gbuilder:min-w-0 gbuilder:flex-1 gbuilder:items-center gbuilder:justify-start gbuilder:gap-1 gbuilder:text-left gbuilder:text-sm gbuilder:text-gray-800 gbuilder:dark:text-gray-100';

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
        return self::syncOpts($this->layout());
    }

    /**
     * 0.9.0: the template settings state follows the sections state — wherever the sections state is cleared (reload
     * from the server) or refilled from a save result, the settings state is cleared / refilled the same way.
     *
     * @param  array<array-key, mixed>  $node
     * @return array<array-key, mixed>
     */
    private static function syncOpts(array $node): array
    {
        if (($node['handler'] ?? null) === 'setState' && is_array($node['params'] ?? null) && array_key_exists('sections', $node['params'])) {
            if ($node['params']['sections'] === null) {
                $node['params']['gbOpts'] = null;
                // 0.10.0: a reload also drops the icon upload marks — an upload still on its way then finds no mark
                // and leaves the newly loaded layout alone (`g7-builder.setIcon`), and no old error line stays behind
                $node['params']['gbIconBusy'] = null;
                $node['params']['gbIconErr'] = null;
            } elseif ($node['params']['sections'] === '{{result.data?.config?.sections ?? null}}') {
                $node['params']['gbOpts'] = '{{result.data?.config?.options ?? null}}';
            }
        }
        foreach ($node as $k => $v) {
            if (is_array($v)) {
                $node[$k] = self::syncOpts($v);
            }
        }

        return $node;
    }

    /**
     * @return array<string, mixed>
     */
    private function layout(): array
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
                // 0.9.0: template settings being edited (null = read the loaded layout's)
                'gbOpts' => null,
                // 0.8.0: id of the section whose tab was opened on this screen ('' = trust the address number)
                'gbTabSec' => '',
                'dirty' => false,
                'saveErrors' => null,
                'saveNotes' => [],
                'showHistory' => false,
                // icon names, once (read by the icon fields and the icon dialog)
                'gbIcons' => self::iconStateOptions(),
                // 1d-2: 프리셋 칸(펼침·카드 목록 — 이름·설명·썸네일만)
                'showPresets' => false,
                // uploaded icons card (header button)
                'showIcons' => false,
                // preset slots: the bundled defaults until the slot list arrives
                'gbPresets' => self::defaultSlotCards($this->presets),
                // 0.8.0: template list (create form, missing-address notice) and the edit view "more" menu
                'showCreate' => false,
                'newBundleName' => '',
                'newBundleLabel' => '',
                'gbMissing' => false,
                'showMore' => false,
                // 0.8.0: the template list request failed (home box only + notice)
                'gbListFailed' => false,
                // page linking: picked page id (string, '' = none) and where (end | start)
                'gbLinkPage' => '',
                'gbLinkWhere' => 'end',
            ],
            // 0.8.0: the open edit tab (-1 = "Section layout") — the only reader of the address tab value
            // 0.8.0: + the edit mode (the only other reader of the address mode value is the pageDraft parameter)
            'computed' => ['gbTab' => '{{'.self::TAB_COMPUTED.'}}', 'gbMode' => '{{'.self::MODE_COMPUTED.'}}'],
            'transition_overlay' => ['wait_for' => ['pageDraft']],
            'data_sources' => [
                [
                    'id' => 'pageDraft',
                    'label_key' => '$t:g7-builder.editor.data_source.pageDraft',
                    'type' => 'api',
                    'endpoint' => self::API.'/draft',
                    'method' => 'GET',
                    // 0.8.0: the server answers for the edit mode (published layout for direct edit)
                    'params' => ['mode' => '{{'.self::MODE_PARAM.'}}'],
                    'auto_fetch' => true,
                    'auth_required' => true,
                    'loading_strategy' => 'progressive',
                    'errorHandling' => [
                        '403' => ['handler' => 'showErrorPage', 'params' => ['target' => 'content']],
                        // 0.8.0: a well-formed address key that the server does not know — the list view sends it home
                        '404' => ['handler' => 'setState', 'params' => ['target' => 'local', 'gbMissing' => true]],
                    ],
                    'fallback' => ['data' => ['source' => 'empty', 'config' => ['_meta' => ['version' => SchemaMigrator::CURRENT], 'sections' => []], 'revision' => 0]],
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
                $this->linksDataSource(),
                $this->presetSlotsDataSource(),
                $this->iconsDataSource(),
                $this->imagesDataSource(),
            ],
            'modals' => [
                // 0.8.0: the publish dialog names the template ("‘<name>’ 템플릿을 발행합니다…") and refetches the list (status)
                // 0.8.0: home + another plugin that draws home is active → one warning line (does not block)
                // the published revision this dialog was shown with: the server refuses (409) when direct edits happened
                // since and the draft would drop them — the dialog stays open, reloads, and shows the warning line
                $this->confirmModal('gbuilder_publish_modal', 'publish', 'POST', self::API.'/publish', 'published', self::C_BTN_PRIMARY, ['sections' => null],
                    ['expected_revision' => '{{pageDraft?.data?.published_revision ?? 0}}'], $this->publishExtra(), ['bundles'], 'publish_named|name={{'.self::NAME.'}}', [],
                    $this->publishErrors()),
                // 0.8.0: draft changes refetch the list too (status pills)
                // the open tab keeps its section id: if the reloaded sections differ there, the computed tab is the layout tab
                $this->confirmModal('gbuilder_discard_modal', 'discard', 'DELETE', self::API.'/draft', 'discarded', self::C_BTN_DANGER, ['sections' => null, 'dirty' => false, 'saveErrors' => null],
                    null, null, ['bundles']),
                // 0.8.0: restoring still goes into the draft only, then the view switches to draft edit
                $this->confirmModal('gbuilder_restore_modal', 'restore', 'POST', self::API.'/history/{{_global.gbuilderRestore?.id}}/restore', 'restored', self::C_BTN_PRIMARY, ['sections' => null, 'dirty' => false, 'saveErrors' => null],
                    null, null, ['bundles'], null, [$this->toDraftMode('gbuilderRestore')]),
                // 1d-2: 프리셋 「초안에 적용」 — 엔진 모달로 한 번 확인(브라우저 confirm 아님)
                // 0.8.0: target = selected template (list) or the one being edited; the dialog names both
                $this->confirmModal('gbuilder_preset_modal', 'preset', 'POST', self::API.'/preset', 'preset_applied', self::C_BTN_PRIMARY,
                    ['sections' => null, 'dirty' => false, 'saveErrors' => null, 'saveNotes' => [], 'showHistory' => true],
                    ['preset' => '{{_global.gbuilderPreset?.id ?? \'\'}}'],
                    null, ['bundles'], 'preset_named|template={{'.self::NAME.'}}|preset={{_global.gbuilderPreset?.name ?? \'\'}}', [$this->toDraftMode('gbuilderPreset')]),
                $this->bundleDeleteModal(),
                $this->addBlockModal(),
                $this->iconModal(),
                // 0.8.0: direct save, copy to draft (AdminEditMode)
                $this->directModal(),
                $this->copyModal(),
                // preset slots: overwrite with this layout / back to default (AdminPresetSlots)
                ...$this->slotModals(),
                // image ↔ banner: fields that cannot be carried over (AdminShapeSwitch)
                $this->shapeModal(),
                // uploaded icons: delete by hand (AdminIconUploads)
                $this->iconDeleteModal(),
                // uploaded images: pick one for a block, delete by hand (AdminImageUploads)
                $this->imagePickModal(),
                $this->imageDeleteModal(),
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
        // 0.8.0: header and presets in both views; list view; edit view nodes each carry the edit condition (depth limit)
        $page = $this->div(self::C_PAGE, [
            $this->header(),
            $this->presetPanel(),
            // uploaded icons list (AdminIconUploads) — both views, opened from the header
            $this->iconsPanel(),
            $this->missingRedirect(),
            $this->listView(),
            // 0.9.0: which edit mode is on (AdminEditMode) — above the edit header, whose height differs by mode, so the
            // banner sits in the same place in both modes
            $this->inEdit($this->modeBanner()),
            $this->editHeader(),
            // page linking (AdminLinkPanel)
            $this->inEdit($this->linkPanel()),
            $this->inEdit($this->status()),
            $this->inEdit($this->errors()),
            $this->inEdit($this->saveNotes()),
            $this->inEdit($this->bundleRenameForm()),
            $this->inEdit($this->historyPanel()),
            // 0.8.0: tabs — "Section layout" (section list) / one tab per section (that section's form)
            $this->inEdit($this->tabBar()),
            $this->tabFix(),
            // 0.9.0: template settings on the section layout tab
            $this->inEdit($this->templateOptions()),
            $this->inEdit($this->sectionList()),
            $this->inEdit($this->sectionEditor()),
            $this->bottomBar(),
        ], ['data-testid' => 'gbuilder-admin']);
        // engine width ranges (no Tailwind width prefixes)
        $page['responsive'] = [
            '0-639' => ['props' => ['className' => self::C_PAGE_M]],
            '640-1023' => ['props' => ['className' => self::C_PAGE_T]],
        ];

        return $page;
    }

    /**
     * @return array<string, mixed>
     */
    private function status(): array
    {
        $lines = [];

        foreach (['draft', 'published'] as $source) {
            // 0.8.0: where the draft came from — draft edit only (direct edit always shows the published layout)
            $cond = self::MODE." === 'draft' && (pageDraft?.data?.source ?? 'empty') === '{$source}'";

            if ($source === 'draft') {
                // 0.8.0: "same as published" is the green pill in the edit header now — no text line
                $cond .= ' && pageDraft?.data?.same_as_published !== true';
            }

            $lines[] = $this->text('P', self::C_MUTED, self::LANG.'source.'.$source, "{{{$cond}}}");
        }

        // "No configuration yet" follows the sections being edited (local edits, else loaded draft or published);
        // missing, null and empty lists all count as zero sections.
        $lines[] = $this->text('P', self::C_MUTED, self::LANG.'source.empty', '{{('.self::S.'?.length ?? 0) === 0}}');

        // 0.8.0: the unsaved-changes line follows the edit mode
        $lines[] = $this->text('P', self::C_WARN, self::LANG.'dirty', '{{_local.dirty === true && '.self::MODE." === 'draft'}}");
        $lines[] = $this->text('P', self::C_WARN, self::LANG.'dirty_direct', '{{_local.dirty === true && '.self::MODE." === 'direct'}}");
        $lines[] = $this->directNotice();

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
            // 0.8.0: one kind marker per row — publish · before direct save · before preset · before import
            ...$this->historyKinds(),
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
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderRestore' => ['id' => '{{h.id}}', 'revision' => '{{h.revision}}', 'where' => self::WHERE]]],
                    ['handler' => 'openModal', 'target' => 'gbuilder_restore_modal'],
                ],
            ]], ['data-testid' => 'gbuilder-admin-restore-{{h.id}}']),
        ]);
        $row['iteration'] = ['source' => '{{pageHistory?.data ?? []}}', 'item_var' => 'h'];

        return $this->div(self::C_CARD, [
            // no number in the title: a template not written since the upgrade may still show more than 5 rows
            $this->text('H3', self::C_H3, self::LANG.'history_title'),
            $this->text('P', self::C_MUTED, self::LANG.'history_hint'),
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
            // the slot's current content as a structure sketch (the bundled picture files no longer match overwritten slots)
            $this->sketchNode('pc.sketch', 'gbuilder-admin-preset-sketch-{{pc.slot}}'),
            ...$this->slotCardTitle(),
            $this->text('P', self::C_MUTED, '{{pc.description}}', "{{(pc.description ?? '') !== ''}}"),
            ...$this->slotCardLines(),
            // 0.8.0: buttons at the card bottom, level across cards whatever the description length
            $this->div(self::C_INLINE.' gbuilder:mt-auto', [
                [
                    'type' => 'basic',
                    'name' => 'A',
                    'props' => [
                        'className' => self::C_BTN_SMALL,
                        // the slot number: an overwritten slot previews as written (builder permission)
                        'href' => '/?preset={{pc.slot}}',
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
                        // the slot number: the slot's current content (overwritten, else its default) is applied
                        ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderPreset' => ['id' => '{{String(pc.slot)}}', 'name' => "{{(pc.name ?? '') !== '' ? pc.name : '#' + pc.slot}}", 'where' => self::WHERE]]],
                        ['handler' => 'openModal', 'target' => 'gbuilder_preset_modal'],
                    ],
                // preset slots: dimmed until the server slot list is there (a fallback card may hide an overwritten slot)
                ]], ['data-testid' => 'gbuilder-admin-preset-apply-{{pc.id}}', 'disabled' => '{{_local.dirty === true || pc.fallback === true || !'.self::KNOWN.'}}']),
            ], ['data-testid' => 'gbuilder-admin-preset-actions-{{pc.id}}']),
        ]);
        $card['iteration'] = ['source' => '{{'.self::SLOT_CARDS.'}}', 'item_var' => 'pc'];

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
     * 0.9.0 "Template settings" (section layout tab, above the section list): "hide the title of linked pages" —
     * on while the layout has no value yet. Home has no linked page: dimmed with the reason. The reason line always
     * keeps its place and only turns invisible elsewhere, so the card is the same height for every template.
     *
     * @return array<string, mixed>
     */
    private function templateOptions(): array
    {
        $home = '{{'.self::KEY." === 'home'}}";

        return $this->div(self::C_CARD, [
            $this->text('H3', self::C_H3, self::LANG.'template_options'),
            $this->div(self::C_FIELD, [
                $this->text('Label', self::C_LABEL, self::LANG.'hide_page_title'),
                [
                    'type' => 'composite',
                    'name' => 'Toggle',
                    'props' => [
                        'checked' => '{{'.self::OPTS.'?.hide_page_title !== false}}',
                        'disabled' => $home,
                        'size' => 'sm',
                        'ariaLabel' => self::LANG.'hide_page_title',
                        'data-testid' => 'gbuilder-admin-opt-hide-page-title',
                    ],
                    // parentheses: the object literal must not run into the binding's closing braces
                    'actions' => [['type' => 'change', 'handler' => 'setState', 'params' => [
                        'target' => 'local',
                        'gbOpts' => '{{({...'.self::OPTS.', hide_page_title: $event.target.checked === true})}}',
                        'dirty' => true,
                    ]]],
                ],
                $this->text('P', self::C_MUTED, self::LANG.'hide_page_title_hint'),
                ['type' => 'basic', 'name' => 'P', 'props' => [
                    'className' => self::C_MUTED.' gbuilder:data-[off=false]:invisible',
                    'data-off' => $home,
                    'data-testid' => 'gbuilder-admin-opt-hide-page-title-off',
                ], 'text' => self::LANG.'hide_page_title_off'],
            ]),
        ], ['data-testid' => 'gbuilder-admin-template-options'], '{{'.self::TAB.' === -1}}');
    }

    /**
     * "Section layout" tab: section list — drag to reorder (engine sortable) + up/down/delete buttons (keyboard),
     * a row opens that section's tab, "add section" opens the new section's tab (0.8.0).
     *
     * @return array<string, mixed>
     */
    private function sectionList(): array
    {
        $s = self::S;
        $name = $this->sectionName();
        $row = $this->div(self::C_ROW.' '.self::C_ROW_OFF, [
            ['type' => 'basic', 'name' => 'Span', 'props' => [
                'className' => self::C_HANDLE,
                'data-drag-handle' => true,
                'title' => self::LANG.'drag',
                'aria-hidden' => 'true',
            ], 'text' => '⋮⋮'],
            [
                'type' => 'basic',
                'name' => 'Button',
                'props' => ['type' => 'button', 'className' => self::C_SEC_ROW_LABEL, 'data-testid' => 'gbuilder-admin-sec-{{si + 1}}'],
                'actions' => [$this->goTab('{{String(si + 1)}}', '{{sec.id}}')],
                'children' => [
                    $name[0],
                    $name[1],
                    $this->text('Span', self::C_MUTED.' gbuilder:shrink-0', '{{sec.columns?.length ?? 0}}'),
                    $this->text('Span', self::C_MUTED.' gbuilder:shrink-0', self::LANG.'cols_unit'),
                    $this->text('Span', self::C_MUTED.' gbuilder:shrink-0', self::LANG.'hidden_mobile', '{{sec.settings?.hide_mobile === true}}'),
                    $name[2],
                ],
            ],
            $this->button(self::C_BTN_SMALL, self::LANG.'move_up', [$this->edit(
                "si > 0 ? {$s}.map((x, i) => i === si - 1 ? {$s}[si] : (i === si ? {$s}[si - 1] : x)) : {$s}",
            )], ['disabled' => '{{si === 0}}', 'aria-label' => self::LANG.'move_up']),
            $this->button(self::C_BTN_SMALL, self::LANG.'move_down', [$this->edit(
                "si < {$s}.length - 1 ? {$s}.map((x, i) => i === si + 1 ? {$s}[si] : (i === si ? {$s}[si + 1] : x)) : {$s}",
            )], ['disabled' => "{{si === {$s}.length - 1}}", 'aria-label' => self::LANG.'move_down']),
            $this->button(self::C_BTN_SMALL, self::LANG.'remove', [$this->edit(
                "{$s}.filter((x, i) => i !== si)",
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
                    ],
                ]],
            ],
            $this->button(self::C_BTN, self::LANG.'add_section', [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    // a sequence step reads the state the previous step set: the new length = the new section's number
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => "{{[...{$s}, {$newSection}]}}", 'dirty' => true, 'gbTabSec' => '']],
                    $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => "{{String({$s}.length)}}", 'mode' => '{{'.self::MODE.'}}'], self::NO_REFETCH),
                    // 0.8.0: the new tab scrolls into view in the tab bar (focus stays)
                    ['handler' => 'g7-builder.reveal', 'params' => ['testid' => "gbuilder-admin-tab-{{{$s}.length}}", 'focus' => false]],
                ],
            ]], ['data-testid' => 'gbuilder-admin-add-section', 'disabled' => "{{{$s}.length >= ".PageSanitizer::MAX_SECTIONS.'}}']),
        ], ['data-testid' => 'gbuilder-admin-section-list'], '{{'.self::TAB.' === -1}}');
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
            if ($name === 'border_color') {
                // "Block border" group under the background colour
                // the whole form row, so the group starts under the background colour (two-column form)
                $group = $this->text('P', self::C_H3.' gbuilder:col-span-full gbuilder:text-sm', self::LANG.'section_border_group');
                $group['props']['data-testid'] = 'gbuilder-admin-section-border-group';
                $fields[] = $group;
            }
            $node = $this->field('section', $name, $field, "{$sect}.settings?.{$name}", fn (string $value): string => $this->mapSection("{...x, settings: {...x.settings, {$name}: {$value}}}"), 4);
            $offs = [];
            if (is_string($field['off_unless'] ?? null)) {
                // dimmed (value kept) while the field it depends on is empty — e.g. border width without a colour
                $offs[] = "({$sect}.settings?.{$field['off_unless']} ?? '') === ''";
            }
            if (is_array($field['off_if'] ?? null)) {
                // 0.9.0: not used while another field has one value (corner radius ← width "full"); dimmed with the
                // reason then. The reason line always keeps its place and only turns invisible otherwise — switching the
                // width never moves the form (no line appearing or going)
                [$dep, $is] = $field['off_if'];
                $cond = "({$sect}.settings?.{$dep} ?? '') === '{$is}'";
                $offs[] = $cond;
                $node['children'][] = ['type' => 'basic', 'name' => 'P', 'props' => [
                    'className' => self::C_MUTED.' gbuilder:data-[off=false]:invisible',
                    'data-off' => '{{'.$cond.'}}',
                    'data-testid' => 'gbuilder-admin-'.str_replace('_', '-', $name).'-'.$is.'-off',
                ], 'text' => self::LANG.$name.'_'.$is.'_off'];
            }
            if ($offs !== []) {
                $node = self::dimSelect($node, '{{'.implode(' || ', $offs).'}}');
            }
            $fields[] = $node;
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
            // 0.8.0: one "+ add block" box opens the icon grid dialog (AdminBlockGrid)
            $this->addBlockBox(),
        ], ['data-testid' => 'gbuilder-admin-col-{{ci + 1}}']);
        $column['iteration'] = ['source' => "{{{$sect}.columns ?? []}}", 'item_var' => 'col', 'index_var' => 'ci'];

        // 0.8.0: one section tab — shown only when the computed tab opens a section (so the section exists)
        return $this->div(self::C_CARD, [
            $this->div(self::C_INLINE, [
                $this->text('H3', self::C_H3, self::LANG.'section_settings'),
                $this->text('Span', self::C_H3, '{{'.$this->sel().' + 1}}'),
            ]),
            $settings,
            $this->div(self::C_COLS, [$column], ['data-testid' => 'gbuilder-admin-columns-area']),
        ], ['data-testid' => 'gbuilder-admin-section-editor'], '{{'.self::TAB.' >= 0}}');
    }

    /**
     * 열 안의 블록 목록 — 끌어서 순서 바꾸기 + 위·아래·삭제 버튼, 블록 종류별 폼(칸 선언에서 생성).
     *
     * @return array<string, mixed>
     */
    private function blockList(): array
    {
        // 블록 종류별 폼 — 감싸개 없이 칸마다 종류 조건을 단다(깊이 상한 10).
        // image and hero start with "Shape: Image / Banner (hero)" (AdminShapeSwitch)
        $forms = [$this->shapeSwitch()];
        // fields drawn inside an image cell (its address and its place) are not drawn again on their own
        $inCell = $this->imageCellParts();

        foreach ($this->blocks->names() as $type) {
            $settings = [];
            foreach ($this->blocks->get($type)->fields() as $name => $field) {
                if (in_array($name, $inCell[$type] ?? [], true)) {
                    continue;
                }
                if (($field['hidden'] ?? false) === true) {
                    // kept in the data, not shown (e.g. spacer height steps — the pixel field reads them)
                    continue;
                }
                if (($field['row'] ?? '') === 'settings') {
                    // drawn together after the block's other fields: names on one line, dropdowns on the next (AdminSettingsRow)
                    $settings[$name] = $field;

                    continue;
                }
                $node = $this->field($type, $name, $field, "blk.props?.{$name}", fn (string $value): string => $this->mapBlock("{...b, props: {...b.props, {$name}: {$value}}}"), 7);
                // `hide_when`: an expression on the block that takes the field away (e.g. the height of an upright video)
                $hide = is_string($field['hide_when'] ?? null) ? " && !({$field['hide_when']})" : '';
                $node['if'] = "{{blk.type === '{$type}'{$hide}}}";
                // where the field's note is shown: with the field, or (`note_always`) also while `show_when` hides the field
                $noteIf = $node['if'];
                if (is_array($field['show_when'] ?? null)) {
                    // shown only while another field has a given value (e.g. overlay fields while the caption is over the image)
                    [$on, $is] = $field['show_when'];
                    $default = (string) ($this->blocks->get($type)->fields()[$on]['default'] ?? '');
                    $node['if'] = "{{blk.type === '{$type}' && (blk.props?.{$on} ?? '{$default}') === '{$is}'{$hide}}}";
                    $noteIf = ($field['note_always'] ?? false) === true ? $noteIf : $node['if'];
                }
                $forms[] = $node;

                if (is_string($field['note'] ?? null)) {
                    // a one-line note under the field, shown with it (e.g. how the band colour picks its letter colour)
                    $forms[] = ['type' => 'basic', 'name' => 'P', 'if' => $noteIf, 'props' => ['className' => self::C_MUTED, 'data-testid' => "gbuilder-admin-note-{$type}-{$name}"], 'text' => self::LANG.$field['note']];
                }

                if ($type === 'hero' && $name === 'heading') {
                    // 0.8.0 display context: outside home the hero title is drawn as h2 (the page title is the h1)
                    $forms[] = ['type' => 'basic', 'name' => 'P', 'if' => "{{blk.type === 'hero' && ".self::KEY." !== 'home'}}", 'props' => ['className' => self::C_MUTED, 'data-testid' => 'gbuilder-admin-hero-heading-note'], 'text' => self::LANG.'hero_h2_note'];
                }
            }
            if ($settings !== []) {
                $forms[] = $this->settingsRow($type, $settings);
            }
        }

        // 0.8.0: head band drawn in one place (AdminBlockHead)
        $card = $this->div(self::C_BLK_CARD, [
            $this->blockHead([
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
            'props' => ['className' => self::C_BLK_LIST],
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
            // `fallback`: what to show while the value is not saved yet (e.g. the spacer step read as pixels)
            'int' => [$this->input('Input', ['type' => 'number', 'min' => (int) ($field['min'] ?? 0), 'max' => (int) ($field['max'] ?? 0), 'step' => 1], "{{String({$valueExpr} ?? ".($field['fallback'] ?? "''").')}}', $update("(\$event.target.value === '' ? {$valueExpr} : Math.max(".(int) ($field['min'] ?? 0).', Math.min('.(int) ($field['max'] ?? 0).', Math.round(Number($event.target.value) || 0))))'), $testid)],
            'enum' => [$this->select($scope, $name, (array) ($field['values'] ?? []), "{{{$valueExpr} ?? '".(string) ($field['default'] ?? '')."'}}", $update('$event.target.value'), $testid)],
            'bool' => [[
                'type' => 'composite',
                'name' => 'Toggle',
                'props' => ['checked' => "{{{$valueExpr} === true}}", 'size' => 'sm', 'ariaLabel' => self::LANG."field.{$scope}.{$name}", 'data-testid' => $testid],
                'actions' => [$this->edit($update('$event.target.checked === true'), [], 'change')],
            ]],
            'color' => ($field['required'] ?? false) === true && preg_match('/^#[0-9a-f]{6}$/', (string) ($field['default'] ?? '')) === 1
                ? $this->colorControls($valueExpr, $update, $testid, true, (string) $field['default'])
                : $this->colorControls($valueExpr, $update, $testid),
            'html' => [
                $this->input('Textarea', ['rows' => 8, 'maxLength' => (int) ($field['max'] ?? 20000), 'spellCheck' => 'false'], "{{{$valueExpr} ?? ''}}", $update('$event.target.value'), $testid),
                $this->text('P', self::C_MUTED, self::LANG.'html_hint'),
            ],
            'icon' => [$this->div(self::C_INLINE, $this->iconControls($scope, $valueExpr, $testid, (string) ($field['default'] ?? '')))],
            'boards' => $this->boardControls($valueExpr, $update, $testid),
            'link', 'image' => $this->urlControls($valueExpr, $update, $testid, $kind === 'image'),
            // upload box · the block's address field · pick an uploaded image · where the square is cut (AdminImageUploads)
            'upload_image' => $this->imageCell($scope, $name, $field, $testid),
            // a media address and, once the field is left, what the server made of it (AdminMediaKinds)
            'youtube', 'map_code' => $this->mediaControls($kind, $name, $valueExpr, $update, $testid),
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

        if ($kind === 'upload_image') {
            // the image cell arranges itself by the width of this field (AdminImageUploads)
            return $this->div(self::C_FIELD.' '.self::C_IMG_FIELD, [$label, ...$controls]);
        }

        return $this->div(self::C_FIELD, [$label, ...$controls]);
    }

    /**
     * @param  callable(string): string  $update
     * @return list<array<string, mixed>>
     */
    private function colorControls(string $valueExpr, callable $update, string $testid, bool $required = false, string $fallback = '#ffffff'): array
    {
        if ($required) {
            // a colour that always has a value (the server reads an empty one as the field default): picker and value only
            $input = $this->input('Input', ['type' => 'color'], "{{{$valueExpr} || '{$fallback}'}}", $update('$event.target.value'), $testid);
            $input['props']['className'] = self::C_COLOR.' gbuilder:block';

            return [$input, $this->text('Span', self::C_MUTED, "{{{$valueExpr} || '{$fallback}'}}")];
        }

        // 0.8.0: no colour → the picker box turns transparent over a dashed empty swatch (it still opens the picker)
        // input() puts the text-input class first (`+` keeps it), so the picker box class is set here — before 0.8.0
        // the picker box had the full-width text-input class and showed as a long white bar
        $input = $this->input('Input', ['type' => 'color'], "{{{$valueExpr} || '#ffffff'}}", $update('$event.target.value'), $testid);
        $input['props']['className'] = self::C_COLOR.' gbuilder:relative gbuilder:block gbuilder:data-[empty=true]:opacity-0';
        $input['props']['data-empty'] = "{{({$valueExpr} ?? '') === ''}}";

        return [
            [
                'type' => 'basic',
                'name' => 'Span',
                'props' => ['className' => 'gbuilder:relative gbuilder:inline-block gbuilder:shrink-0'],
                'children' => [
                    ['type' => 'basic', 'name' => 'Span', 'props' => ['className' => self::C_COLOR_EMPTY, 'aria-hidden' => 'true', 'data-testid' => $testid.'-swatch']],
                    $input,
                ],
            ],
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
     * Dims every select inside a field node (the value stays; the field reads as not in use).
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function dimSelect(array $node, string $off): array
    {
        if (($node['name'] ?? '') === 'Select') {
            $node['props']['disabled'] = $off;
        }
        foreach ($node['children'] ?? [] as $i => $child) {
            $node['children'][$i] = self::dimSelect($child, $off);
        }

        return $node;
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

    /** 열린 섹션 탭의 자리(0.8.0 — 레이아웃 계산 값, -1 이면 섹션 레이아웃 탭이라 섹션 폼이 그려지지 않는다) */
    private function sel(): string
    {
        return self::TAB;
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
                'body' => [
                    'config' => ['_meta' => ['version' => SchemaMigrator::CURRENT], 'sections' => '{{'.self::S.'}}', 'options' => '{{'.self::OPTS.'}}'],
                    // the revision this editor's layout is based on: the shown draft's base, else the published
                    // revision; unknown (no edit data) → null, the server keeps its old rule
                    'base_revision' => '{{'.self::BASE_SHOWN.'}}',
                ],
            ],
            'onSuccess' => [[
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => '{{result.data?.config?.sections ?? null}}', 'dirty' => false, 'saveErrors' => null, 'saveNotes' => '{{result.data?.notes ?? []}}']],
                    ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.saved']],
                    ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageDraft']],
                    // status pills (draft pending) come from the list
                    ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'bundles']],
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
     * @param  string|null  $confirmText  Translation key (with `|param={{…}}`) under `modal.` replacing `{$key}_confirm` (0.8.0: names the template)
     * @param  list<array<string, mixed>>|null  $onError  actions on failure (default: close the dialog, error toast)
     * @return array<string, mixed>
     */
    private function confirmModal(string $id, string $key, string $method, string $target, string $message, string $confirmClass, array $parentState, ?array $body = null, ?array $extra = null, array $refetch = [], ?string $confirmText = null, array $after = [], ?array $onError = null): array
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

        // 0.8.0: e.g. switch to draft edit after a write that lands in the draft
        array_push($onSuccess, ...$after);

        return [
            'id' => $id,
            'type' => 'composite',
            'name' => 'Modal',
            'props' => ['title' => self::LANG."modal.{$key}_title", 'size' => 'sm'],
            'children' => [
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-4', [
                    ...($extra !== null ? [$extra] : []),
                    $this->text('P', 'gbuilder:text-sm gbuilder:text-gray-800 gbuilder:dark:text-gray-100', self::LANG.'modal.'.($confirmText ?? "{$key}_confirm")),
                    $this->div('gbuilder:flex gbuilder:justify-end gbuilder:gap-2', [
                        $this->button(self::C_BTN, self::LANG.'modal.cancel', [['type' => 'click', 'handler' => 'closeModal', 'target' => $id]]),
                        $this->button($confirmClass, self::LANG.'modal.confirm', [[
                            'type' => 'click',
                            'handler' => 'apiCall',
                            'auth_required' => true,
                            'target' => $target,
                            'params' => ['method' => $method] + ($body !== null ? ['body' => $body] : []),
                            'onSuccess' => [['handler' => 'sequence', 'actions' => $onSuccess]],
                            'onError' => [['handler' => 'sequence', 'actions' => $onError ?? [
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
