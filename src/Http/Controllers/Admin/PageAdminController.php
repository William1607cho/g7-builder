<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Support\HistoryPresenter;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PresetApplier;
use Plugins\G7\Builder\Support\PreviewGate;
use Plugins\G7\Builder\Support\RenameGuard;
use Plugins\G7\Builder\Support\SaveAnswer;

/**
 * Builder admin API — the permission is decided by the route middleware (`auth:sanctum` +
 * `permission:admin,g7-builder.pages.manage`).
 *
 * GET    /api/plugins/g7-builder/admin/pages/{page}/draft                       draft (else a copy of the published layout, not saved)
 * PUT    /api/plugins/g7-builder/admin/pages/{page}/draft                       save the draft (body `config`)
 * DELETE /api/plugins/g7-builder/admin/pages/{page}/draft                       discard the draft
 * POST   /api/plugins/g7-builder/admin/pages/{page}/draft/copy                  copy the published layout to the draft
 * PUT    /api/plugins/g7-builder/admin/pages/{page}/published                   save straight into the published layout (body `config`)
 * POST   /api/plugins/g7-builder/admin/pages/{page}/publish                     publish the saved draft
 * GET    /api/plugins/g7-builder/admin/pages/{page}/history                     history list (time, editor id, revision)
 * POST   /api/plugins/g7-builder/admin/pages/{page}/history/{historyId}/restore history → draft
 * GET    /api/plugins/g7-builder/admin/boards                                   board chip list
 * POST   /api/plugins/g7-builder/admin/pages/{page}/preset                      apply a preset to the draft (body `preset` — the layout before is backed up)
 *
 * `{page}` is `home` or `embed-<name>`. A template key is handled only while that template exists ({@see PageAccess}) —
 * else 404 `bundle_not_found`.
 */
class PageAdminController extends AdminBaseController
{
    use AdminAnswers;

    public function __construct(private readonly PageEditor $editor, private readonly PageAccess $access)
    {
        parent::__construct();
    }

