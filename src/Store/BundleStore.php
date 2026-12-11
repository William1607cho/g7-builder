<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;
use Plugins\G7\Builder\Support\PageKeys;

/**
 * The templates (`embed-<name>`) — one row each in `builder_pages` with `status = meta`.
 *
 * - A template exists when its key has a `meta` row. Its draft, published layout and history are the `draft` and
 *   `published` rows of the same key and the history table, as for home.
 * - The `config` of a `meta` row is `{"label": <display name>}` and nothing else; revision 0, schema version 1.
 * - Home has no `meta` row (it always exists; its display name is a text of the admin language file).
 * - Every other query ({@see PageStore}) filters by `draft` or `published`, so it never reads these rows.
 * - The name (the key) never changes: there is no method for it, because older versions of a page body hold its code.
 * - Query builder only (no raw SQL, no table aliases).
 */
final class BundleStore
{
    public const STATUS_META = 'meta';

    /** Most templates there may be (checked on the server) */
    public const MAX_BUNDLES = 50;

    public const META_SCHEMA = 1;

    private const PAGES = 'builder_pages';

    public function exists(string $pageKey): bool
    {
        if (! PageKeys::isEmbed($pageKey)) {
            return false;
        }

        return DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', self::STATUS_META)
            ->first(['id']) !== null;
    }

    /**
     * Which of these keys are templates — one query for all of them (a page body may hold several codes).
     *
     * @param  list<string>  $pageKeys
     * @return list<string>  the keys that have a template row
     */
    public function existingAmong(array $pageKeys): array
    {
        $keys = array_values(array_unique(array_filter($pageKeys, static fn (mixed $k): bool => PageKeys::isEmbed($k))));
        if ($keys === []) {
            return [];
        }

        $found = DB::table(self::PAGES)
            ->whereIn('page_key', $keys)
            ->where('status', self::STATUS_META)
            ->pluck('page_key')
            ->all();

        return array_values(array_intersect($keys, array_map('strval', $found)));
    }

    public function count(): int
    {
        return DB::table(self::PAGES)->where('status', self::STATUS_META)->count();
    }

    /**
     * Makes a template (one transaction: the limit is looked at, then the row is put in).
     *
     * @return string `created` / `exists` (the name is taken) / `limit` / `invalid` (a malformed key)
     */
    public function create(string $pageKey, string $label, ?int $userId): string
    {
        if (! PageKeys::isEmbed($pageKey)) {
            return 'invalid';
        }

        return DB::transaction(function () use ($pageKey, $label, $userId): string {
            $rows = DB::table(self::PAGES)
                ->where('status', self::STATUS_META)
                ->lockForUpdate()
                ->get(['page_key']);
            $keys = [];

            foreach ($rows as $row) {
                $keys[] = (string) $row->page_key;
            }

            if (in_array($pageKey, $keys, true)) {
                return 'exists';
            }

            if (count($keys) >= self::MAX_BUNDLES) {
                return 'limit';
            }

            // a new template always starts empty: rows left under its key (by a write that overlapped the delete of an
            // earlier one) go first, so an old published layout never shows again
            DB::table(PageHistory::TABLE)->where('page_key', $pageKey)->delete();
            DB::table(self::PAGES)->where('page_key', $pageKey)->delete();

            $now = now();
            DB::table(self::PAGES)->insert([
                'page_key' => $pageKey,
                'status' => self::STATUS_META,
                'schema_version' => self::META_SCHEMA,
                'revision' => 0,
                'config' => self::encodeLabel($label),
                'updated_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return 'created';
        });
    }

    /** The display name (null: no such template) */
    public function label(string $pageKey): ?string
    {
        $row = DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', self::STATUS_META)
            ->first(['config']);

        return $row === null ? null : self::decodeLabel($row->config);
    }

    /**
     * Changes the display name (the key stays).
     *
     * @return bool was there such a template?
     */
    public function setLabel(string $pageKey, string $label, ?int $userId): bool
    {
        if (! PageKeys::isEmbed($pageKey)) {
            return false;
        }

        return DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', self::STATUS_META)
            ->update(['config' => self::encodeLabel($label), 'updated_by' => $userId, 'updated_at' => now()]) > 0;
    }

    /**
     * Home first, then the templates by key — with what their `published` row says: published or not, when, revision.
     *
     * @return list<array{key: string, name: string|null, label: string|null, home: bool, published: bool, published_at: string|null, revision: int}>
     */
    public function all(): array
    {
        $rows = DB::table(self::PAGES)
            ->whereIn('status', [self::STATUS_META, PageStore::STATUS_PUBLISHED])
            ->get(['page_key', 'status', 'config', 'revision', 'updated_at']);
        $labels = [];
        $published = [];

        foreach ($rows as $row) {
            $key = (string) $row->page_key;

            if ($row->status === self::STATUS_META && PageKeys::isEmbed($key)) {
                $labels[$key] = self::decodeLabel($row->config);
            } elseif ($row->status === PageStore::STATUS_PUBLISHED) {
                $published[$key] = ['at' => $row->updated_at !== null ? (string) $row->updated_at : null, 'revision' => (int) $row->revision];
            }
        }

        ksort($labels, SORT_STRING);
        $out = [self::entry(PageKeys::HOME, null, $published[PageKeys::HOME] ?? null)];

        foreach ($labels as $key => $label) {
            $out[] = self::entry($key, $label, $published[$key] ?? null);
        }

        return $out;
    }

    /**
     * Deletes a template: its record, draft, published layout and history in one transaction. Not home, nor a malformed key.
     *
     * @return array{pages: int, history: int}|null rows deleted (null: no such template, or a key that cannot be deleted)
     */
    public function delete(string $pageKey): ?array
    {
        if (! PageKeys::isEmbed($pageKey)) {
            return null;
        }

        return DB::transaction(function () use ($pageKey): ?array {
            $meta = DB::table(self::PAGES)
                ->where('page_key', $pageKey)
                ->where('status', self::STATUS_META)
                ->lockForUpdate()
                ->first(['id']);

            if ($meta === null) {
                return null;
            }

            $history = DB::table(PageHistory::TABLE)->where('page_key', $pageKey)->delete();
            $pages = DB::table(self::PAGES)->where('page_key', $pageKey)->delete();

            return ['pages' => $pages, 'history' => $history];
        });
    }

    /**
     * @param  array{at: string|null, revision: int}|null  $published
     * @return array{key: string, name: string|null, label: string|null, home: bool, published: bool, published_at: string|null, revision: int}
     */
    private static function entry(string $key, ?string $label, ?array $published): array
    {
        return [
            'key' => $key,
            'name' => PageKeys::name($key),
            'label' => $label,
            'home' => PageKeys::isHome($key),
            'published' => $published !== null,
            'published_at' => $published['at'] ?? null,
            'revision' => $published['revision'] ?? 0,
        ];
    }

    private static function encodeLabel(string $label): string
    {
        return json_encode(['label' => $label], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function decodeLabel(mixed $raw): string
    {
        $doc = json_decode((string) $raw, true);

        return is_array($doc) && is_string($doc['label'] ?? null) ? $doc['label'] : '';
    }
}
