<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\PageSanitizer;

/**
 * Screen data of the public preview `?preset=<id>` — a preset file drawn with the same sanitizer and screen builder as
 * stored data.
 *
 * - Nothing is written to the DB (drafts, published layouts and history are not involved). A bundled preset (and a slot
 *   answered with its default) is kept in a short cache under its content hash (the preset key of {@see PageCache}); an
 *   overwritten slot is drawn every time.
 * - Revision 0, with `is_preset: true` and `preset: <id>` added. No draft mark (`is_draft`).
 * - An id off the allow list or a broken file gives null — the caller acts as if there were no `?preset`.
 * - Slot numbers `1`–`4` ({@see PresetSlots}): an overwritten slot only when `$privileged` (builder permission) —
 *   `preset: "<N>"`, cache tag `slot<N>@<stored text hash>`, `modified: true` (the caller answers `private, no-store`).
 *   Otherwise the slot's bundled default, answered exactly like its string id (same body, same cache tag).
 */
final class PresetPageService
{
    private readonly PageCache $cache;

    public function __construct(
        private readonly PresetRegistry $presets,
        private readonly PageSanitizer $sanitizer,
        private readonly PageViewBuilder $builder,
        private readonly ?PresetSlots $slots = null,
        ?PageCache $cache = null,
    ) {
        $this->cache = $cache ?? new PageCache;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function view(string $id, bool $privileged = false): ?array
    {
        return $this->resolve($id, $privileged)['view'] ?? null;
    }

    /**
     * Screen data, the block data cache tag (`<id>@<content hash>`, an overwritten slot `slot<N>@<hash>`) and whether it
     * is an overwritten slot — one call gives all three.
     *
     * @return array{view: array<string, mixed>, tag: string, modified: bool}|null
     */
    public function resolve(string $flag, bool $privileged = false): ?array
    {
        $slot = PresetSlots::number($flag);

        if ($slot !== null && $privileged && $this->slots !== null) {
            $row = $this->slots->find($slot);

            $view = $row === null ? null : $this->draw($row['page'], (string) $slot, $row['from']);

            // a stored slot that no longer sanitises (e.g. a block type removed later) falls back to the default
            if ($view !== null) {
                return ['view' => $view, 'tag' => 'slot'.$slot.'@'.$row['hash'], 'modified' => true];
            }
        }

        $id = $slot !== null ? PresetSlots::DEFAULTS[$slot] : PresetRegistry::validId($flag);
        $tag = $id === null ? null : $this->presets->cacheTag($id);
        if ($tag === null) {
            return null;
        }

        // a bundled preset is the same for everyone: a short cache under its content hash
        $view = $this->cache->preset($tag);
        if ($view === null) {
            $doc = $this->presets->get($id);
            $view = $doc === null ? null : $this->draw($doc['page'], $id);
            if ($view !== null) {
                $this->cache->putPreset($tag, $view);
            }
        }

        return $view === null ? null : ['view' => $view, 'tag' => $tag, 'modified' => false];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function draw(mixed $page, string $id, ?string $from = null): ?array
    {
        // an overwritten slot of an older schema: read as a layout of the template it came from (0.9.0 widths)
        $result = $this->sanitizer->sanitize($page, $from);

        if (! $result->ok || $result->config === null) {
            return null;
        }

        return $this->builder->build($result->config, 0) + ['is_preset' => true, 'preset' => $id];
    }
}
