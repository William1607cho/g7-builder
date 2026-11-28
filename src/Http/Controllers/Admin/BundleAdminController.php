<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Support\BundleLabel;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\RenameGuard;

/**
 * 블록 묶음 관리자 API(2a) — 권한은 라우트 미들웨어(`auth:sanctum` + `permission:admin,g7-builder.pages.manage`)가 판정한다.
 *
 * PATCH  /api/plugins/g7-builder/admin/bundles/{page}   표시 이름 바꾸기(본문 `label`) — 이름(키)은 바꾸지 않는다
 *
 * 홈은 이 입구가 없다(라우트 제약이 묶음 키만 받는다 — 홈 표시 이름은 관리자 언어 파일의 고정 문구).
 */
class BundleAdminController extends AdminBaseController
{
    private const DOMAIN = 'g7-builder';

    public function __construct(private readonly BundleStore $bundles)
    {
        parent::__construct();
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

    private function userId(Request $request): ?int
    {
        $id = $request->user()?->id;

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }
}
