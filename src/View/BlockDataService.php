<?php

namespace Plugins\G7\Builder\View;

use Closure;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Data\Blocks\BlockData;
use Plugins\G7\Builder\Data\BoardScope;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Data\ThumbnailVariants;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Blocks\DataBlock;
use Plugins\G7\Builder\Support\SafeLog;
use Throwable;

/**
 * Fills the data blocks of a screen skeleton ({@see PageViewBuilder}) per request — visitor pages (the public API) and
 * bot pages (the context filter) call this same method.
 *
 * - For whom is an argument ({@see Audience}): the caller on visitor pages, a guest on bot pages (even when the request
 *   carries a login session — the result goes into a cache everyone shares). The request's sign-in state is not changed.
 * - Which boards may be read is the core's decision, per request; each block then applies its own board choice
 *   ({@see BoardScope}).
 * - Without the webzine add-on a webzine block is drawn as recent posts with the same fields (title, icon, boards,
 *   count): its `type` becomes `recent` and `fallback_from: webzine` is added.
 * - Gallery and webzine thumbnails: all blocks together ask the image-delivery contract once (after the cache).
 * - Sorting and cutting are finished here (a bot page draws the result as it is).
 * - A failure never breaks the screen: only that block is an empty list, and `_data` (the input) is always removed.
 */
final class BlockDataService
{
    /** @var Closure(string): BlockData */
    private Closure $resolve;

    /** Did the last {@see fill()} leave a block empty because of an exception? */
    private bool $blocksFailed = false;

    /**
     * Readable boards per audience, kept for this object's life (one request): a page with several templates fills
     * each of them with this service and the boards are worked out once.
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $readable = [];

    /**
     * The class that gets a block's data is named by the block's declaration (`dataClass()`).
     *
     * @param  (Closure(string): BlockData)|null  $resolve  that class → an object (default: the container)
     */
    public function __construct(
        private readonly BlockRegistry $blocks,
        private readonly BoardSource $source,
        private readonly ExtensionContract $contracts,
        private readonly BlockDataCache $cache,
        ?Closure $resolve = null,
    ) {
        $this->resolve = $resolve ?? static fn (string $class): BlockData => app($class);
    }

    /**
     * @param  array<string, mixed>  $view  the screen skeleton
     * @param  Audience  $audience  for whom: {@see Audience::caller()} on visitor pages, {@see Audience::guest()} on bot pages
     * @param  string  $preset  cache slot of a public preset preview (`<id>@<content hash>`, else `-`)
     * @return array<string, mixed>
     */
    public function fill(array $view, string $pageKey, int $revision, bool $draft, Audience $audience, string $preset = BlockDataCache::NO_PRESET): array
    {
        $this->blocksFailed = false;

        if (empty($view['has_sections']) || ! is_array($view['sections'] ?? null)) {
            return self::strip($view);
        }

        // the cache is told for whom too: a signed-in request filled as a guest (bot path) only reads what a guest's
        // request has cached and writes nothing
        $this->cache->scope($pageKey, $revision, $draft, $preset, $audience);
        // worked out once, by the first block that needs boards (a page of HTML blocks only asks for none)
        $boards = null;
        $scope = function () use (&$boards, $audience): BoardScope {
            return $boards ??= $this->boardScope($audience);
        };
        $filled = [];

        foreach ($view['sections'] as $s => $section) {
            foreach ($section['cols'] ?? [] as $c => $col) {
                foreach ($col['blocks'] ?? [] as $b => $block) {
                    if (! is_array($block['_data'] ?? null)) {
                        continue;
                    }

                    try {
                        $block = $this->fillBlock($block, $scope, $audience);
                    } catch (Throwable $e) {
                        SafeLog::warning('block data failed', $e, ['type' => (string) ($block['type'] ?? '')]);
                        $block = self::emptyBlock($block);
                        $this->blocksFailed = true;
                    }

                    unset($block['_data']);
                    $view['sections'][$s]['cols'][$c]['blocks'][$b] = $block;
                    $filled["{$s}.{$c}.{$b}"] = $block;
                }
            }
        }

        return $this->applyThumbnails($view, $filled);
    }

