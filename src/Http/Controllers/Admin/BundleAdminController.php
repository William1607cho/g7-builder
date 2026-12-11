<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Api\Base\AdminBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Support\BundleDeleter;
use Plugins\G7\Builder\Support\BundleLabel;
use Plugins\G7\Builder\Support\HistoryPresenter;
use Plugins\G7\Builder\Support\LayoutSketch;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PageLinks;
use Plugins\G7\Builder\Support\PreviewGate;
use Plugins\G7\Builder\Support\RenameGuard;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\Support\TemplateStatus;
use Plugins\G7\Builder\View\PageCache;
use Throwable;

/**
 * Template admin API — the permission is decided by the route middleware (`auth:sanctum` +
 * `permission:admin,g7-builder.pages.manage`).
 *
 * GET    /api/plugins/g7-builder/admin/bundles          list (home first + templates — name, display name, published or not, last publish time, code)
 * POST   /api/plugins/g7-builder/admin/bundles          create (body `name`, `label`) — shape, duplicate and limit checked on the server
 * PATCH  /api/plugins/g7-builder/admin/bundles/{page}   change the display name (body `label`) — the name (key) is not changed
 * DELETE /api/plugins/g7-builder/admin/bundles/{page}   delete — that template's draft, published layout and history together
 *
 * Home has no way in to change or delete (the route takes template keys only — home's display name is a fixed text of
 * the admin language file).
 */
class BundleAdminController extends AdminBaseController
{
    use AdminAnswers;

    public function __construct(private readonly BundleStore $bundles)
    {
        parent::__construct();
    }

    public function index(HistoryPresenter $presenter, PageEditor $editor, PageRepository $store): JsonResponse
    {
        $out = [];
        $homeLabel = (string) __('g7-builder::messages.home_label');

        foreach ($this->bundles->all() as $entry) {
            // whether a saved draft differs from the published layout (base revision and stored strings — no sanitizing)
            $pair = $store->pair($entry['key']);
            $entry = TemplateStatus::decorate($entry, $editor->listStatus($entry['key'], $pair), $homeLabel);
            // layout sketch of what visitors see (the published layout, else the draft; none: an empty frame)
            $stored = $pair['published']['config'] ?? $pair['draft']['config'] ?? null;
            $entry['sketch'] = LayoutSketch::of(is_string($stored) ? json_decode($stored, true) : null);
            $out[] = ['code' => PageKeys::code($entry['key'])] + ['published_at' => $presenter->siteTime($entry['published_at'])] + $entry;
        }

        return ResponseHelper::success('common.success', $out);
    }

    public function store(Request $request, PageCache $cache): JsonResponse
    {
        // the raw JSON body before trimming (TrimStrings) — leading or trailing blanks are refused, not fixed
        $name = PreviewGate::rawJson((string) $request->getContent(), 'name');

        if (! PageKeys::isValidName($name)) {
            return ResponseHelper::validationError(['name' => ['invalid']], 'messages.invalid_name', domain: self::DOMAIN);
        }

        $label = BundleLabel::clean($request->input('label'));

        if ($label === null) {
            return ResponseHelper::validationError(['label' => ['invalid']], 'messages.invalid_label', domain: self::DOMAIN);
        }

        return $this->write('bundle create failed', function () use ($request, $cache, $name, $label): JsonResponse {
            $key = (string) PageKeys::embedKey($name);
            $result = $this->bundles->create($key, $label, $this->userId($request));

            try {
                // a name deleted and made again must not find the old screen pointer (revisions start at 1 again) — a
                // failure here does not fail the create
                $cache->forget($key);
            } catch (Throwable $e) {
                SafeLog::warning('bundle cache cleanup failed', $e);
            }

            return match ($result) {
                'created' => ResponseHelper::success('messages.bundle_created', ['key' => $key, 'name' => $name, 'label' => $label, 'code' => PageKeys::code($key)], domain: self::DOMAIN),
                'exists' => ResponseHelper::validationError(['name' => ['exists']], 'messages.bundle_exists', domain: self::DOMAIN),
                'limit' => ResponseHelper::validationError(['name' => ['limit']], 'messages.bundle_limit', domain: self::DOMAIN),
                default => ResponseHelper::validationError(['name' => ['invalid']], 'messages.invalid_name', domain: self::DOMAIN),
            };
        });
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

        return $this->write('bundle label failed', function () use ($request, $page, $label): JsonResponse {
            $this->bundles->setLabel($page, $label, $this->userId($request));

            return ResponseHelper::success('messages.label_saved', ['key' => $page, 'label' => $label], domain: self::DOMAIN);
        });
    }

    /**
     * `?codes=1`: "remove the codes too" — unlink the pages first (through the core page save); the pages that could
     * not be unlinked are listed by title in `codes_left`, and the template is deleted anyway.
     */
    public function destroy(Request $request, string $page, BundleDeleter $deleter, PageLinks $links): JsonResponse
    {
        if (! PageKeys::isEmbed($page) || ! $this->bundles->exists($page)) {
            return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
        }

        return $this->write('bundle delete failed', function () use ($request, $page, $deleter, $links): JsonResponse {
            // the template first: when deleting fails, no page code has been taken out yet
            $deleted = $deleter->delete($page);

            if ($deleted === null) {
                return ResponseHelper::error('messages.bundle_not_found', 404, domain: self::DOMAIN);
            }

            $codes = $request->query('codes') === '1' ? $links->unlinkAll($page) : null;

            return ResponseHelper::success('messages.bundle_deleted', [
                'key' => $page,
                'deleted' => $deleted,
                'codes_left' => array_column($codes['failed'] ?? [], 'title'),
                'codes_module_missing' => ($codes['module_missing'] ?? false) === true,
                'codes_truncated' => ($codes['truncated'] ?? false) === true,
            ], domain: self::DOMAIN);
        });
    }
}
