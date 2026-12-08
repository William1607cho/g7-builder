<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Schema\MediaCheck;

/**
 * What the builder makes of a YouTube address or a Google Maps code (builder permission by the route group).
 *
 * POST /api/plugins/g7-builder/admin/media-check   `kind` (youtube · map), `value` (what was typed)
 *
 * Reads the string only — nothing is fetched, nothing is stored. Always answers 200 with a state (`ok` · `bad` ·
 * `hint`) and a message in the reader's language; the decision is {@see MediaCheck}.
 */
class MediaCheckController extends AdminBaseController
{
    public function check(Request $request): JsonResponse
    {
        $verdict = MediaCheck::verdict($request->input('kind'), $request->input('value'));

        return ResponseHelper::success('messages.'.$verdict['message'], ['state' => $verdict['state'], 'value' => $verdict['value']], 200, domain: 'g7-builder');
    }
}