    /** Did the last {@see fill()} leave a block empty because of an exception? (a bot page then stays out of the SEO cache) */
    public function blocksFailed(): bool
    {
        return $this->blocksFailed;
    }

    /**
     * The boards this audience may read (the core decides, per request) — the cache is told too (its fingerprint of a
     * signed-in reader's scope is made from them).
     */
    private function boardScope(Audience $audience): BoardScope
    {
        $readable = $this->readable[$audience->name()] ??= $this->source->readableBoards($audience);
        $this->cache->readable($readable);

        return new BoardScope($readable);
    }

    /**
     * Removes `_data` from every block — for a failed fill and an empty screen.
     *
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    public static function strip(array $view): array
    {
        foreach ($view['sections'] ?? [] as $s => $section) {
            foreach ($section['cols'] ?? [] as $c => $col) {
                foreach ($col['blocks'] ?? [] as $b => $block) {
                    if (is_array($block) && array_key_exists('_data', $block)) {
                        unset($view['sections'][$s]['cols'][$c]['blocks'][$b]['_data']);
                    }
                }
            }
        }

        return $view;
    }

    /**
     * The type that is really drawn: a webzine without its add-on is recent posts.
     */
    public static function effectiveType(string $type, bool $webzineAvailable): string
    {
        return $type === 'webzine' && ! $webzineAvailable ? 'recent' : $type;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  Closure(): BoardScope  $scope
     * @return array<string, mixed>
     */
    private function fillBlock(array $block, Closure $scope, Audience $audience): array
    {
        $type = (string) ($block['type'] ?? '');
        $effective = self::effectiveType($type, $type === 'webzine' ? $this->contracts->webzineAvailable() : true);
        $declared = $this->blocks->has($effective) ? $this->blocks->get($effective) : null;

        if (! $declared instanceof DataBlock) {
            return self::emptyBlock($block);
        }

        if ($effective !== $type) {
            $block['type'] = $effective;
            $block['fallback_from'] = $type;
        }

        $provider = ($this->resolve)($declared->dataClass());
        $input = $block['_data'];
        $boards = $provider->usesBoards() ? $scope()->resolve(is_array($input['boards'] ?? null) ? $input['boards'] : []) : [];

        return self::labels($block, $effective) + $provider->data($input, $boards, $audience);
    }

    /**
     * The title (empty: the type's own) and the line for an empty list.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function labels(array $block, string $type): array
    {
        if (($block['title'] ?? '') === '') {
            $block['title'] = (string) __('g7-builder::messages.blocks.titles.'.$type);
        }

        $block['empty_text'] = (string) __('g7-builder::messages.blocks.empty.'.$type);

        return $block;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private static function emptyBlock(array $block): array
    {
        unset($block['_data']);

        return $block + ['items' => [], 'periods' => [], 'html' => '', 'empty_text' => ''];
    }

    /**
     * @param  array<string, mixed>  $view
     * @param  array<string, array<string, mixed>>  $filled  place => filled block
     * @return array<string, mixed>
     */
    private function applyThumbnails(array $view, array $filled): array
    {
        $urls = ThumbnailVariants::urls($filled);

        if ($urls === []) {
            return $view;
        }

        try {
            $applied = ThumbnailVariants::apply($filled, $this->contracts->lookupThumbnails($urls));
        } catch (Throwable $e) {
            SafeLog::warning('thumbnail variants failed', $e);

            return $view;
        }

        foreach ($applied as $pos => $block) {
            [$s, $c, $b] = array_map('intval', explode('.', $pos));
            $view['sections'][$s]['cols'][$c]['blocks'][$b] = $block;
        }

        return $view;
    }
}
