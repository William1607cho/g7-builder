<?php

namespace Plugins\G7\Builder\Http\Controllers;

use App\Http\Controllers\Api\Base\PublicBaseController;
use Plugins\G7\Builder\Support\IconStore;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/plugins/g7-builder/icons/{name} — an uploaded icon for visitors (read only).
 *
 * The plugin storage disk is not served directly, so the file is streamed from here. The route only matches
 * `<32 hex>.<png|webp|jpg>`; the store checks the name again. Answers carry nosniff and a sandboxing CSP.
 */
class IconController extends PublicBaseController
{
    use StoredFileAnswer;

    public function show(string $name, IconStore $icons): Response
    {
        return $this->fileOr404($icons->response($name), 'messages.icon_not_found');
    }
}
