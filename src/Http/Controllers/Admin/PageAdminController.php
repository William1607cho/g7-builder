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
use Plugins\G7\Builder\Support\RenameGuard;
use Plugins\G7\Builder\Support\PresetApplier;
use Plugins\G7\Builder\Support\PreviewGate;

/**
 * 빌더 관리자 API — 권한은 라우트 미들웨어(`auth:sanctum` + `permission:admin,g7-builder.pages.manage`)가 판정한다.
 *
 * GET    /api/plugins/g7-builder/admin/pages/{page}/draft                       초안(없으면 게시본 사본, 저장 안 함)
 * PUT    /api/plugins/g7-builder/admin/pages/{page}/draft                       초안 저장(본문 `config`)
 * DELETE /api/plugins/g7-builder/admin/pages/{page}/draft                       초안 버리기
 * POST   /api/plugins/g7-builder/admin/pages/{page}/publish                     저장된 초안 게시
 * GET    /api/plugins/g7-builder/admin/pages/{page}/history                     이력 목록(시각·수정자 id·판 번호)
 * POST   /api/plugins/g7-builder/admin/pages/{page}/history/{historyId}/restore 이력 → 초안
 * GET    /api/plugins/g7-builder/admin/boards                                   게시판 선택 칩 목록(1c)
 * POST   /api/plugins/g7-builder/admin/pages/{page}/preset                      프리셋을 초안에 적용(본문 `preset`, 1d-2 — 적용 전 자동 백업)
 *
 * `{page}` 는 `home` 또는 `embed-<이름>`. 묶음 키는 그 묶음이 있을 때만 다룬다({@see PageAccess}) — 없으면 404 `bundle_not_found`.
 */
class PageAdminController extends AdminBaseController
{
    private const DOMAIN = 'g7-builder';

    public function __construct(private readonly PageEditor $editor, private readonly PageAccess $access)
    {
        parent::__construct();
    }

