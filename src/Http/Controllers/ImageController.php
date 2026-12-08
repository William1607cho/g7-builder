<?php

namespace Plugins\G7\Builder\Http\Controllers;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\PublicBaseController;
use Plugins\G7\Builder\Support\ImageStore;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/plugins/g7-builder/images/{name} — a stored copy of an uploaded image for visitors (read only).
 *
 * The plugin storage disk is not served directly, so the file is streamed from here. The route only matches names of
 * the shape the server gives; the store checks the name again. Answers carry nosniff and a sandboxing CSP.
 */
class ImageController extends PublicBaseController
{
    public function show(string $name, ImageStore $images): Response
    {
        return $images->response($name) ?? ResponseHelper::error('messages.image_not_found', 404, domain: 'g7-builder');
    }
}
