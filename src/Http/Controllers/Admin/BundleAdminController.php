<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Support\BundleDeleter;
use Plugins\G7\Builder\Support\BundleLabel;
use Plugins\G7\Builder\Support\HistoryPresenter;
use Plugins\G7\Builder\Support\LayoutSketch;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PageLinks;
use Plugins\G7\Builder\Support\PreviewGate;
use Plugins\G7\Builder\Support\RenameGuard;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\Support\TemplateStatus;
use Plugins\G7\Builder\View\PageCache;
use Throwable;

/**
 * 블록 묶음 관리자 API — 권한은 라우트 미들웨어(`auth:sanctum` + `permission:admin,g7-builder.pages.manage`)가 판정한다.
 *
 * GET    /api/plugins/g7-builder/admin/bundles          목록(홈 맨 위 + 묶음 — 이름·표시 이름·게시 여부·마지막 게시 시각·코드)
 * POST   /api/plugins/g7-builder/admin/bundles          만들기(본문 `name`·`label`) — 형식·중복·상한 서버 검사
 * PATCH  /api/plugins/g7-builder/admin/bundles/{page}   표시 이름 바꾸기(본문 `label`) — 이름(키)은 바꾸지 않는다
 * DELETE /api/plugins/g7-builder/admin/bundles/{page}   지우기 — 그 묶음의 초안·게시본·이력을 함께
 *
 * 홈은 바꾸기·지우기 입구가 없다(라우트 제약이 묶음 키만 받는다 — 홈 표시 이름은 관리자 언어 파일의 고정 문구).
 */
class BundleAdminController extends AdminBaseController
{
    private const DOMAIN = 'g7-builder';

    public function __construct(private readonly BundleStore $bundles)
    {
        parent::__construct();
    }

    public function index(HistoryPresenter $presenter, PageEditor $editor, PageRepository $store): JsonResponse
    {
        $out = [];
        $homeLabel = (string) __('g7-builder::messages.home_label');

        foreach ($this->bundles->all() as $entry) {
            // 0.8.0: status wording needs to know whether a saved draft differs from the published layout
            // 0.8.0 step 3: light check per template (base revision, stored strings — no sanitizing)
            $entry = TemplateStatus::decorate($entry, $editor->listStatus($entry['key']), $homeLabel);
            // layout sketch of what visitors see (the published layout, else the draft; none: an empty frame)
            $pair = $store->pair($entry['key']);
            $stored = $pair['published']['config'] ?? $pair['draft']['config'] ?? null;
            $entry['sketch'] = LayoutSketch::of(is_string($stored) ? json_decode($stored, true) : null);
            $out[] = ['code' => PageKeys::code($entry['key'])] + ['published_at' => $presenter->siteTime($entry['published_at'])] + $entry;
        }

        return ResponseHelper::success('common.success', $out);
    }

    public function store(Request $request, PageCache $cache): JsonResponse
    {
        // 다듬기(TrimStrings) 전 원문 JSON 본문 — 앞뒤 공백도 바꿔 주지 않고 거부한다
        $name = PreviewGate::rawJson((string) $request->getContent(), 'name');

        if (! PageKeys::isValidName($name)) {
            return ResponseHelper::validationError(['name' => ['invalid']], 'messages.invalid_name', domain: self::DOMAIN);
        }

        $label = BundleLabel::clean($request->input('label'));

        if ($label === null) {
            return ResponseHelper::validationError(['label' => ['invalid']], 'messages.invalid_label', domain: self::DOMAIN);
        }

        $key = (string) PageKeys::embedKey($name);

        try {
            $result = $this->bundles->create($key, $label, $this->userId($request));
        } catch (Throwable $e) {
            return $this->writeFailed('bundle create failed', $e);
        }

        try {
            // 같은 이름을 지웠다 다시 만들 때 옛 화면 포인터가 남지 않게(판 번호가 1부터 다시 쓰인다) — 실패해도 만들기는 성공
            $cache->forget($key);
        } catch (Throwable $e) {
            SafeLog::warning('bundle cache cleanup failed', $e);
        }

        return match ($result) {
            'created' => ResponseHelper::success('messages.bundle_created', ['key' => $key, 'name' => $name, 'label' => $label, 'code' => PageKeys::code($key)], domain: self::DOMAIN),
            'exists' => ResponseHelper::validationError(['name' => ['exists']], 'messages.bundle_exists', domain: self::DOMAIN),
            'limit' => ResponseHelper::validationError(['name' => ['limit']], 'messages.bundle_limit', domain: self::DOMAIN),
            default => ResponseHelper::validationError(['name' => ['invalid']], 'messages.invalid_name', domain: self::DOMAIN),
        };
    }

    public function updateLabel(Request $request, string $page): JsonResponse
    {
        if (! PageKeys::isEmbed($page) || ! $this->bundles->exists($page)) {
            return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
        }

        if (RenameGuard::attempted($request->all(), $page)) {
            return ResponseHelper::validationError(['page' => ['rename_not_allowed']], 'messages.rename_not_allowed', domain: self::DOMAIN);
        }

        $label = BundleLabel::clean($request->input('label'));

        if ($label === null) {
            return ResponseHelper::validationError(['label' => ['invalid']], 'messages.invalid_label', domain: self::DOMAIN);
        }

        try {
            $this->bundles->setLabel($page, $label, $this->userId($request));
        } catch (Throwable $e) {
            return $this->writeFailed('bundle label failed', $e);
        }

        return ResponseHelper::success('messages.label_saved', ['key' => $page, 'label' => $label], domain: self::DOMAIN);
    }

    /**
     * `?codes=1`: "remove the codes too" — unlink the pages first (through the core page save); the pages that could
     * not be unlinked are listed by title in `codes_left`, and the template is deleted anyway.
     */
    public function destroy(Request $request, string $page, BundleDeleter $deleter, PageLinks $links): JsonResponse
    {
        if (! PageKeys::isEmbed($page) || ! $this->bundles->exists($page)) {
            return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
        }

        // the template first: when deleting fails, no page code has been taken out yet
        try {
            $deleted = $deleter->delete($page);
        } catch (Throwable $e) {
            return $this->writeFailed('bundle delete failed', $e);
        }

        if ($deleted === null) {
            return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
        }

        $codes = $request->query('codes') === '1' ? $links->unlinkAll($page) : null;

        return ResponseHelper::success('messages.bundle_deleted', [
            'key' => $page,
            'deleted' => $deleted,
            'codes_left' => array_column($codes['failed'] ?? [], 'title'),
            'codes_module_missing' => ($codes['module_missing'] ?? false) === true,
            'codes_truncated' => ($codes['truncated'] ?? false) === true,
        ], domain: self::DOMAIN);
    }

    /** DB 예외 — 로그는 클래스 이름·코드·사유 키만(SQL·바인딩 값 없음), 응답은 사유 키 문구만 */
    private function writeFailed(string $reason, Throwable $e): JsonResponse
    {
        SafeLog::error($reason, $e);

        return ResponseHelper::error('messages.bundle_write_failed', 500, domain: self::DOMAIN);
    }

    private function userId(Request $request): ?int
    {
        $id = $request->user()?->id;

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }
}
