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
 * Admin edit screen generator — builds the admin layout JSON (`resources/layouts/admin/builder_page.json`) from the
 * field declarations of the block registry (`BlockType::fields()`) and the section settings
 * (`SectionSettings::fields()`).
 *
 * A development tool (`scripts/` is left out of the archive). Run by `scripts/build-admin.php`; compare with `--check`.
 *
 * Screen state (`_local`)
 *   sections  the section array being edited (null: the draft data source value) — setState replaces it whole
 *   gbTabSec  section id of the section tab opened on this screen (the open tab itself is the address `tab` and the
 *             computed value `_computed.gbTab`)
 *   dirty     whether there are unsaved changes (true blocks the publish button)
 *   gbOpen    id of the one block card that is open ('' = all folded) — screen only, never saved, no unsaved mark
 *             ({@see AdminBlockOpen})
 *   gbRen, gbRenText  1.1.0: section whose tab is being renamed and the text in its name box — screen only
 *             ({@see AdminSectionTabs::nameBox()}); the name itself is written to `sections` (and dirty) when the box closes
 *   gbMoved, gbMoveFrom, gbMoveTo  1.2.0: id of the section moved last (the move steps find its new number by it) and
 *             the old and new numbers of the screen reader line — screen only, never saved
 *   saveErrors list of save failure places, showHistory history expanded
 * Dialogs change the parent `_local` through `$parent._local` (before closeModal — the engine modal-usage rule).
 */
final class AdminLayoutGenerator
{
    use AdminBlockGrid;
    use AdminBlockHead;
    use AdminBlockOpen;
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

    /** Board chip list (admin API — active board ids and names) */
    public const BOARDS_API = '/api/plugins/g7-builder/admin/boards';

    /** Components this screen uses (admin template sirsoft-admin_basic + the builder Icon component for previews) */
    public const ALLOWED_COMPONENTS = [
        // Ol·Li: the list guide (both registered in sirsoft-admin_basic components.json)
        // Input also serves as the file input of the social link icon box (`type: file`)
        'basic' => ['Div', 'Span', 'P', 'H1', 'H2', 'H3', 'H4', 'Button', 'A', 'Input', 'Textarea', 'Select', 'Label', 'Img', 'Ol', 'Li'],
        'composite' => ['Toggle', 'Modal', 'g7-builder.Icon'],
    ];

    /** Board chip — chosen / not chosen */
    private const C_CHIP_ON = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-full gbuilder:border gbuilder:border-blue-600 gbuilder:bg-blue-600 gbuilder:px-3 gbuilder:py-1 gbuilder:text-xs gbuilder:font-medium gbuilder:text-white gbuilder:dark:border-blue-400 gbuilder:dark:bg-blue-700';

    private const C_CHIP_OFF = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-full gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-1 gbuilder:text-xs gbuilder:text-gray-700 gbuilder:hover:bg-gray-100 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700';

