<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Embed\PageLinker;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageLinks;

/**
 * Linking templates to general pages — builder permission by the route group, page edit right by {@see PageLinks}.
 *
 * GET    /api/plugins/g7-builder/admin/links                         pages with the template codes in their bodies
 * POST   /api/plugins/g7-builder/admin/pages/{page}/links            body `page_id`, `where` (start | end, default end)
 * DELETE /api/plugins/g7-builder/admin/pages/{page}/links/{pageId}   take the code out
 */
class LinkAdminController extends AdminBaseController
{
    private const DOMAIN = 'g7-builder';

    /** Refusals and their status codes */
    private const STATUS = [
        'home_not_linkable' => 422,
        'page_module_missing' => 409,
        'page_not_found' => 404,
        'forbidden' => 403,
        'text_page' => 422,
        'no_body' => 422,
        'already_linked' => 409,
        'unrecognized' => 422,
        'not_linked' => 409,
        'code_changed' => 409,
        'save_failed' => 500,
    ];

    public function __construct(private readonly PageLinks $links, private readonly PageAccess $access)
    {
        parent::__construct();
    }

    public function index(): JsonResponse
    {
        return ResponseHelper::success('common.success', $this->links->overview());
    }

    public function link(Request $request, string $page): JsonResponse
    {
        if (! $this->access->known($page)) {
            return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
        }

        $pageId = self::id($request->input('page_id'));
        $where = $request->input('where', PageLinker::WHERE_END);
        if ($pageId === null || ! in_array($where, [PageLinker::WHERE_START, PageLinker::WHERE_END], true)) {
            return ResponseHelper::validationError(['page_id' => ['invalid']], 'messages.link_page_not_found', domain: self::DOMAIN);
        }

        return $this->reply($this->links->link($page, $pageId, $where), 'messages.page_linked');
    }

    public function unlink(string $page, string $pageId): JsonResponse
    {
        if (! $this->access->known($page)) {
            return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
        }

        $id = self::id($pageId);
        if ($id === null) {
            return ResponseHelper::error('messages.link_page_not_found', 404, domain: self::DOMAIN);
        }

        return $this->reply($this->links->unlink($page, $id), 'messages.page_unlinked');
    }

    /**
     * @param  array{ok: bool, error: string|null, version: int, skipped: list<string>}  $result
     */
    private function reply(array $result, string $message): JsonResponse
    {
        if (! $result['ok']) {
            $error = (string) $result['error'];

            return ResponseHelper::error('messages.link_'.$error, self::STATUS[$error] ?? 422, ['code' => $error], domain: self::DOMAIN);
        }

        return ResponseHelper::success($message, ['version' => $result['version'], 'skipped' => $result['skipped']], domain: self::DOMAIN);
    }

    /** A page id: a positive integer up to 9 digits (or its digits as a string); anything else is null */
    private static function id(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 && $value <= 999999999 ? $value : null;
        }

        $digits = is_string($value) && $value !== '' && strlen($value) <= 9 && ctype_digit($value) && $value[0] !== '0';

        return $digits ? (int) $value : null;
    }
}
