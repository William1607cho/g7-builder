<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SchemaMigrator;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PreviewGate;
use Throwable;

/**
 * Preset slots 1–4 (builder permission by the route group).
 *
 * GET    /api/plugins/g7-builder/admin/presets          the four cards
 * PUT    /api/plugins/g7-builder/admin/presets/{slot}   body `page` (template key), `mode` (`draft` | `direct`):
 *                                                       overwrite the slot with that template's saved layout
 * DELETE /api/plugins/g7-builder/admin/presets/{slot}   back to the bundled default
 *
 * The layout written is the saved one the editor shows for that mode — draft edit: the draft, else the published
 * layout; direct edit: the published layout. Unsaved edits are not sent (the screen dims the menu while there are any).
 */
class PresetAdminController extends AdminBaseController
{
    private const DOMAIN = 'g7-builder';

    public function __construct(private readonly PresetSlots $slots, private readonly PageAccess $access)
    {
        parent::__construct();
    }

    public function index(PresetRegistry $files): JsonResponse
    {
        return ResponseHelper::success('common.success', $this->slots->cards($files));
    }

    public function overwrite(Request $request, string $slot, PageRepository $store, PageSanitizer $sanitizer, BundleStore $bundles): JsonResponse
    {
        $number = PresetSlots::number($slot);
        $body = (string) $request->getContent();
        $page = PreviewGate::rawJson($body, 'page');
        $mode = PreviewGate::rawJson($body, 'mode') === 'direct' ? 'direct' : 'draft';

        if ($number === null || ! is_string($page) || ! $this->access->known($page)) {
            return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
        }

        $saved = $mode === 'draft' ? $store->find($page, PageStore::STATUS_DRAFT) : null;
        $saved ??= $store->find($page, PageStore::STATUS_PUBLISHED);
        $result = $saved === null ? null : $sanitizer->sanitize($saved['config'], $page);

        if ($result === null || ! $result->ok || $result->config === null || ($result->config['sections'] ?? []) === []) {
            return ResponseHelper::error('messages.slot_empty', 422, domain: self::DOMAIN);
        }

        try {
            $label = PageKeys::isHome($page) ? '' : (string) ($bundles->label($page) ?? '');
            $this->slots->save($number, $result->config, $label, $page, SchemaMigrator::CURRENT, $this->userId($request));
        } catch (Throwable) {
            return ResponseHelper::error('messages.bundle_write_failed', 500, domain: self::DOMAIN);
        }

        return ResponseHelper::success('messages.slot_saved', ['slot' => $number], domain: self::DOMAIN);
    }

    public function reset(string $slot): JsonResponse
    {
        $number = PresetSlots::number($slot);

        if ($number === null) {
            return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
        }

        return ResponseHelper::success('messages.slot_reset', ['slot' => $number, 'was_modified' => $this->slots->reset($number)], domain: self::DOMAIN);
    }

    private function userId(Request $request): ?int
    {
        $id = $request->user()?->id;

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }
}
