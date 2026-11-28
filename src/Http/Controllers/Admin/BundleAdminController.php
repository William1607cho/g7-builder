<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Support\BundleDeleter;
use Plugins\G7\Builder\Support\BundleLabel;
use Plugins\G7\Builder\Support\HistoryPresenter;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\RenameGuard;

/**
 * 블록 묶음 관리자 API(2a) — 권한은 라우트 미들웨어(`auth:sanctum` + `permission:admin,g7-builder.pages.manage`)가 판정한다.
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

    public function index(HistoryPresenter $presenter): JsonResponse
    {
        $out = [];

        foreach ($this->bundles->all() as $entry) {
            $out[] = ['code' => PageKeys::code($entry['key'])] + ['published_at' => $presenter->siteTime($entry['published_at'])] + $entry;
        }

        return ResponseHelper::success('common.success', $out);
    }

    public function store(Request $request): JsonResponse
    {
        $name = $request->input('name');

        if (! PageKeys::isValidName($name)) {
            return ResponseHelper::validationError(['name' => ['invalid']], 'messages.invalid_name', domain: self::DOMAIN);
        }

        $label = BundleLabel::clean($request->input('label'));

        if ($label === null) {
            return ResponseHelper::validationError(['label' => ['invalid']], 'messages.invalid_label', domain: self::DOMAIN);
        }

        $key = (string) PageKeys::embedKey($name);
        $result = $this->bundles->create($key, $label, $this->userId($request));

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

        $this->bundles->setLabel($page, $label, $this->userId($request));

        return ResponseHelper::success('messages.label_saved', ['key' => $page, 'label' => $label], domain: self::DOMAIN);
    }

    public function destroy(string $page, BundleDeleter $deleter): JsonResponse
    {
        $deleted = PageKeys::isEmbed($page) ? $deleter->delete($page) : null;

        if ($deleted === null) {
            return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
        }

        return ResponseHelper::success('messages.bundle_deleted', ['key' => $page, 'deleted' => $deleted], domain: self::DOMAIN);
    }

    private function userId(Request $request): ?int
    {
        $id = $request->user()?->id;

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }
}
