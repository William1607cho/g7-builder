<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Schema\SchemaMigrator;

/**
 * 0.8.0: edit mode — "direct edit" (save straight into the published layout) / "draft edit" (save the draft,
 * publish later), carried in the address as `&mode=direct|draft`.
 *
 * The address value is user input. It is read in two places only: the layout `computed.gbMode` and the edit data
 * source parameter — both with the string-comparison shape check {@see MODE_SHAPE}. Anything else is the default:
 * draft edit when a saved draft exists, direct edit otherwise (the server applies the same rule, `EditMode`).
 * Switching mode is blocked while there are unsaved edits (same rule as "Builder home"), with a one-line notice.
 */
trait AdminEditMode
{
    public const MODE_SHAPE = "(typeof query?.mode === 'string' && (query.mode === 'direct' || query.mode === 'draft'))";

    public const MODE_COMPUTED = '('.self::MODE_SHAPE." ? query.mode : (pageDraft?.data?.has_draft === true ? 'draft' : 'direct'))";

    /** pageDraft parameter: the checked value, or '' (the server then applies the default) */
    public const MODE_PARAM = '('.self::MODE_SHAPE." ? query.mode : '')";

    /** The edit mode everywhere else in the layout */
    public const MODE = "(_computed?.gbMode ?? 'draft')";

    /** Address tab value of the open tab, from the checked computed value */
    public const TAB_VALUE = "{{(_computed?.gbTab ?? -1) === -1 ? 'layout' : String((_computed?.gbTab ?? -1) + 1)}}";

    /** Draft save: the revision the edited layout is based on (draft shown → its base; else published; unknown → null) */
    public const BASE_SHOWN = '(pageDraft?.data ? (pageDraft.data.has_draft === true ? (pageDraft.data.base_revision ?? 0) : (pageDraft.data.published_revision ?? 0)) : null)';

    /** Where a preset / restore dialog was opened: 'list', or the edit mode ('direct' | 'draft') — remembered at the click */
    public const WHERE = '{{'.self::EDITING.' ? '.self::MODE." : 'list'}}";

    /** Segmented control: pressed state through aria-pressed (static class string); dark pressed = white on blue-700 (contrast ≥ 4.5) */
    private const C_MODE_BTN = 'gbuilder:inline-flex gbuilder:items-center gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-3 gbuilder:py-1 gbuilder:text-sm gbuilder:text-gray-700 gbuilder:hover:bg-gray-100 gbuilder:disabled:opacity-50 gbuilder:aria-pressed:border-blue-600 gbuilder:aria-pressed:bg-blue-600 gbuilder:aria-pressed:font-medium gbuilder:aria-pressed:text-white gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-200 gbuilder:dark:hover:bg-gray-700 gbuilder:dark:aria-pressed:border-blue-400 gbuilder:dark:aria-pressed:bg-blue-700 gbuilder:dark:aria-pressed:text-white';

