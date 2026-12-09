<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Store\RefUsage;
use Plugins\G7\Builder\Support\ImageStore;
use Plugins\G7\Builder\Support\ImageUpload;
use Plugins\G7\Builder\Support\ImageUploadFlow;
use Plugins\G7\Builder\Support\SafeLog;

/**
 * Uploaded images (builder permission by the route group — `auth:sanctum` + `permission:admin,g7-builder.pages.manage`).
 *
 * GET    /api/plugins/g7-builder/admin/images          every uploaded image: size of its largest stored copy, stored
 *                                                      size, where it is used
 * POST   /api/plugins/g7-builder/admin/images          multipart field `image` — checked ({@see ImageUpload}), stored as
 *                                                      resized copies only, under a random name (nothing of the
 *                                                      uploaded file is in it)
 * DELETE /api/plugins/g7-builder/admin/images/{name}   delete by hand (all copies): refused while a published layout, a
 *                                                      draft or a preset slot uses it; when only history uses it,
 *                                                      `?confirm=history` is needed
 * The decisions are in {@see ImageUploadFlow}.
 */
class ImageAdminController extends AdminBaseController
{
    private const DOMAIN = 'g7-builder';

    public function __construct(private readonly ImageStore $images)
    {
        parent::__construct();
    }

    public function index(RefUsage $usage): JsonResponse
    {
        $items = $this->images->items();
        $where = $usage->of(array_column($items, 'name'), ImageRef::collect(...));
        $list = [];
        foreach ($items as $item) {
            $p = ImageRef::parse($item['name']);
            $pic = ImageRef::picture(ImageRef::PREFIX.$item['name'], null);
            if ($p === null || $pic === null) {
                continue;
            }
            $use = $where[$item['name']] ?? RefUsage::UNUSED;
            $list[] = [
                'name' => $item['name'], 'url' => $pic['src'],
                // a small preview: the centre square when there is one, else the 1280 copy
                'thumb' => $pic['has_square'] ? $pic['square_src'] : $pic['src'],
                'width' => $p['width'], 'height' => $p['height'], 'has_square' => $pic['has_square'],
                'files' => $item['files'], 'bytes' => $item['bytes'],
                // in_use: the list dims the delete button with its reason (a flag, so the screen needs no state words)
                'usage' => $use, 'in_use' => $use === RefUsage::CURRENT,
            ];
        }

        return ResponseHelper::success('common.success', ['images' => $list]);
    }

    public function store(Request $request): JsonResponse
    {
        $file = $request->file('image');
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return ResponseHelper::error('messages.image_missing', 422, domain: self::DOMAIN);
        }
        // size first, before the bytes are read
        if ((int) $file->getSize() > ImageUpload::MAX_BYTES) {
            return ResponseHelper::error('messages.image_rejected_too_large', 422, domain: self::DOMAIN);
        }

        $result = (new ImageUploadFlow($this->images))->upload((string) file_get_contents($file->getRealPath()), (string) $file->getClientOriginalExtension());
        if ($result['error'] !== null) {
            SafeLog::warning('image upload failed', $result['error']);
        }

        return $this->answer($result);
    }

    public function destroy(Request $request, string $name, RefUsage $usage): JsonResponse
    {
        $where = $this->images->exists($name) ? ($usage->of([$name], ImageRef::collect(...))[$name] ?? RefUsage::UNUSED) : RefUsage::UNUSED;

        return $this->answer((new ImageUploadFlow($this->images))->delete($name, $where, $request->query('confirm') === 'history'));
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
