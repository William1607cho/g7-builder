<?php

namespace Plugins\G7\Builder\Embed;

use Closure;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\EmbedPageService;
use Plugins\G7\Builder\View\FaqState;
use Plugins\G7\Builder\View\PagePictures;
use Throwable;

/**
 * Makes the `gbuilder_embed` that is added to a general page's public answer — takes the answer's `data` and gives back
 * a value (the answer object is not touched).
 *
 * Shape (v1):
 * ```
 * { "v": 1, "degraded": false,
 *   "segments": [ {"type": "html", "html": "<a piece of the original>"},
 *                 {"type": "bundle", "name": "probe", "sections": [ …screen sections as on home… ]}, … ] }
 * ```
 * - No code, or a `content_mode` other than html: null (the caller leaves the answer as it is, byte for byte).
 * - Templates are drawn **as published** ({@see EmbedPageService} — no draft or preset here). An unknown name and one with
 *   nothing published give the same empty `sections`; nothing tells the two apart. `notice` (the same words for both) is
 *   added to an empty place only when `$notice` is true (the builder permission, or the right to edit that page — the
 *   caller decides).
 * - Block data is filled in the same way, with the same cache keys, as in the template API (`pages/embed-<name>`,
 *   {@see BlockDataService::fill()}).
 * - All the filling shares a time budget ({@see BUDGET_SECONDS}). A template after the budget has run out, or one that
 *   threw, gets empty `sections`; a block that threw is empty by itself. Either way `degraded: true` (not what failed or
 *   why). The budget is looked at **before** a template is filled — one already begun is not cut off. A name that comes
 *   more than once is filled once.
 */
final class PageEmbedder
{
    public const VERSION = 1;

    /** Fits inside the time limit of a bot data source (2 seconds by default) */
    public const BUDGET_SECONDS = 1.2;

    /** @var Closure(): float */
    private Closure $clock;

    /** @var Closure(array<string, mixed>, string, Audience): array{0: array<string, mixed>, 1: bool} */
    private Closure $fill;

    /** One data service for the whole page — the boards a visitor may read are worked out once */
    private ?BlockDataService $service = null;

    /**
     * @param  (Closure(): float)|null  $clock  the time in seconds (default hrtime — tests replace it)
     * @param  (Closure(array<string, mixed>, string, Audience): array{0: array<string, mixed>, 1: bool})|null  $fill  fills the data (default BlockDataService — [screen data, did a block fail])
     */
    public function __construct(
        private readonly EmbedPageService $embeds,
        ?BlockDataService $data = null,
        ?Closure $clock = null,
        ?Closure $fill = null,
    ) {
        $this->clock = $clock ?? static fn (): float => hrtime(true) / 1e9;
        $this->fill = $fill ?? function (array $view, string $key, Audience $audience) use ($data): array {
            $this->service ??= $data ?? app(BlockDataService::class);
            $filled = $this->service->fill($view, $key, (int) ($view['revision'] ?? 0), false, $audience);

            return [$filled, $this->service->blocksFailed()];
        };
    }

    /**
     * @param  array<string, mixed>  $data  the `data` of the page's public answer
     * @return array{v: int, degraded: bool, segments: list<array<string, mixed>>}|null
     */
    public function embed(array $data, Audience $audience, bool $notice = false, bool $bot = false): ?array
    {
        if (($data['content_mode'] ?? 'html') !== 'html' || ! is_string($data['content'] ?? null)) {
            return null;
        }

        $parts = BodySplitter::split($data['content']);
        if ($parts === null) {
            return null;
        }

        $started = ($this->clock)();
        $degraded = false;
        $pictured = false;
        $done = [];
        $segments = [];
        $known = null;

        foreach ($parts as $part) {
            if ($part['type'] === 'html') {
                $segments[] = $part;

                continue;
            }

            $name = $part['name'];
            if (! array_key_exists($name, $done)) {
                $over = ($this->clock)() - $started > self::BUDGET_SECONDS;
                // which templates of the body exist: one lookup for all of them, on the first template
                $known ??= $over ? [] : $this->knownTemplates($parts);
                $done[$name] = $over ? [[], true] : $this->sections($name, $audience, $known);
            }
            [$sections, $failed] = $done[$name];
            $degraded = $degraded || $failed;

            // one first picture per page: only the first template that holds any keeps it
            $sections = $pictured ? PagePictures::later($sections) : $sections;
            $pictured = $pictured || PagePictures::any($sections);

            // FAQ state keys get the page id and the piece number (1-based order in the body) — the same template twice
            // keeps two states, and moving to another page does not carry them over; the bot self-call opens every answer
            $id = $data['id'] ?? null;
            $page = is_int($id) || (is_string($id) && ctype_digit($id)) ? 'p'.$id : '';
            $sections = FaqState::prefix($sections, $page.'e'.(count($segments) + 1));
            if ($bot) {
                $sections = FaqState::openSections($sections);
            }
            $segment = ['type' => 'bundle', 'name' => $name, 'sections' => $sections];
            // a place left empty by a failure gets no notice (only an unknown name or nothing published does)
            if ($notice && $sections === [] && ! $failed) {
                $segment['notice'] = (string) __('g7-builder::messages.embed_missing', ['name' => $name]);
            }
            $segments[] = $segment;
        }

        return ['v' => self::VERSION, 'degraded' => $degraded, 'segments' => $segments];
    }

    /**
     * Is this someone to show the notice to? The builder permission, or the page's answer says they may edit the page.
     *
     * @param  array<string, mixed>  $data  the `data` of the page's public answer (the page module sets `abilities.can_update` for the requesting user)
     */
    public static function noticeAllowed(bool $builderManager, array $data): bool
    {
        return $builderManager || (($data['abilities']['can_update'] ?? false) === true);
    }

    /**
     * Template keys of the body's codes => whether the template exists (one lookup). A failed lookup leaves the map
     * empty, and each template is then looked up on its own as before.
     *
     * @param  list<array<string, mixed>>  $parts
     * @return array<string, bool>
     */
    private function knownTemplates(array $parts): array
    {
        $keys = [];
        foreach ($parts as $part) {
            $key = $part['type'] === 'bundle' ? PageKeys::embedKey((string) $part['name']) : null;
            if ($key !== null) {
                $keys[$key] = true;
            }
        }

        try {
            return $keys === [] ? [] : $this->embeds->knownKeys(array_keys($keys));
        } catch (Throwable $e) {
            SafeLog::warning('page embed lookup failed', $e);

            return [];
        }
    }

    /**
     * One template's screen sections: [the sections ([] when there are none), did it fail].
     *
     * @param  array<string, bool>  $known  template key => exists (from {@see knownTemplates()})
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private function sections(string $name, Audience $audience, array $known = []): array
    {
        $key = PageKeys::embedKey($name);
        if ($key === null) {
            return [[], false];
        }

        try {
            $view = $this->embeds->view($key, $known[$key] ?? null);
            if (empty($view['has_sections'])) {
                return [[], false];
            }
            [$filled, $failed] = ($this->fill)($view, $key, $audience);
            $sections = is_array($filled['sections'] ?? null) ? array_values($filled['sections']) : [];

            // a block emptied by an exception is only marked, the rest is drawn (a bot page with the mark is not cached)
            return [$sections, $failed];
        } catch (Throwable $e) {
            SafeLog::warning('page embed fill failed', $e);

            return [[], true];
        }
    }
}