    /**
     * @return array<string, mixed>
     */
    private function modeSwitch(): array
    {
        $buttons = [];

        foreach (['direct', 'draft'] as $mode) {
            $buttons[] = $this->button(self::C_MODE_BTN, self::LANG.'mode_'.$mode, [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    // the open tab comes from the checked computed value (never the raw address); its section id is
                    // cleared because the other mode loads another layout — an out-of-range tab is fixed by the tab fix node
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => null, 'dirty' => false, 'saveErrors' => null, 'saveNotes' => [], 'showMore' => false, 'gbTabSec' => '']],
                    $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => self::TAB_VALUE, 'mode' => $mode], 'pageDraft'),
                ],
            ]], [
                'aria-pressed' => '{{'.self::MODE." === '{$mode}'}}",
                'disabled' => '{{_local.dirty === true}}',
                'data-testid' => 'gbuilder-admin-mode-'.$mode,
            ]);
        }

        return $this->div(self::C_INLINE, [
            $this->text('Span', self::C_MUTED, self::LANG.'mode_label'),
            ...$buttons,
            ['type' => 'basic', 'name' => 'Span', 'if' => '{{_local.dirty === true}}', 'props' => ['className' => self::C_WARN, 'data-testid' => 'gbuilder-admin-mode-locked'], 'text' => self::LANG.'mode_locked'],
        ], ['role' => 'group', 'aria-label' => self::LANG.'mode_label', 'data-testid' => 'gbuilder-admin-mode']);
    }

    /**
     * 0.9.0 banner above the edit header: which edit mode is on and what "Save" does in it (blue = direct, amber = draft;
     * white-ish text on the dark background). Both lines share one grid cell and the one not in use only turns invisible,
     * so the banner keeps one height in both modes — switching mode never moves the form.
     */
    private const C_MODE_NOW = 'gbuilder:grid gbuilder:rounded-md gbuilder:border gbuilder:border-l-4 gbuilder:px-3 gbuilder:py-2 gbuilder:text-sm gbuilder:font-medium gbuilder:border-blue-600 gbuilder:bg-blue-50 gbuilder:text-blue-900 gbuilder:data-[mode=draft]:border-amber-600 gbuilder:data-[mode=draft]:bg-amber-50 gbuilder:data-[mode=draft]:text-amber-900 gbuilder:dark:border-blue-400 gbuilder:dark:bg-gray-900 gbuilder:dark:text-blue-200 gbuilder:dark:data-[mode=draft]:border-amber-400 gbuilder:dark:data-[mode=draft]:text-amber-200';

    private const C_MODE_NOW_LINE = 'gbuilder:m-0 gbuilder:[grid-area:1/1] gbuilder:data-[off=true]:invisible';

    /**
     * @return array<string, mixed>
     */
    private function modeBanner(): array
    {
        $lines = [];

        foreach (['direct', 'draft'] as $mode) {
            $lines[] = ['type' => 'basic', 'name' => 'P', 'props' => [
                'className' => self::C_MODE_NOW_LINE,
                'data-off' => '{{'.self::MODE." !== '{$mode}'}}",
                'data-testid' => 'gbuilder-admin-mode-now-'.$mode,
            ], 'text' => self::LANG.'mode_now_'.$mode];
        }

        return $this->div(self::C_MODE_NOW, $lines, ['role' => 'note', 'data-mode' => '{{'.self::MODE.'}}', 'data-testid' => 'gbuilder-admin-mode-now']);
    }

    /**
     * Draft edit: "copy the template layout to the draft" — dialog when a draft would be overwritten, else direct.
     *
     * @return list<array<string, mixed>>
     */
    private function copyButtons(): array
    {
        $disabled = '{{pageDraft?.data?.has_published !== true || _local.dirty === true}}';
        $draft = self::MODE." === 'draft'";

        $over = $this->button(self::C_BTN.' gbuilder:whitespace-nowrap', self::LANG.'copy_to_draft', [['type' => 'click', 'handler' => 'openModal', 'target' => 'gbuilder_copy_modal']], [
            'disabled' => $disabled,
            'data-testid' => 'gbuilder-admin-copy-draft',
        ]);
        $over = ['type' => 'basic', 'name' => 'Button', 'if' => "{{{$draft} && pageDraft?.data?.has_draft === true}}"] + $over;

        $plain = $this->button(self::C_BTN.' gbuilder:whitespace-nowrap', self::LANG.'copy_to_draft', [[
            'type' => 'click',
            'handler' => 'apiCall',
            'auth_required' => true,
            'target' => self::API.'/draft/copy',
            'params' => ['method' => 'POST'],
            'onSuccess' => [['handler' => 'sequence', 'actions' => [
                ['handler' => 'setState', 'params' => ['target' => 'local', 'sections' => null, 'dirty' => false, 'saveErrors' => null]],
                ['handler' => 'toast', 'params' => ['type' => 'success', 'message' => self::LANG.'messages.copied_to_draft']],
                ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'pageDraft']],
                ['handler' => 'refetchDataSource', 'params' => ['dataSourceId' => 'bundles']],
            ]]],
            'onError' => [['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']]],
        ]], [
            'disabled' => $disabled,
            'data-testid' => 'gbuilder-admin-copy-draft-new',
        ]);

        return [['type' => 'basic', 'name' => 'Button', 'if' => "{{{$draft} && pageDraft?.data?.has_draft !== true}}"] + $plain, $over];
    }

    /**
     * Direct edit with a saved draft: the direct edits do not go into that draft.
     *
     * @return array<string, mixed>
     */
    private function directNotice(): array
    {
        return [
            'type' => 'basic',
            'name' => 'P',
            'if' => '{{'.self::MODE." === 'direct' && pageDraft?.data?.has_draft === true}}",
            'props' => ['className' => self::C_WARN, 'role' => 'note', 'data-testid' => 'gbuilder-admin-direct-has-draft'],
            'text' => self::LANG.'direct_has_draft',
        ];
    }

    /**
     * Publish dialog extras: home widgets notice and, when the published layout moved since the draft was based on it,
     * "the direct edits in between are lost" (server `stale`).
     *
     * @return array<string, mixed>
     */
    private function publishExtra(): array
    {
        return $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-2', [
            $this->homeWidgetsNotice('gbuilder-admin-publish-hw-notice'),
            ['type' => 'basic', 'name' => 'P', 'if' => '{{pageDraft?.data?.stale === true}}', 'props' => ['className' => self::C_WARN, 'role' => 'note', 'data-testid' => 'gbuilder-admin-publish-stale'], 'text' => self::LANG.'modal.publish_stale'],
        ]);
    }

    /**
     * Direct save dialog: PUT the edited sections into the published layout.
     *
     * @return array<string, mixed>
     */
    private function directModal(): array
    {
        // a note about an emptied address opens that block and goes to the field once the dialog closed (AdminBlockOpen)
        [$openState, $jump] = $this->noteJumpFromDialog();

        return $this->confirmModal('gbuilder_direct_modal', 'direct', 'PUT', self::API.'/published', 'direct_saved', self::C_BTN_PRIMARY,
            // the saved layout fills the edit state at once (like "Save draft") — the open tab stays in range; notes too
            ['sections' => '{{result.data?.config?.sections ?? null}}', 'dirty' => false, 'saveErrors' => null, 'saveNotes' => '{{result.data?.notes ?? []}}'] + $openState,
            ['config' => ['_meta' => ['version' => SchemaMigrator::CURRENT], 'sections' => '{{'.self::PARENT_S.'}}', 'options' => '{{'.self::PARENT_OPTS.'}}']],
            $this->homeWidgetsNotice('gbuilder-admin-direct-hw-notice'), ['bundles'], 'direct_named|name={{'.self::NAME.'}}', $jump,
            // server checks failing (e.g. full width outside home): the same error list as "Save draft", then close
            [
                ['handler' => 'setState', 'params' => ['target' => '$parent._local', 'saveErrors' => '{{error.errors?.config ?? [error.message]}}']],
                ['handler' => 'closeModal', 'target' => 'gbuilder_direct_modal'],
                ['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']],
            ]);
    }

    /**
     * Publish refused because the published layout moved since the dialog was shown (409): keep the dialog open and
     * reload the edit data — the "direct edits in between are lost" line appears; pressing confirm again publishes.
     * Other errors: close, error toast.
     *
     * @return list<array<string, mixed>>
     */
    private function publishErrors(): array
    {
        return [
            ['handler' => 'refetchDataSource', 'if' => '{{error.status === 409}}', 'params' => ['dataSourceId' => 'pageDraft']],
            ['handler' => 'closeModal', 'if' => '{{error.status !== 409}}', 'target' => 'gbuilder_publish_modal'],
            ['handler' => 'toast', 'params' => ['type' => 'error', 'message' => '{{error.message}}']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function copyModal(): array
    {
        return $this->confirmModal('gbuilder_copy_modal', 'copy', 'POST', self::API.'/draft/copy', 'copied_to_draft', self::C_BTN_PRIMARY,
            ['sections' => null, 'dirty' => false, 'saveErrors' => null], null, null, ['bundles']);
    }

    /**
     * History row kind markers (one shows per row). Backups use the amber badge, publish rows a gray one.
     *
     * @return list<array<string, mixed>>
     */
    private function historyKinds(): array
    {
        $out = [];

        foreach (['publish', 'direct_backup', 'preset_backup', 'import_backup'] as $kind) {
            $out[] = $this->text('Span', $kind === 'publish' ? self::C_PILL_GRAY : self::C_BADGE, self::LANG.'history_kind.'.$kind, "{{h.kind === '{$kind}'}}");
        }

        return $out;
    }

    /**
     * After a write that lands in the draft (preset, restore): switch to draft edit (same template, layout tab) only
     * when the dialog was opened in direct edit. From the list the screen stays on the list (the pill changes);
     * in draft edit the open tab stays.
     *
     * @param  string  $global  the global set when the dialog opened (`gbuilderPreset` | `gbuilderRestore`, with `where`)
     * @return array<string, mixed>
     */
    private function toDraftMode(string $global): array
    {
        return ['if' => "{{_global.{$global}?.where === 'direct'}}"]
            + $this->go(['template' => '{{'.self::KEY.'}}', 'view' => 'edit', 'tab' => 'layout', 'mode' => 'draft'], 'pageDraft');
    }
}
