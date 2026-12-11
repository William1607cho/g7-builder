<?php

namespace Plugins\G7\Builder\Presets;

/**
 * Preset registry — this class's constants are the only allow list.
 *
 * - One preset = one file (`resources/presets/<id>.json`). File names come only from the fixed paths in the constant
 *   table: the folder is never listed and no path is built from a request value (a checked id is looked up).
 * - File fields: `id`, `name` (display name), `description` (one line) and `page` (a schema version 2 layout). The admin
 *   cards draw a sketch of the page itself ({@see \Plugins\G7\Builder\Support\LayoutSketch}).
 * - Request check ({@see validId()}): a string of at most 32 characters equal **exactly** to a registered id (case
 *   sensitive; surrounding spaces and arrays refused). Anything else is null — callers treat it as no `?preset`.
 */
final class PresetRegistry
{
    /** Allow list (display order) */
    public const IDS = ['community', 'magazine', 'landing', 'portfolio'];

    /** Fixed paths (from the plugin root) — id => file */
    private const FILES = [
        'community' => 'resources/presets/community.json',
        'magazine' => 'resources/presets/magazine.json',
        'landing' => 'resources/presets/landing.json',
        'portfolio' => 'resources/presets/portfolio.json',
    ];

    public const MAX_ID_LENGTH = 32;

    /** Site path prefix of the preset SVGs (the core plugin asset route — no new route of our own) */
    public const ASSET_PREFIX = '/api/plugins/assets/g7-builder/resources/presets/img/';

    /** Preset file size limit (bytes) */
    public const MAX_FILE_BYTES = 262144;

    /** @var array<string, array<string, mixed>|null> kept for the request */
    private array $loaded = [];

    /**
     * @param  string|null  $root  plugin root (default: from this file — tests pass their own)
     */
    public function __construct(private readonly ?string $root = null) {}

    /**
     * Request value → an allowed id or null. The input value itself is never handed back.
     */
    public static function validId(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || strlen($value) > self::MAX_ID_LENGTH) {
            return null;
        }

        return in_array($value, self::IDS, true) ? $value : null;
    }

    /**
     * The decoded preset file; null when missing or malformed.
     *
     * @return array{id: string, name: string, description: string, page: mixed}|null
     */
    public function get(string $id): ?array
    {
        if (self::validId($id) === null) {
            return null;
        }

        if (array_key_exists($id, $this->loaded)) {
            return $this->loaded[$id];
        }

        $raw = $this->raw($id);
        $doc = $raw === null ? null : json_decode($raw, true);
        $ok = is_array($doc) && ($doc['id'] ?? null) === $id && is_array($doc['page'] ?? null);

        return $this->loaded[$id] = $ok ? [
            'id' => $id,
            'name' => is_string($doc['name'] ?? null) ? $doc['name'] : $id,
            'description' => is_string($doc['description'] ?? null) ? $doc['description'] : '',
            'page' => $doc['page'],
        ] : null;
    }

    /**
     * Content hash (a cache key part, so an updated file never meets an old cache entry); empty when the file is missing.
     */
    public function hash(string $id): string
    {
        $raw = self::validId($id) === null ? null : $this->raw($id);

        return $raw === null ? '' : substr(hash('sha256', $raw), 0, 12);
    }

    /**
     * The preset part of the block data cache key — `<id>@<content hash>` (null outside the allow list).
     */
    public function cacheTag(string $id): ?string
    {
        $hash = $this->hash($id);

        return $hash === '' ? null : $id.'@'.$hash;
    }

    /**
     * List for the admin cards (name and description only, display order).
     *
     * @return list<array{id: string, name: string, description: string}>
     */
    public function cards(): array
    {
        $out = [];

        foreach (self::IDS as $id) {
            $doc = $this->get($id);

            if ($doc !== null) {
                $out[] = ['id' => $id, 'name' => $doc['name'], 'description' => $doc['description']];
            }
        }

        return $out;
    }

    /**
     * Fixed path (from the constant table only) — the check script uses it too.
     */
    public function path(string $id): ?string
    {
        $file = self::FILES[$id] ?? null;

        return $file === null ? null : ($this->root ?? dirname(__DIR__, 2)).'/'.$file;
    }

    private function raw(string $id): ?string
    {
        $path = $this->path($id);

        if ($path === null || ! is_file($path) || filesize($path) > self::MAX_FILE_BYTES) {
            return null;
        }

        $raw = file_get_contents($path);

        return is_string($raw) ? $raw : null;
    }
}
