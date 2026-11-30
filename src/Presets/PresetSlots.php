<?php

namespace Plugins\G7\Builder\Presets;

use Illuminate\Support\Facades\DB;
use Plugins\G7\Builder\Support\LayoutSketch;

/**
 * Preset slots 1–4 — the four presets an admin may overwrite with a template layout.
 *
 * - Slot N starts as the bundled preset file `DEFAULTS[N]` ({@see PresetRegistry}). Overwriting stores one row in
 *   `builder_pages` (key `preset-N`, status `preset`); "Back to default" deletes that row. While a row exists the file
 *   is not read for that slot, so a plugin upgrade (new files) never replaces an overwritten slot.
 * - Every other query on `builder_pages` filters by status (`draft`, `published`, `meta`), and `preset-N` is neither
 *   `home` nor `embed-…`: slots never show up as templates, in page bodies or in the public page route.
 * - Row `config`: `{"label": the template's display name ('' = home), "from": template key, "page": sanitised layout}`.
 *   Slot writes are not kept in the history.
 */
final class PresetSlots
{
    public const STATUS = 'preset';

    public const KEY_PREFIX = 'preset-';

    /** Slot number => bundled default preset id */
    public const DEFAULTS = [1 => 'community', 2 => 'magazine', 3 => 'landing', 4 => 'portfolio'];

    private const PAGES = 'builder_pages';

    /** @var array<int, array<string, mixed>|null> read once per request */
    private array $rows = [];

    /**
     * A slot number from a request value: exactly one of the strings `1`–`4` (no spaces, signs or leading zeros).
     */
    public static function number(mixed $value): ?int
    {
        if (is_int($value)) {
            return isset(self::DEFAULTS[$value]) ? $value : null;
        }

        return is_string($value) && preg_match('/^[1234]$/', $value) === 1 ? (int) $value : null;
    }

    public static function key(int $slot): string
    {
        return self::KEY_PREFIX.$slot;
    }

    /**
     * The overwritten slot, or null when the slot holds its default.
     *
     * @return array{label: string, from: string, page: array<string, mixed>, hash: string, updated_at: string|null}|null
     */
    public function find(int $slot): ?array
    {
        if (! isset(self::DEFAULTS[$slot])) {
            return null;
        }
        if (array_key_exists($slot, $this->rows)) {
            return $this->rows[$slot];
        }

        $row = DB::table(self::PAGES)
            ->where('page_key', self::key($slot))
            ->where('status', self::STATUS)
            ->first(['config', 'updated_at']);
        $raw = $row === null ? null : (string) $row->config;
        $doc = $raw === null ? null : json_decode($raw, true);

        return $this->rows[$slot] = is_array($doc) && is_array($doc['page'] ?? null) ? [
            'label' => is_string($doc['label'] ?? null) ? $doc['label'] : '',
            'from' => is_string($doc['from'] ?? null) ? $doc['from'] : '',
            'page' => $doc['page'],
            // cache tag part: the stored text, so an overwrite never reuses older block data
            'hash' => substr(hash('sha256', (string) $raw), 0, 12),
            'updated_at' => $row->updated_at !== null ? (string) $row->updated_at : null,
        ] : null;
    }

    /**
     * Overwrites the slot (one row per slot; created or replaced).
     *
     * @param  array<string, mixed>  $page  sanitised layout
     */
    public function save(int $slot, array $page, string $label, string $from, int $schemaVersion, ?int $userId): void
    {
        $config = json_encode(['label' => $label, 'from' => $from, 'page' => $page], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $now = now();

        $where = ['page_key' => self::key($slot), 'status' => self::STATUS];
        $values = ['schema_version' => $schemaVersion, 'revision' => 0, 'config' => $config, 'updated_by' => $userId, 'updated_at' => $now];

        DB::transaction(static function () use ($where, $values, $now): void {
            $found = DB::table(self::PAGES)->where('page_key', $where['page_key'])->where('status', $where['status'])->lockForUpdate()->first(['id']);

            if ($found !== null) {
                DB::table(self::PAGES)->where('page_key', $where['page_key'])->where('status', $where['status'])->update($values);
            } else {
                DB::table(self::PAGES)->insert($where + $values + ['created_at' => $now]);
            }
        });
        unset($this->rows[$slot]);
    }

    /**
     * The four admin cards, slot order. An overwritten slot shows the template it came from (`name` = its label,
     * '' with `from: home` for home) and no description; a default slot shows the bundled file's name and description.
     *
     * @return list<array{slot: int, id: string, name: string, description: string, thumbnail: string, modified: bool, from: string, default_name: string, updated_at: string|null}>
     */
    public function cards(PresetRegistry $files): array
    {
        $out = [];

        foreach (self::DEFAULTS as $slot => $id) {
            $doc = $files->get($id);
            $row = $this->find($slot);
            $out[] = [
                'slot' => $slot,
                'id' => $id,
                'name' => $row !== null ? $row['label'] : (string) ($doc['name'] ?? $id),
                'description' => $row !== null ? '' : (string) ($doc['description'] ?? ''),
                'thumbnail' => (string) ($doc['thumbnail'] ?? ''),
                'modified' => $row !== null,
                'from' => $row['from'] ?? '',
                'default_name' => (string) ($doc['name'] ?? $id),
                'updated_at' => $row['updated_at'] ?? null,
                // structure sketch of the slot's current content (replaces the bundled picture files on the cards)
                'sketch' => LayoutSketch::of($row !== null ? $row['page'] : ($doc['page'] ?? null)),
            ];
        }

        return $out;
    }

    /**
     * Back to the bundled default (deletes the row).
     *
     * @return bool a row was there
     */
    public function reset(int $slot): bool
    {
        if (! isset(self::DEFAULTS[$slot])) {
            return false;
        }
        unset($this->rows[$slot]);

        return DB::table(self::PAGES)
            ->where('page_key', self::key($slot))
            ->where('status', self::STATUS)
            ->delete() > 0;
    }
}
