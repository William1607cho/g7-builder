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
use Plugins\G7\Builder\Support\IconUploadFlow;
use Plugins\G7\Builder\Support\SafeLog;

/**
 * Uploaded icons (builder permission by the route group — `auth:sanctum` + `permission:admin,g7-builder.pages.manage`).
 *
 * GET    /api/plugins/g7-builder/admin/icons          every uploaded icon with where it is used (current · history · unused)
 * POST   /api/plugins/g7-builder/admin/icons          multipart field `icon` — checked ({@see IconImage}), encoded again
 *                                                     (refused when the server cannot), stored under a name made from its content
 * DELETE /api/plugins/g7-builder/admin/icons/{name}   delete by hand: refused while a published layout, a draft or a preset
 *                                                     slot uses it; when only history uses it, `?confirm=history` is needed
 * The decisions are in {@see IconUploadFlow}.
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

        $result = (new IconUploadFlow($this->icons))->upload((string) file_get_contents($file->getRealPath()), (string) $file->getClientOriginalExtension());
        if ($result['error'] !== null) {
            SafeLog::warning('icon upload failed', $result['error']);
        }

        return $this->answer($result);
    }

    public function destroy(Request $request, string $name, IconUsage $usage): JsonResponse
    {
        $where = $this->icons->exists($name) ? ($usage->of([$name])[$name] ?? IconUsage::UNUSED) : IconUsage::UNUSED;

        return $this->answer((new IconUploadFlow($this->icons))->delete($name, $where, $request->query('confirm') === 'history'));
    }

    /**
     * @param  array{status: int, message: string, data: array<string, mixed>}  $result
     */
    private function answer(array $result): JsonResponse
    {
        $key = 'messages.'.$result['message'];

        return $result['status'] < 300
            ? ResponseHelper::success($key, $result['data'], $result['status'], domain: self::DOMAIN)
            : ResponseHelper::error($key, $result['status'], domain: self::DOMAIN);
    }
}
