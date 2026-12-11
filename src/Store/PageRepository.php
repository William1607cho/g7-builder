<?php

namespace Plugins\G7\Builder\Store;

/**
 * The store of the page layouts as the editing service knows it (unit tests put a fake in); {@see PageStore} is the one
 * real implementation. Every `$config` given to it has been sanitized.
 */
interface PageRepository
{
    /**
     * @return array{config: array<string, mixed>, revision: int, schema_version: int, updated_at: string|null}|null
     */
    public function find(string $pageKey, string $status): ?array;

    /**
     * @param  array<string, mixed>  $config
     * @param  int|null  $baseRevision  the published revision the editor showed (first draft save only; null = published now)
     */
    public function saveDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId, ?int $baseRevision = null): void;

    /**
     * @param  array<string, mixed>  $config
     * @return int the new published revision
     */
    public function publish(string $pageKey, array $config, int $schemaVersion, ?int $userId): int;

    /**
     * @return int rows deleted (0 or 1)
     */
    public function clear(string $pageKey, string $status): int;

    /**
     * The history entries, latest first — times, editor id and revision (no layouts).
     *
     * @return list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null}>
     */
    public function historyList(string $pageKey): array;

    /**
     * Applies a preset to the draft in one transaction: the current layout goes into the history (`preset_backup`), then
     * the draft is written. The published layout is not changed.
     *
     * @param  array<string, mixed>  $config
     * @return int|null history id of the backup (null: there was nothing to back up)
     */
    public function applyPreset(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $presetId): ?int;

    /**
     * A direct save: like publishing, but the published layout before it goes into the history as `direct_backup` and the
     * draft stays as it is.
     *
     * @param  array<string, mixed>  $config
     * @return int the new published revision
     */
    public function publishDirect(string $pageKey, array $config, int $schemaVersion, ?int $userId): int;

    /**
     * Replaces the whole draft (a restore, say) — based on the published revision now.
     *
     * @param  array<string, mixed>  $config
     */
    public function replaceDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId): void;

    /** Copies the published layout to the draft; gives its revision (null: nothing is published) */
    public function copyToDraft(string $pageKey, ?int $userId): ?int;

    /**
     * Revision and stored layout string of the draft and of the published layout (not decoded, not sanitized).
     *
     * @return array{draft: array{revision: int, config: string}|null, published: array{revision: int, config: string}|null}
     */
    public function pair(string $pageKey): array;

    /**
     * The layout of one history entry.
     *
     * @return array{config: array<string, mixed>, revision: int, schema_version: int}|null
     */
    public function historyFind(string $pageKey, int $historyId): ?array;
}
