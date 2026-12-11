<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Presets\PresetSource;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SchemaMigrator;
use Plugins\G7\Builder\Store\PageRepository;

/**
 * Admin "apply to draft" — preset → sanitize → resolve board slugs → one store transaction (backup → draft).
 *
 * - The input is one preset flag; where its layout comes from is {@see PresetSource} (a slot number 1–4 or a bundled id
 *   on the allow list, the same check as the public preview).
 * - Board slug markers are resolved to ids among the boards the admin (the caller) may read at apply time (so the admin
 *   chips show them picked — the same reading as `idBySlug` when drawing). An unknown slug keeps its marker → an empty
 *   list when drawn too (the same as the original ticker).
 * - The published layout is not changed. The permission is decided by the route middleware (`auth:sanctum` +
 *   `permission:admin,g7-builder.pages.manage`).
 */
final class PresetApplier
{
    public function __construct(
        private readonly PageRepository $store,
        private readonly PageSanitizer $sanitizer,
        private readonly Invalidator $invalidator,
        private readonly PresetSource $source,
        private readonly BoardSource $boards,
    ) {}

    /**
     * @return array{ok: bool, error: string|null, backup_id: int|null, preset: string|null}
     */
    public function apply(string $pageKey, mixed $presetFlag, ?int $userId): array
    {
        $found = $this->source->find($presetFlag);

        if ($found === null) {
            return ['ok' => false, 'error' => 'invalid_preset', 'backup_id' => null, 'preset' => null];
        }

        // an overwritten slot of an older schema is read as a layout of the template it came from (home content
        // → outer); the bundled files are already of the current schema
        $result = $this->sanitizer->sanitize($found['page'], $found['from']);

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'error' => 'invalid_preset', 'backup_id' => null, 'preset' => null];
        }

        $slugs = [];
        foreach ($this->boards->readableBoards(Audience::caller()) as $board) {
            $slugs[$board['slug']] ??= (int) $board['id'];
        }

        $config = self::resolveSlugs($result->config, $slugs);
        $backupId = $this->store->applyPreset($pageKey, $config, SchemaMigrator::CURRENT, $userId, $found['id']);
        $this->invalidator->draftChanged($pageKey);

        return ['ok' => true, 'error' => null, 'backup_id' => $backupId, 'preset' => $found['id']];
    }

    /**
     * Resolves every board field's slug marker (`{only, [], slug}`) in the layout to an id — pure function. An unknown
     * slug keeps its marker.
     *
     * @param  array<string, mixed>  $config  sanitized layout
     * @param  array<string, int>  $idBySlug  readable board slug => id
     * @return array<string, mixed>
     */
    public static function resolveSlugs(array $config, array $idBySlug): array
    {
        foreach ($config['sections'] ?? [] as $s => $section) {
            foreach ($section['columns'] ?? [] as $c => $column) {
                foreach ($column['blocks'] ?? [] as $b => $block) {
                    $boards = $block['props']['boards'] ?? null;

                    if (! is_array($boards) || ($boards['mode'] ?? '') !== 'only' || ($boards['ids'] ?? []) !== [] || ! is_string($boards['slug'] ?? null)) {
                        continue;
                    }

                    $found = $idBySlug[$boards['slug']] ?? null;

                    if (is_int($found) && $found > 0) {
                        $config['sections'][$s]['columns'][$c]['blocks'][$b]['props']['boards'] = ['mode' => 'only', 'ids' => [$found]];
                    }
                }
            }
        }

        return $config;
    }
}
