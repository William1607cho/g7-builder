<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Store\IconUsage;
use Plugins\G7\Builder\Support\IconImage;
use Plugins\G7\Builder\Support\IconStore;
use Plugins\G7\Builder\Support\SafeLog;
use Throwable;

/**
 * Uploaded icons (builder permission by the route group — `auth:sanctum` + `permission:admin,g7-builder.pages.manage`).
 *
 * GET    /api/plugins/g7-builder/admin/icons          every uploaded icon with where it is used (current · history · unused)
 * POST   /api/plugins/g7-builder/admin/icons          multipart field `icon` — checked ({@see IconImage}), encoded again
 *                                                     where the server can, stored under a name made from its content
 * DELETE /api/plugins/g7-builder/admin/icons/{name}   delete by hand: refused while a published layout, a draft or a preset
 *                                                     slot uses it; when only history uses it, `?confirm=history` is needed
 */
class IconAdminController extends AdminBaseController
{
    private const DOMAIN = 'g7-builder';

    public function __construct(private readonly IconStore $icons)
    {
        parent::__construct();
    }

    public function index(IconUsage $usage): JsonResponse
    {
        $names = $this->icons->names();
        $where = $usage->of($names);
        $list = [];
        foreach ($names as $name) {
            $use = $where[$name] ?? IconUsage::UNUSED;
            // in_use: the list dims the delete button with its reason (a flag, so the screen needs no state words)
            $list[] = ['name' => $name, 'url' => IconRef::PREFIX.$name, 'usage' => $use, 'in_use' => $use === IconUsage::CURRENT];
        }

        return ResponseHelper::success('common.success', ['icons' => $list]);
    }

    public function store(Request $request): JsonResponse
    {
        $file = $request->file('icon');
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return ResponseHelper::error('messages.icon_missing', 422, domain: self::DOMAIN);
        }
        // size first, before the bytes are read
        if ((int) $file->getSize() > IconImage::MAX_BYTES) {
            return ResponseHelper::error('messages.icon_rejected_too_large', 422, domain: self::DOMAIN);
        }

        $bytes = (string) file_get_contents($file->getRealPath());
        $check = IconImage::inspect($bytes, (string) $file->getClientOriginalExtension());
        if (! $check['ok']) {
            return ResponseHelper::error('messages.icon_rejected_'.$check['reason'], 422, domain: self::DOMAIN);
        }

        $clean = IconImage::normalize($bytes, (string) $check['type']);
        if ($clean === null) {
            return ResponseHelper::error('messages.icon_rejected_content', 422, domain: self::DOMAIN);
        }

        try {
            $saved = $this->icons->put($clean, (string) $check['type']);
        } catch (Throwable $e) {
            SafeLog::warning('icon upload failed', $e);

            return ResponseHelper::error('messages.icon_rejected_content', 500, domain: self::DOMAIN);
        }

        return ResponseHelper::success($saved['reused'] ? 'messages.icon_reused' : 'messages.icon_uploaded', $saved, $saved['reused'] ? 200 : 201, domain: self::DOMAIN);
    }

    public function destroy(Request $request, string $name, IconUsage $usage): JsonResponse
    {
        if (! $this->icons->exists($name)) {
            return ResponseHelper::error('messages.icon_not_found', 404, domain: self::DOMAIN);
        }

        $where = $usage->of([$name])[$name] ?? IconUsage::UNUSED;
        if ($where === IconUsage::CURRENT) {
            return ResponseHelper::error('messages.icon_in_use', 409, domain: self::DOMAIN);
        }
        if ($where === IconUsage::HISTORY && $request->query('confirm') !== 'history') {
            return ResponseHelper::error('messages.icon_history_confirm', 409, domain: self::DOMAIN);
        }

        return $this->icons->delete($name)
            ? ResponseHelper::success('messages.icon_deleted', ['deleted' => true], domain: self::DOMAIN)
            : ResponseHelper::error('messages.icon_not_found', 404, domain: self::DOMAIN);
    }
}