    private const C_ICON_PREVIEW = 'gbuilder:size-5 gbuilder:shrink-0 gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    /** Engine handlers this screen uses (core handlers plus the builder's own `g7-builder.*` handlers) */
    public const ALLOWED_HANDLERS = ['setState', 'apiCall', 'openModal', 'closeModal', 'refetchDataSource', 'toast', 'sequence', 'showErrorPage', 'navigate', 'g7-builder.copyCode', 'g7-builder.reveal', 'g7-builder.leave', 'g7-builder.setIcon', 'g7-builder.setImage', 'g7-builder.uploadStart', 'g7-builder.uploadDone'];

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

    /** Preset panel */
    private const C_PRESET_GRID = 'gbuilder:grid gbuilder:grid-cols-4 gbuilder:gap-4';

    private const C_BADGE = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-full gbuilder:bg-amber-100 gbuilder:px-2 gbuilder:py-0.5 gbuilder:text-xs gbuilder:font-medium gbuilder:text-amber-900 gbuilder:dark:bg-amber-900 gbuilder:dark:text-amber-100';

    /** @var list<array{id: string, name: string, description: string}> preset cards */
    private readonly array $presets;

    /**
     * @param  list<array{id: string, name: string, description: string}>|null  $presets  preset cards (default: the repository preset files — PresetRegistry::cards())
     */
    public function __construct(private readonly BlockRegistry $blocks, ?array $presets = null)
    {
        $this->presets = $presets ?? (new PresetRegistry)->cards();
    }

    /**
     * Output file format — shared by the run script and the tests.
     *
     * Indentation is one space instead of four (with deep nesting, leading spaces took three quarters of the file). The
     * content (JSON values) is unchanged — line breaks inside JSON strings are escaped, so every leading space is
     * indentation.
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
     * The template settings state follows the sections state — wherever the sections state is cleared (reload from the
     * server) or refilled from a save result, the settings state is cleared / refilled the same way.
     *
     * @param  array<array-key, mixed>  $node
     * @return array<array-key, mixed>
     */
    private static function syncOpts(array $node): array
    {
        if (($node['handler'] ?? null) === 'setState' && is_array($node['params'] ?? null) && array_key_exists('sections', $node['params'])) {
            if ($node['params']['sections'] === null) {
                $node['params']['gbOpts'] = null;
                // another layout is loaded: every block card starts folded again (block ids may repeat between layouts)
                $node['params']['gbOpen'] = '';
                // 1.1.0: a tab name box still open is dropped with the old layout (nothing written)
                $node['params']['gbRen'] = '';
                // a reload also drops the upload marks — an upload still on its way then finds no mark and leaves the
                // newly loaded layout alone (`g7-builder.setIcon`, `g7-builder.setImage`), and no old error line stays
                foreach (['gbIconBusy', 'gbIconErr', 'gbImgBusy', 'gbImgErr'] as $mark) {
                    $node['params'][$mark] = null;
                }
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
            'state' => $this->state(),
            // the open edit tab (-1 = "Section layout") — the only reader of the address tab value — and the edit mode
            // (the only other reader of the address mode value is the pageDraft parameter)
            'computed' => ['gbTab' => '{{'.self::TAB_COMPUTED.'}}', 'gbMode' => '{{'.self::MODE_COMPUTED.'}}'],
            'transition_overlay' => ['wait_for' => ['pageDraft']],
            'data_sources' => $this->dataSources(),
            'modals' => $this->modals(),
            'slots' => [
                'content' => [$this->page()],
            ],
        ];
    }

    /**
     * The screen's own state at first (`_local`).
     *
     * @return array<string, mixed>
     */
    private function state(): array
    {
        return [
            'sections' => null,
            // template settings being edited (null = read the loaded layout's)
            'gbOpts' => null,
            // id of the section whose tab was opened on this screen ('' = trust the address number)
            'gbTabSec' => '',
            // id of the open block card ('' = all folded — the screen opens with every card folded)
            'gbOpen' => '',
            // 1.1.0: id of the section whose tab is being renamed ('' = none) and the text in its name box
            'gbRen' => '',
            'gbRenText' => '',
            // 1.2.0: id of the section moved last (tab drag) and the numbers of the screen reader line ('' = none)
            'gbMoved' => '',
            'gbMoveFrom' => '',
            'gbMoveTo' => '',
            'dirty' => false,
            'saveErrors' => null,
            'saveNotes' => [],
            'showHistory' => false,
            // icon names, once (read by the icon fields and the icon dialog)
            'gbIcons' => self::iconStateOptions(),
            // preset panel (expandable card list — name, description and sketch)
            'showPresets' => false,
            // uploaded icons card (header button)
            'showIcons' => false,
            // preset slots: the bundled defaults until the slot list arrives
            'gbPresets' => self::defaultSlotCards($this->presets),
            // template list (create form, missing-address notice) and the edit view "more" menu
            'showCreate' => false,
            'newBundleName' => '',
            'newBundleLabel' => '',
            'gbMissing' => false,
            'showMore' => false,
            // the template list request failed (home box only + notice)
            'gbListFailed' => false,
            // page linking: picked page id (string, '' = none) and where (end | start)
            'gbLinkPage' => '',
            'gbLinkWhere' => 'end',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function dataSources(): array
    {
        return [
            [
                'id' => 'pageDraft',
                'label_key' => '$t:g7-builder.editor.data_source.pageDraft',
                'type' => 'api',
                'endpoint' => self::API.'/draft',
                'method' => 'GET',
                // the server answers for the edit mode (published layout for direct edit)
                'params' => ['mode' => '{{'.self::MODE_PARAM.'}}'],
                'auto_fetch' => true,
                'auth_required' => true,
                'loading_strategy' => 'progressive',
                'errorHandling' => [
                    '403' => ['handler' => 'showErrorPage', 'params' => ['target' => 'content']],
                    // a well-formed address key that the server does not know — the list view sends it home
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
        ];
    }

    /**
     * Every dialog of the screen. The four draft writes here refetch the template list too (its status pills).
     *
     * @return list<array<string, mixed>>
     */
    private function modals(): array
    {
        $reload = ['sections' => null, 'dirty' => false, 'saveErrors' => null];

        return [
            // The publish dialog names the template; on home it warns (without blocking) while another plugin that draws
            // home is active. It sends the published revision it was shown with: the server refuses (409) when direct
            // edits happened since and the draft would drop them — the dialog stays open, reloads, and shows the warning.
            $this->confirmModal('gbuilder_publish_modal', 'publish', 'POST', self::API.'/publish', 'published', self::C_BTN_PRIMARY, ['sections' => null],
                ['expected_revision' => '{{pageDraft?.data?.published_revision ?? 0}}'], $this->publishExtra(), ['bundles'], 'publish_named|name={{'.self::NAME.'}}', [],
                $this->publishErrors()),
            // the open tab keeps its section id: if the reloaded sections differ there, the computed tab is the layout tab
            $this->confirmModal('gbuilder_discard_modal', 'discard', 'DELETE', self::API.'/draft', 'discarded', self::C_BTN_DANGER, $reload,
                null, null, ['bundles']),
            // restoring goes into the draft only, then the view switches to draft edit
            $this->confirmModal('gbuilder_restore_modal', 'restore', 'POST', self::API.'/history/{{_global.gbuilderRestore?.id}}/restore', 'restored', self::C_BTN_PRIMARY, $reload,
                null, null, ['bundles'], null, [$this->toDraftMode('gbuilderRestore')]),
            // preset "apply to draft": the target is the selected template (list) or the one being edited; both are named
            $this->confirmModal('gbuilder_preset_modal', 'preset', 'POST', self::API.'/preset', 'preset_applied', self::C_BTN_PRIMARY,
                $reload + ['saveNotes' => [], 'showHistory' => true],
                ['preset' => '{{_global.gbuilderPreset?.id ?? \'\'}}'],
                null, ['bundles'], 'preset_named|template={{'.self::NAME.'}}|preset={{_global.gbuilderPreset?.name ?? \'\'}}', [$this->toDraftMode('gbuilderPreset')]),
            $this->bundleDeleteModal(),
            $this->addBlockModal(),
            $this->iconModal(),
            // direct save, copy to draft (AdminEditMode)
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
        ];
    }

    // ------------------------------------------------------------------ screen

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
        // 1.2.0: screen reader line after a section move (not drawn — no place in the column)
        $lines[] = $this->moveNotice();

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
     * What saving changed — the save result `notes` (places where a disallowed address was emptied, and so on). Replaced
     * on the next save.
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
     * Preset panel — four cards (name, description, sketch), "preview" (`/?preset=<id>` in a new window, noopener
     * noreferrer) and "apply to draft" (confirmed in an engine dialog — {@see confirmModal()}). Unsaved changes block
     * applying (with a hint to save before overwriting).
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
                'responsive' => ['mobile' => ['props' => ['className' => self::C_GRID_FORM_M]]],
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
     * One row of the section list: drag handle, the section (opens its tab), up, down, remove (iteration `sec`, `si`).
     *
     * @return array<string, mixed>
     */
    private function sectionRow(): array
    {
        $s = self::S;
        $name = $this->sectionName();

        return $this->div(self::C_ROW.' '.self::C_ROW_OFF, [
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
    }

    /**
     * "Add section": one empty column, then the new section's tab opens and scrolls into view.
     *
     * @return array<string, mixed>
     */
    private function addSectionButton(): array
    {
        $s = self::S;
        $newSection = "{id: 's' + Date.now(), settings: ".$this->defaultsLiteral(SectionSettings::fields())
            .", columns: [{id: 'c' + Date.now(), width: 1, blocks: []}]}";

        return $this->button(self::C_BTN, self::LANG.'add_section', [[
            'type' => 'click',
            'handler' => 'sequence',
            'actions' => [
                // a sequence step reads the state the previous step set: the new length = the new section's number
                ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => "{{[...{$s}, {$newSection}]}}", 'dirty' => true, 'gbTabSec' => '']],
                $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => "{{String({$s}.length)}}", 'mode' => '{{'.self::MODE.'}}'], self::NO_REFETCH),
                // the new tab scrolls into view in the tab bar (focus stays)
                ['handler' => 'g7-builder.reveal', 'params' => ['testid' => "gbuilder-admin-tab-{{{$s}.length}}", 'focus' => false]],
            ],
        ]], ['data-testid' => 'gbuilder-admin-add-section', 'disabled' => "{{{$s}.length >= ".PageSanitizer::MAX_SECTIONS.'}}']);
    }

    /**
     * "Section layout" tab: section list — drag to reorder (engine sortable) or the rows' own buttons (keyboard), and
     * "add section".
     *
     * @return array<string, mixed>
     */
    private function sectionList(): array
    {
        $s = self::S;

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
                'itemTemplate' => $this->sectionRow(),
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
            $this->addSectionButton(),
        ], ['data-testid' => 'gbuilder-admin-section-list'], '{{'.self::TAB.' === -1}}');
    }

    /**
     * The fields of the chosen section's settings (from `SectionSettings::fields()`).
     *
     * @return list<array<string, mixed>>
     */
    private function sectionFields(): array
    {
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
            $node = $this->field('section', $name, $field, "{$sect}.settings?.{$name}", fn (string $value): string => $this->mapSection("{...x, settings: {...x.settings, {$name}: {$value}}}"));
            $offs = [];
            if (is_string($field['off_if_empty'] ?? null)) {
                // dimmed (value kept) while the field it depends on is empty — e.g. border width without a colour
                $offs[] = "({$sect}.settings?.{$field['off_if_empty']} ?? '') === ''";
            }
            if (is_array($field['off_if'] ?? null)) {
                // not used while another field has one value (corner radius ← width "full"); dimmed with the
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

        return $fields;
    }

    /**
     * How many columns the chosen section has (a column taken away goes with its blocks).
     *
     * @return array<string, mixed>
     */
    private function columnsField(): array
    {
        $sect = $this->sect();

        return $this->div(self::C_FIELD, [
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
    }

    /**
     * One column of the chosen section: its blocks and the "+ add block" box (iteration `col`, `ci`).
     *
     * @return array<string, mixed>
     */
    private function columnCard(): array
    {
        $column = $this->div(self::C_SUBCARD, [
            $this->div(self::C_INLINE, [
                $this->text('H4', self::C_H3, self::LANG.'column'),
                $this->text('Span', self::C_H3, '{{ci + 1}}'),
            ]),
            $this->blockList(),
            $this->text('P', self::C_MUTED, self::LANG.'no_blocks', '{{(col.blocks?.length ?? 0) === 0}}'),
            // opens the icon grid dialog (AdminBlockGrid)
            $this->addBlockBox(),
        ], ['data-testid' => 'gbuilder-admin-col-{{ci + 1}}']);
        $column['iteration'] = ['source' => '{{'.$this->sect().'.columns ?? []}}', 'item_var' => 'col', 'index_var' => 'ci'];

        return $column;
    }

    /**
     * One section tab: the chosen section's settings, column count and blocks per column — shown only when the computed
     * tab opens a section (so the section exists).
     *
     * @return array<string, mixed>
     */
    private function sectionEditor(): array
    {
        $settings = [
            'type' => 'basic',
            'name' => 'Div',
            'props' => ['className' => self::C_GRID_FORM, 'data-testid' => 'gbuilder-admin-section-form'],
            'responsive' => ['mobile' => ['props' => ['className' => self::C_GRID_FORM_M]]],
            'children' => [...$this->sectionFields(), $this->columnsField()],
        ];

        return $this->div(self::C_CARD, [
            $this->div(self::C_INLINE, [
                $this->text('H3', self::C_H3, self::LANG.'section_settings'),
                $this->text('Span', self::C_H3, '{{'.$this->sel().' + 1}}'),
                // 1.2.0: "◀ 앞으로" / "뒤로 ▶" (AdminSectionTabs)
                ...$this->moveButtons(),
            ]),
            $settings,
            $this->div(self::C_COLS, [$this->columnCard()],['data-testid' => 'gbuilder-admin-columns-area']),
        ], ['data-testid' => 'gbuilder-admin-section-editor'], '{{'.self::TAB.' >= 0}}');
    }

    /**
     * Block list of a column — drag to reorder plus up, down and delete buttons, and a form per block type (generated from
     * the field declarations).
     *
     * @return array<string, mixed>
     */
    private function blockList(): array
    {
        // one form per block type — no wrapper; each field carries the type condition (depth limit 10)
        // image and hero start with "Shape: Image / Banner (hero)" (AdminShapeSwitch)
        $forms = [$this->shapeSwitch()];
        // fields drawn inside an image cell (its address and its place) are not drawn again on their own
        $inCell = $this->imageCellParts();

        foreach ($this->blocks->names() as $type) {
            array_push($forms, ...$this->blockForms($type, $inCell[$type] ?? []));
        }

        // one block open at a time: every form node also needs its block to be open (AdminBlockOpen)
        $forms = array_map(static fn (array $node): array => self::onlyOpen($node), $forms);

        // 0.8.0: head band drawn in one place (AdminBlockHead); up and down scroll the moved card into view
        // folded: no inner padding — no blank strip under the head band (AdminBlockOpen)
        $card = $this->div(self::cardClass(), [
            $this->blockHead([
                $this->button(self::C_BTN_SMALL, self::LANG.'move_up', [$this->moveAndShow($this->mapColumn(
                    'bi > 0 ? {...c, blocks: c.blocks.map((b, j) => j === bi - 1 ? c.blocks[bi] : (j === bi ? c.blocks[bi - 1] : b))} : c'
                ), -1)], ['disabled' => '{{bi === 0}}', 'aria-label' => self::LANG.'move_up']),
                $this->button(self::C_BTN_SMALL, self::LANG.'move_down', [$this->moveAndShow($this->mapColumn(
                    'bi < c.blocks.length - 1 ? {...c, blocks: c.blocks.map((b, j) => j === bi + 1 ? c.blocks[bi] : (j === bi ? c.blocks[bi + 1] : b))} : c'
                ), 1)], ['disabled' => '{{bi === (col.blocks?.length ?? 0) - 1}}', 'aria-label' => self::LANG.'move_down']),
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

    /** fields typed in as words (one line, several lines, a link) — drawn before the settings table */
    private const TEXT_KINDS = ['text', 'multiline', 'link'];

    /**
     * The form of one block type: one field a line, except the fields declared `row: settings`, which are drawn as
     * one table (AdminSettingsRow) followed by their notes.
     *
     * Order (every block with a table): the fields typed in as words come first, then the table. Everything else
     * — an image cell, an item list, a colour — keeps its side of the table, i.e. of the place where the first table
     * field is declared. Within each group the declaration order holds. The declarations themselves keep their order
     * (it is the key order of the stored data and of a new block's defaults); only the form is ordered here.
     *
     * @param  list<string>  $skip  fields drawn inside an image cell (its address and its place)
     * @return list<array<string, mixed>>
     */
    private function blockForms(string $type, array $skip): array
    {
        $all = $this->blocks->get($type)->fields();
        $lead = [];
        $tail = [];
        $table = [];
        $after = [];
        $drawn = array_filter($all, static fn (array $f, string $n): bool => ! in_array($n, $skip, true) && ($f['hidden'] ?? false) !== true, ARRAY_FILTER_USE_BOTH);
        // the notes under the table and where each is shown: the field is always drawn (dimmed while not in use), but its
        // note keeps the one-field-per-line form's condition, letter for letter — hidden while `hide_when` holds, and
        // while `show_when` does not unless `note_always`
        $notes = array_map(
            fn (array $f): string => $this->fieldConditions($type, $f, $all)[1],
            array_filter($drawn, static fn (array $f): bool => ($f['row'] ?? '') === 'settings' && is_string($f['note'] ?? null)),
        );

        // not drawn: fields inside an image cell, and hidden ones kept in the data only (e.g. the spacer height steps,
        // which the pixel field reads)
        foreach ($drawn as $name => $field) {
            self::refuseUnread($type, (string) $name, $field);
            if (($field['row'] ?? '') !== 'settings') {
                // before the table: everything declared ahead of it, and every text field
                $words = in_array($field['kind'] ?? '', self::TEXT_KINDS, true);
                if ($table === [] || $words) {
                    array_push($lead, ...$this->blockField($type, (string) $name, $field, $all));
                } else {
                    array_push($tail, ...$this->blockField($type, (string) $name, $field, $all));
                }

                continue;
            }
            $table[$name] = $field;
            if (isset($notes[$name])) {
                $after[] = $this->fieldNote($type, (string) $name, $field['note'], $notes[$name], self::anyOther($type, $notes, (string) $name));
            }
            if ($type === 'hero' && $name === 'heading') {
                $after[] = $this->heroHeadingNote();
            }
        }

        return $table === [] ? $lead : [...$lead, $this->settingsRow($type, $table, $all), ...$after, ...$tail];
    }

    /**
     * A form option the place of a field does not read would be lost without a word: it is refused. `hint`, `as` and
     * `off_unless` are for the settings table (only the table has room for them), `off_if` and `off_if_empty` for the
     * section settings, and `note_always` says nothing without a `note`.
     *
     * @param  array<string, mixed>  $field
     */
    private static function refuseUnread(string $type, string $name, array $field): void
    {
        $unread = ['off_if', 'off_if_empty'];
        if (($field['row'] ?? '') !== 'settings') {
            array_push($unread, 'hint', 'as', 'off_unless');
        }
        if (! is_string($field['note'] ?? null)) {
            $unread[] = 'note_always';
        }
        foreach ($unread as $key) {
            if (isset($field[$key])) {
                throw new \RuntimeException("{$key} is not read here: {$type}.{$name}");
            }
        }
    }

    /**
     * One field of a block on a line of its own, with its note.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, array<string, mixed>>  $all
     * @return list<array<string, mixed>>
     */
    private function blockField(string $type, string $name, array $field, array $all): array
    {
        $node = $this->field($type, $name, $field, "blk.props?.{$name}", fn (string $value): string => $this->mapBlock("{...b, props: {...b.props, {$name}: {$value}}}"));
        [$node['if'], $noteIf] = $this->fieldConditions($type, $field, $all);
        $out = [$node];
        if (is_string($field['note'] ?? null)) {
            // a one-line note under the field, shown with it (e.g. how the band colour picks its letter colour)
            $out[] = $this->fieldNote($type, $name, $field['note'], $noteIf);
        }
        if ($type === 'hero' && $name === 'heading') {
            $out[] = $this->heroHeadingNote();
        }

        return $out;
    }

    /**
     * Where a field of the one-field-per-line form is shown, and where its note is — the settings table's notes use the
     * same note condition, so a note that 0.11.0 hid is hidden in the table too.
     *
     * - `hide_when`: an expression on the block that takes the field away (e.g. the height of an upright video)
     * - `show_when` [field, value]: shown only while another field has a given value (e.g. the background colour while
     *   the background is a colour)
     * - the note goes with the field, or (`note_always`) is also shown while `show_when` hides the field
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, array<string, mixed>>  $all
     * @return array{0: string, 1: string} [field condition, note condition]
     */
    private function fieldConditions(string $type, array $field, array $all): array
    {
        $hide = is_string($field['hide_when'] ?? null) ? " && !({$field['hide_when']})" : '';
        $if = "{{blk.type === '{$type}'{$hide}}}";
        $noteIf = $if;
        if (is_array($field['show_when'] ?? null)) {
            [$on, $is] = $field['show_when'];
            $default = (string) ($all[$on]['default'] ?? '');
            $if = "{{blk.type === '{$type}' && (blk.props?.{$on} ?? '{$default}') === '{$is}'{$hide}}}";
            $noteIf = ($field['note_always'] ?? false) === true ? $noteIf : $if;
        }

        return [$if, $noteIf];
    }

    /**
     * When a note under the settings table is not the only one shown: '' = always (another note is always there),
     * null = never (it is the table's only note), otherwise the condition under which some other note is shown.
     *
     * @param  array<string, string>  $notes  field name => the condition its note is shown under
     */
    private static function anyOther(string $type, array $notes, string $name): ?string
    {
        unset($notes[$name]);
        if ($notes === []) {
            return null;
        }
        if (in_array("{{blk.type === '{$type}'}}", $notes, true)) {
            return '';
        }

        return '{{'.implode(' || ', array_map(static fn (string $if): string => '('.substr($if, 2, -2).')', $notes)).'}}';
    }

    /**
     * A note line under a field (or under the settings table). With more than one note shown under one table each starts
     * with its field's name in bold and a colon — which field it is about; alone it has no name. The note's own words do
     * not change.
     *
     * @param  string|null  $named  when the name is shown ({@see anyOther()}); null: no name at all
     * @return array<string, mixed>
     */
    private function fieldNote(string $type, string $name, string $note, string $if, ?string $named = null): array
    {
        $p = ['type' => 'basic', 'name' => 'P', 'if' => $if, 'props' => ['className' => self::C_MUTED, 'data-testid' => "gbuilder-admin-note-{$type}-{$name}"]];
        if ($named === null) {
            return $p + ['text' => self::LANG.$note];
        }
        $when = $named === '' ? [] : ['if' => $named];

        // the colon is a letter of its own (the CSS build takes no quoted `content-[…]` class); bold is 700 — the admin
        // screen's font may come without the 500 and 600 weights, which then look like plain letters
        return $p + ['children' => [
            ['type' => 'basic', 'name' => 'Span'] + $when + ['props' => ['className' => 'gbuilder:font-bold'], 'text' => self::LANG."field.{$type}.{$name}"],
            ['type' => 'basic', 'name' => 'Span'] + $when + ['props' => ['className' => 'gbuilder:me-1'], 'text' => ':'],
            ['type' => 'basic', 'name' => 'Span', 'text' => self::LANG.$note],
        ]];
    }

    /**
     * 0.8.0 display context: outside home the hero title is drawn as h2 (the page title is the h1)
     *
     * @return array<string, mixed>
     */
    private function heroHeadingNote(): array
    {
        return ['type' => 'basic', 'name' => 'P', 'if' => "{{blk.type === 'hero' && ".self::KEY." !== 'home'}}", 'props' => ['className' => self::C_MUTED, 'data-testid' => 'gbuilder-admin-hero-heading-note'], 'text' => self::LANG.'hero_h2_note'];
    }

    // ------------------------------------------------------------------ field → input component

    /**
     * One field declaration → label + input component.
     *
     * @param  array<string, mixed>  $field  field declaration ({@see \Plugins\G7\Builder\Schema\FieldSanitizer} form)
     * @param  string  $valueExpr  current value expression
     * @param  callable(string): string  $update  new value expression → new sections expression
     * @return array<string, mixed>
     */
    private function field(string $scope, string $name, array $field, string $valueExpr, callable $update): array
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
            'int' => [$this->intControl($field, $valueExpr, $update, $testid)],
            'enum' => [$this->select($scope, $name, (array) ($field['values'] ?? []), "{{{$valueExpr} ?? '".(string) ($field['default'] ?? '')."'}}", $update('$event.target.value'), $testid)],
            'bool' => [$this->switchControl("field.{$scope}.{$name}", $valueExpr, $update, $testid)],
            'color' => ($field['required'] ?? false) === true && preg_match('/^#[0-9a-f]{6}$/', (string) ($field['default'] ?? '')) === 1
                ? $this->colorControls($valueExpr, $update, $testid, true, (string) $field['default'])
                : $this->colorControls($valueExpr, $update, $testid),
            'html' => [
                $this->input('Textarea', ['rows' => 8, 'maxLength' => (int) ($field['max'] ?? 20000), 'spellCheck' => 'false'], "{{{$valueExpr} ?? ''}}", $update('$event.target.value'), $testid),
                $this->text('P', self::C_MUTED, self::LANG.'html_hint'),
            ],
            'icon' => [$this->div(self::C_INLINE, $this->iconControls($scope, $valueExpr, $testid, (string) ($field['default'] ?? '')))],
            'boards' => $this->boardControls($valueExpr, $update, $testid),
            'link' => $this->urlControls($valueExpr, $update, $testid),
            // an image address (kind `image`) is only ever drawn inside its image cell: upload box · the block's address field · pick an uploaded image · where the square is cut (AdminImageUploads)
            'upload_image' => $this->imageCell($scope, $name, $field, $testid),
            // a media address and, once the field is left, what the server made of it (AdminMediaKinds)
            'youtube', 'map_code' => $this->mediaControls($kind, $name, $valueExpr, $update, $testid),
            'list' => $this->listControls($scope, $name, $field, $valueExpr, $update, $testid),
            default => throw new \RuntimeException("알 수 없는 칸 종류: {$scope}.{$name} ({$kind})"),
        };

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
     * A whole number: kept within min…max and rounded; an empty input leaves the value as it is.
     * `fallback`: what to show while the value is not saved yet (e.g. the spacer step read as pixels)
     *
     * @param  array<string, mixed>  $field
     * @param  callable(string): string  $update
     * @return array<string, mixed>
     */
    private function intControl(array $field, string $valueExpr, callable $update, string $testid): array
    {
        $min = (int) ($field['min'] ?? 0);
        $max = (int) ($field['max'] ?? 0);

        return $this->input('Input', ['type' => 'number', 'min' => $min, 'max' => $max, 'step' => 1], "{{String({$valueExpr} ?? ".($field['fallback'] ?? "''").')}}', $update("(\$event.target.value === '' ? {$valueExpr} : Math.max({$min}, Math.min({$max}, Math.round(Number(\$event.target.value) || 0))))"), $testid);
    }

    /**
     * A yes/no switch named by its field name. (The admin template's switch does not write `data-testid` into the page: it
     * marks the node in the layout file, for the tests; on the screen look for the name.)
     *
     * @param  string  $nameKey  language key of the name, under `admin.`
     * @param  callable(string): string  $update
     * @return array<string, mixed>
     */
    private function switchControl(string $nameKey, string $valueExpr, callable $update, string $testid): array
    {
        return [
            'type' => 'composite',
            'name' => 'Toggle',
            'props' => ['checked' => "{{{$valueExpr} === true}}", 'size' => 'sm', 'ariaLabel' => self::LANG.$nameKey, 'data-testid' => $testid],
            'actions' => [$this->edit($update('$event.target.checked === true'), [], 'change')],
        ];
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

    // ------------------------------------------------------------------ state expressions

    /** Place of the open section tab (a layout computed value; -1 is the section layout tab, where no section form is drawn) */
    private function sel(): string
    {
        return self::TAB;
    }

    /** The chosen section */
    private function sect(): string
    {
        return '('.self::S.'['.$this->sel().'] ?? {})';
    }

    /** A sections expression with only the chosen section changed; in the body x is the chosen section. */
    private function mapSection(string $body): string
    {
        return self::S.'.map((x, i) => i === '.$this->sel().' ? ('.$body.') : x)';
    }

    /** A sections expression with only column ci of the chosen section changed; in the body c is that column. */
    private function mapColumn(string $body): string
    {
        return $this->mapSection('{...x, columns: x.columns.map((c, k) => k === ci ? ('.$body.') : c)}');
    }

    /** A sections expression with only block bi of column ci of the chosen section changed; in the body b is that block. */
    private function mapBlock(string $body): string
    {
        return $this->mapColumn('{...c, blocks: c.blocks.map((b, j) => j === bi ? ('.$body.') : b)}');
    }

    /**
     * A setState action that changes sections (and turns on the edit marker dirty).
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
                    // a note about an emptied address: open that block and go to the field (AdminBlockOpen)
                    ...$this->noteJump(),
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
     * Confirmation dialog (publish, discard, restore) — an engine dialog, not the browser confirm.
     *
     * @param  array<string, mixed>  $parentState  values written to the parent `_local` on success
     * @param  array<string, mixed>|null  $body  request body (applying a preset — `preset`)
     * @param  array<string, mixed>|null  $extra  node placed above the question (the chosen preset's name)
     * @param  list<string>  $refetch  extra data sources to refetch on success, after draft and history (publish: bundle list)
     * @param  string|null  $confirmText  translation key (with `|param={{…}}`) under `modal.` replacing `{$key}_confirm`
     * @param  list<array<string, mixed>>|null  $onError  actions on failure (default: close the dialog, error toast)
     * @param  bool  $page  the request changes this page's draft, published layout or history: refetch them on success
     * @return array<string, mixed>
     */
    private function confirmModal(string $id, string $key, string $method, string $target, string $message, string $confirmClass, array $parentState, ?array $body = null, ?array $extra = null, array $refetch = [], ?string $confirmText = null, array $after = [], ?array $onError = null, bool $page = true): array
    {
        $onSuccess = [
            ['handler' => 'setState', 'params' => ['target' => '$parent._local'] + $parentState],
            ['handler' => 'closeModal', 'target' => $id],
            ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.'.$message]],
        ];

        foreach ([...($page ? ['pageDraft', 'pageHistory'] : []), ...$refetch] as $source) {
            $onSuccess[] = ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => $source]];
        }

        // e.g. switch to draft edit after a write that lands in the draft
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

    // ------------------------------------------------------------------ node helpers

    /**
     * @param  array<string, array<string, mixed>>  $fields
     */
    private function defaultsLiteral(array $fields): string
    {
        $parts = [];

        foreach ($fields as $name => $field) {
            // a hidden optional field only carries older data: a new block does not get it
            if (($field['hidden'] ?? false) === true && ($field['optional'] ?? false) === true) {
                continue;
            }
            if (($field['kind'] ?? '') === 'boards' && is_string($field['default_slug'] ?? null)) {
                // a new block's default board (the ticker's notice) gets that slug's id from the board list at once (none → an empty choice, as in home-widgets)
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