    /**
     * The edit view data for the edit mode in `?mode=` (direct → published layout, draft → draft; anything else → default).
     */
    public function showDraft(Request $request, string $page): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        return ResponseHelper::success('common.success', $this->editor->editing($page, $request->query('mode')));
    }

    /** Direct edit: save straight into the published layout (same checks as saving a draft) */
    public function saveDirect(Request $request, string $page): JsonResponse
    {
        $refused = $this->refuseWrite($request, $page);

        if ($refused !== null) {
            return $refused;
        }

        return $this->write('page direct save failed', function () use ($request, $page): JsonResponse {
            $places = [];
            $result = $this->editor->saveDirect($page, $request->input('config'), $this->userId($request), $places);

            if (! $result['ok']) {
                return ResponseHelper::validationError(['config' => $result['errors']], 'messages.invalid', domain: self::DOMAIN);
            }

            return ResponseHelper::success('messages.direct_saved', SaveAnswer::direct($result, $places), domain: self::DOMAIN);
        });
    }

    /** Draft edit: "copy the template layout to the draft" */
    public function copyToDraft(Request $request, string $page): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        return $this->write('page copy to draft failed', function () use ($request, $page): JsonResponse {
            $result = $this->editor->copyToDraft($page, $this->userId($request));

            return $result['ok']
                ? ResponseHelper::success('messages.copied_to_draft', ['revision' => $result['revision']], domain: self::DOMAIN)
                : ResponseHelper::error('messages.'.$result['error'], 422, domain: self::DOMAIN);
        });
    }

    public function saveDraft(Request $request, string $page): JsonResponse
    {
        $refused = $this->refuseWrite($request, $page);

        if ($refused !== null) {
            return $refused;
        }

        return $this->write('page draft save failed', function () use ($request, $page): JsonResponse {
            $places = [];
            $result = $this->editor->saveDraft($page, $request->input('config'), $this->userId($request), self::intInput($request->input('base_revision'), 0), $places);

            if (! $result['ok']) {
                return ResponseHelper::validationError(['config' => $result['errors']], 'messages.invalid', domain: self::DOMAIN);
            }

            return ResponseHelper::success('messages.draft_saved', SaveAnswer::draft($result, $places), domain: self::DOMAIN);
        });
    }

    public function discardDraft(string $page): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        return $this->write('page draft discard failed', fn (): JsonResponse => ResponseHelper::success('messages.draft_discarded', ['deleted' => $this->editor->discardDraft($page)], domain: self::DOMAIN));
    }

    public function publish(Request $request, string $page): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        return $this->write('page publish failed', function () use ($request, $page): JsonResponse {
            $result = $this->editor->publish($page, $this->userId($request), self::intInput($request->input('expected_revision'), 0));

            return $result['ok']
                ? ResponseHelper::success('messages.published', ['revision' => $result['revision']], domain: self::DOMAIN)
                : ResponseHelper::error('messages.'.$result['error'], $result['error'] === 'stale_changed' ? 409 : 422, domain: self::DOMAIN);
        });
    }

    /**
     * History list — with the editor's display name and times in the site time zone ({@see HistoryPresenter}).
     */
    public function history(string $page, HistoryPresenter $presenter): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        return ResponseHelper::success('common.success', $presenter->present($this->editor->history($page)));
    }

    public function restore(Request $request, string $page, int $historyId): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        return $this->write('page history restore failed', function () use ($request, $page, $historyId): JsonResponse {
            $result = $this->editor->restoreToDraft($page, $historyId, $this->userId($request));

            return $result['ok']
                ? ResponseHelper::success('messages.restored', ['revision' => $result['revision']], domain: self::DOMAIN)
                : ResponseHelper::error('messages.'.$result['error'], $result['error'] === 'history_not_found' ? 404 : 422, domain: self::DOMAIN);
        });
    }

    /**
     * Preset "apply to draft" — backs the current layout (draft, else published) up in the history and writes the preset
     * into the draft (one transaction). The published layout is not changed. An id off the allow list is 422 and the input
     * is not echoed back.
     */
    public function applyPreset(Request $request, string $page, PresetApplier $applier): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        return $this->write('page preset apply failed', function () use ($request, $page, $applier): JsonResponse {
            // the raw JSON body before trimming (TrimStrings) — the same allow list check as the public preview (blanks refused)
            $result = $applier->apply($page, PreviewGate::rawJson((string) $request->getContent(), 'preset'), $this->userId($request));

            return $result['ok']
                ? ResponseHelper::success('messages.preset_applied', ['preset' => $result['preset'], 'backed_up' => $result['backup_id'] !== null], domain: self::DOMAIN)
                : ResponseHelper::validationError(['preset' => ['invalid']], 'messages.invalid_preset', domain: self::DOMAIN);
        });
    }

    /**
     * Board chip list — id, slug and name of the active boards the caller (a builder manager) may read; the core's decision.
     */
    public function boards(BoardSource $source): JsonResponse
    {
        return ResponseHelper::success('common.success', $source->readableBoards(Audience::caller()));
    }

    /**
     * Layout writes (draft save, direct save): unknown key 404, body over 1 MiB, renaming a template — same rules for both.
     */
    private function refuseWrite(Request $request, string $page): ?JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        if (strlen((string) $request->getContent()) > PageEditor::MAX_BYTES) {
            return ResponseHelper::validationError(['config' => ['too_large']], 'messages.too_large', domain: self::DOMAIN);
        }

        // a template cannot be saved under another name (no way in to rename) — a key or name in the body other than the address is refused
        if (PageKeys::isEmbed($page) && RenameGuard::attempted($request->all(), $page)) {
            return ResponseHelper::validationError(['page' => ['rename_not_allowed']], 'messages.rename_not_allowed', domain: self::DOMAIN);
        }

        return null;
    }

    /** A key of the wrong shape or a template that does not exist — the same 404 (which one is not told) */
    private function unknownPage(): JsonResponse
    {
        return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
    }
}
