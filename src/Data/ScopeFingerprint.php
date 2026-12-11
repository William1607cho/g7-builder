<?php

namespace Plugins\G7\Builder\Data;

/**
 * Permission range fingerprint — pure functions.
 *
 * Lets signed-in users share block data cache only with users of the same permission range. The input is the per-user
 * factors the core gives as values ({@see CoreScopeFacts::collect()}); no personal identifier (user id, email,
 * token) is taken.
 *
 * Input fields (all integer lists of board ids or role ids):
 * - `list`, `read`: boards with list or read permission (the core 7.2.0 user screens use `posts.read` for both — the
 *   same values come)
 * - `read_role`, `read_self`: boards whose read range is "owner role" or "own posts" (the rest are "all")
 * - `roles`: my role ids, only when there is at least one owner-role range (else an empty list)
 * - `secret_all`, `secret_role`, `secret_self`: boards with secret post read permission, by effective range
 * - `manager`: boards with board manager permission
 *
 * Fingerprint = sha256 of the JSON of the fixed field order and sorted lists, the first 32 hex characters. A missing
 * field or a value that is not an integer list gives null (no fingerprint → the cache is skipped). The fingerprint
 * source (JSON) is never kept anywhere.
 */
final class ScopeFingerprint
{
    /** Raised when the fields change (so old fingerprints never mix in) */
    public const VERSION = 1;

    public const LENGTH = 32;

    /** Fixed field order */
    public const FIELDS = ['list', 'read', 'read_role', 'read_self', 'roles', 'secret_all', 'secret_role', 'secret_self', 'manager'];

    /**
     * @param  array<string, mixed>  $facts
     */
    public static function of(array $facts): ?string
    {
        $canonical = self::canonical($facts);

        return $canonical === null ? null : substr(hash('sha256', $canonical), 0, self::LENGTH);
    }

    /**
     * The JSON in the fixed order (public for tests — never written to logs).
     *
     * @param  array<string, mixed>  $facts
     */
    public static function canonical(array $facts): ?string
    {
        $out = ['v' => self::VERSION];

        foreach (self::FIELDS as $field) {
            $ids = self::ids($facts[$field] ?? null);
            if ($ids === null) {
                return null;
            }
            $out[$field] = $ids;
        }

        return json_encode($out, JSON_THROW_ON_ERROR);
    }

    /**
     * Boards whose read range is "own posts" — their result splits by user id, so their recent posts skip the cache.
     *
     * @param  array<string, mixed>|null  $facts
     * @return array<int, true>
     */
    public static function selfBoards(?array $facts): array
    {
        $ids = self::ids($facts['read_self'] ?? null) ?? [];

        return array_fill_keys($ids, true);
    }

    /**
     * Positive integer list → sorted, duplicates removed. null when it is not a list or holds a non-integer.
     *
     * @return list<int>|null
     */
    private static function ids(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $out = [];
        foreach ($value as $id) {
            if (! is_int($id) || $id < 1) {
                return null;
            }
            $out[$id] = $id;
        }
        sort($out);

        return array_values($out);
    }
}
