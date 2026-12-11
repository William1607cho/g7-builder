<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageKeys;

/**
 * Screen data of a template (`embed-<name>`) — the **published layout only** (no draft or preset here).
 *
 * - An unknown name, nothing published and a malformed key all give the same empty screen data
 *   ({@see PageViewBuilder::empty()}): whether the template exists is not told.
 * - An unknown name is not put into the cache either (or any name would add a key). A template that exists uses the same
 *   service and cache as home.
 */
final class EmbedPageService
{
    public function __construct(
        private readonly PublishedPageService $published,
        private readonly PageAccess $access,
    ) {}

    /**
     * @param  bool|null  $known  whether the template exists, when the caller already looked it up ({@see knownKeys()});
     *                           null = look it up here
     * @return array<string, mixed>
     */
    public function view(string $pageKey, ?bool $known = null): array
    {
        if (! PageKeys::isEmbed($pageKey) || ! ($known ?? $this->access->known($pageKey))) {
            return PageViewBuilder::empty();
        }

        return $this->published->view($pageKey);
    }

    /**
     * Which of these template keys exist — one lookup for a whole page body.
     *
     * @param  list<string>  $pageKeys
     * @return array<string, bool>
     */
    public function knownKeys(array $pageKeys): array
    {
        return $this->access->knownAmong($pageKeys);
    }

    /**
     * Answer of the public data API (`pages/embed-<name>`): the published layout for the builder permission,
     * otherwise the same empty view as an unknown name. Pages carry their templates through the page response
     * ({@see \Plugins\G7\Builder\Embed\PageEmbedder}, which uses {@see view()}).
     *
     * @return array<string, mixed>
     */
    public function publicView(string $pageKey, bool $privileged): array
    {
        return $privileged ? $this->view($pageKey) : PageViewBuilder::empty();
    }
}