    /**
     * 0.8.0: the edit view data for the edit mode in `?mode=` (direct → published layout, draft → draft; anything else → default).
     */
    public function showDraft(Request $request, string $page): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        return ResponseHelper::success('common.success', $this->editor->editing($page, $request->query('mode')));
    }

    /** 0.8.0 direct edit: save straight into the published layout (same checks as saving a draft) */
    public function saveDirect(Request $request, string $page): JsonResponse
    {
        $refused = $this->refuseWrite($request, $page);

        if ($refused !== null) {
            return $refused;
        }

        $result = $this->editor->saveDirect($page, $request->input('config'), $this->userId($request));

        if (! $result['ok']) {
            return ResponseHelper::validationError(['config' => $result['errors']], 'messages.invalid', domain: self::DOMAIN);
        }

        return ResponseHelper::success('messages.direct_saved', ['revision' => $result['revision'], 'config' => $result['config'], 'notes' => $result['notes']], domain: self::DOMAIN);
    }

    /** 0.8.0 draft edit: "copy the template layout to the draft" */
    public function copyToDraft(Request $request, string $page): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        $result = $this->editor->copyToDraft($page, $this->userId($request));

        if (! $result['ok']) {
            return ResponseHelper::error('messages.'.$result['error'], 422, domain: self::DOMAIN);
        }

        return ResponseHelper::success('messages.copied_to_draft', ['revision' => $result['revision']], domain: self::DOMAIN);
    }

    public function saveDraft(Request $request, string $page): JsonResponse
    {
        $refused = $this->refuseWrite($request, $page);

        if ($refused !== null) {
            return $refused;
        }

        $result = $this->editor->saveDraft($page, $request->input('config'), $this->userId($request), $this->revisionInput($request, 'base_revision'));

        if (! $result['ok']) {
            return ResponseHelper::validationError(['config' => $result['errors']], 'messages.invalid', domain: self::DOMAIN);
        }

        return ResponseHelper::success('messages.draft_saved', [
            'config' => $result['config'],
            'notes' => $result['notes'],
        ], domain: self::DOMAIN);
    }

    public function discardDraft(string $page): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        return ResponseHelper::success('messages.draft_discarded', ['deleted' => $this->editor->discardDraft($page)], domain: self::DOMAIN);
    }

    public function publish(Request $request, string $page): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        $result = $this->editor->publish($page, $this->userId($request), $this->revisionInput($request, 'expected_revision'));

        if (! $result['ok']) {
            return ResponseHelper::error('messages.'.$result['error'], $result['error'] === 'stale_changed' ? 409 : 422, domain: self::DOMAIN);
        }

        return ResponseHelper::success('messages.published', ['revision' => $result['revision']], domain: self::DOMAIN);
    }

    /**
     * 이력 목록 — 수정자 표시 이름·사이트 시간대 시각을 붙인다(1c, {@see HistoryPresenter}).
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

        $result = $this->editor->restoreToDraft($page, $historyId, $this->userId($request));

        if (! $result['ok']) {
            return ResponseHelper::error('messages.'.$result['error'], $result['error'] === 'history_not_found' ? 404 : 422, domain: self::DOMAIN);
        }

        return ResponseHelper::success('messages.restored', ['revision' => $result['revision']], domain: self::DOMAIN);
    }

    /**
     * 프리셋 「초안에 적용」(1d-2, 명령서 4-6) — 현재 구성(초안 → 게시본 순)을 이력에 백업하고 프리셋을 초안에 쓴다(한 트랜잭션).
     * 게시본은 바꾸지 않는다. 허용 목록 밖 id 는 422 이고 입력값을 되돌려 쓰지 않는다.
     */
    public function applyPreset(Request $request, string $page, PresetApplier $applier): JsonResponse
    {
        if (! $this->access->known($page)) {
            return $this->unknownPage();
        }

        // 다듬기(TrimStrings) 전 원문 JSON 본문 — 공개 미리보기와 같은 허용 목록 검증(앞뒤 공백 거부)
        $result = $applier->apply($page, PreviewGate::rawJson((string) $request->getContent(), 'preset'), $this->userId($request));

        if (! $result['ok']) {
            return ResponseHelper::validationError(['preset' => ['invalid']], 'messages.invalid_preset', domain: self::DOMAIN);
        }

        return ResponseHelper::success('messages.preset_applied', [
            'preset' => $result['preset'],
            'backed_up' => $result['backup_id'] !== null,
        ], domain: self::DOMAIN);
    }

    /**
     * 게시판 선택 칩 목록(1c) — 호출자(빌더 권한 관리자)가 볼 수 있는 활성 게시판 id·slug·이름. 코어 판정 그대로.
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

        // 묶음은 다른 이름으로 저장할 수 없다(이름 변경 입구 없음) — 본문에 주소와 다른 키·이름이 있으면 거부
        if (PageKeys::isEmbed($page) && RenameGuard::attempted($request->all(), $page)) {
            return ResponseHelper::validationError(['page' => ['rename_not_allowed']], 'messages.rename_not_allowed', domain: self::DOMAIN);
        }

        return null;
    }

    /** 형식이 틀린 키·없는 묶음 — 같은 404(어느 쪽인지 가르지 않는다) */
    private function unknownPage(): JsonResponse
    {
        return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
    }

    /** A revision number from the body: an integer 0–999999999 (or its digits as a string); anything else is null */
    private function revisionInput(Request $request, string $field): ?int
    {
        $value = $request->input($field);

        if (is_int($value)) {
            return $value >= 0 && $value <= 999999999 ? $value : null;
        }

        $digits = is_string($value) && $value !== '' && strlen($value) <= 9 && ctype_digit($value) && ($value === '0' || $value[0] !== '0');

        return $digits ? (int) $value : null;
    }

    private function userId(Request $request): ?int
    {
        $id = $request->user()?->id;

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }
}
