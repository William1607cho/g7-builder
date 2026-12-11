<?php

namespace Plugins\G7\Builder\Http\Controllers;

use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Support\BuilderPermission;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PreviewGate;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\DraftPageService;
use Plugins\G7\Builder\View\EmbedPageService;
use Plugins\G7\Builder\View\PresetPageService;
use Plugins\G7\Builder\View\PublishedPageService;

/**
 * Public page screen data API — `GET /api/plugins/g7-builder/pages/{page}`.
 *
 * - The published layout by default. Without one: `has_sections: false` and an empty section list.
 * - `?draft=1`: the draft only for a signed-in user with the builder permission (`g7-builder.pages.manage`) — not put
 *   in the data cache, answered with `Cache-Control: private, no-store`. Anyone else gets the published layout (never
 *   a 403). Guests get the published layout without a check ({@see \Plugins\G7\Builder\Support\DraftGate}).
 * - `?preset=<id>` ({@see PreviewGate}): an allow-listed value draws that preset for anyone, with no setting (no DB
 *   write); `draft` is ignored. A value outside the allow list is the same as no `?preset` (the input is never echoed
 *   back). Drawn even without a published layout (the same overlay place — `has_sections: true`).
 * - The route constraint admits only allow-listed page keys. Bot pages get the same service through the context
 *   filter.
 * - Board block data is filled into the skeleton per request ({@see BlockDataService}, read permission of the caller).
 * - Template key `embed-<name>`: {@see EmbedPageService::publicView()}. An unknown name, no published layout and a
 *   malformed key all give the same empty answer (200). Keys that do not fit the route shape (capitals, another
 *   prefix, 33 characters or more) miss the route: 404, whether or not the name exists.
 */
class PageController extends PublicBaseController
{
    public function __construct(
        private readonly PublishedPageService $service,
        private readonly DraftPageService $drafts,
        private readonly BlockDataService $data,
        private readonly PresetPageService $presets,
        private readonly EmbedPageService $embeds,
    ) {
        parent::__construct();
    }

    public function show(Request $request, string $page): JsonResponse
    {
        // a key other than home (template `embed-<name>`) gets the published layout only — `draft` and `preset` are not
        // looked at (see EmbedPageService::publicView()). The home branch follows below.
        if ($page !== PageKeys::HOME) {
            $view = $this->embeds->publicView($page, BuilderPermission::heldBy($request->user()));

            return $this->success('common.success', $this->filled($view, $page, (int) ($view['revision'] ?? 0), false));
        }

        $choice = PreviewGate::decide(
            // the raw value before TrimStrings — surrounding spaces are refused
            PreviewGate::rawQuery($request->server('QUERY_STRING'), 'preset'),
            $request->query('draft'),
            $request->user(),
            BuilderPermission::heldBy(...),
        );

        if ($choice['preset'] !== null) {
            // slot numbers: the overwritten slot only for the builder permission, else the bundled default
            $resolved = $this->presets->resolve($choice['preset'], BuilderPermission::heldBy($request->user()));

            if ($resolved !== null) {
                $response = $this->success('common.success', $this->filled($resolved['view'], $page, 0, false, $resolved['tag']));

                if ($resolved['modified']) {
                    $response->headers->set('Cache-Control', 'private, no-store');
                }

                return $response;
            }
        }

        if (! $choice['draft']) {
            $view = $this->service->view($page);

            return $this->success('common.success', $this->filled($view, $page, (int) ($view['revision'] ?? 0), false));
        }

        $view = $this->drafts->view($page);
        $isDraft = ($view['is_draft'] ?? false) === true;
        $response = $this->success('common.success', $this->filled($view, $page, $isDraft ? 0 : (int) ($view['revision'] ?? 0), $isDraft));
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * Fills the data — on failure the screen is not broken: the skeleton comes back with only its inputs (`_data`)
     * removed.
     *
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    private function filled(array $view, string $page, int $revision, bool $draft, string $preset = BlockDataCache::NO_PRESET): array
    {
        try {
            // the visitor screen is filled as the caller (only bot pages as a guest — SeoHomeContextListener)
            return $this->data->fill($view, $page, $revision, $draft, Audience::caller(), $preset);
        } catch (\Throwable $e) {
            SafeLog::error('page data fill failed', $e);

            return BlockDataService::strip($view);
        }
    }
}
