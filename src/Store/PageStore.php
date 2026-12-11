<?php

namespace Plugins\G7\Builder\Store;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Page layout store — `builder_pages` (one row per page key and status) and `builder_page_history`.
 *
 * - Reads always carry a `status` condition. No raw SQL (query builder only, no table alias).
 * - Publishing keeps the previous published layout in history; version numbers only grow ({@see PageRevisions}).
 * - History kinds `publish`, `preset_backup`, `direct_backup` — rows handled by {@see PageHistory}. `import_backup` rows
 *   come from 0.11.0 and older only; they are still listed and exported.
 * - The draft row and the version it is based on (`revision`) are written by {@see PageDrafts}.
 */
final class PageStore implements PageRepository
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const KIND_PUBLISH = 'publish';

    public const KIND_PRESET_BACKUP = 'preset_backup';

    public const KIND_IMPORT_BACKUP = 'import_backup';

    /** The published layout just before a direct save */
    public const KIND_DIRECT_BACKUP = 'direct_backup';

    /** History rows kept per page, of every kind together */
    public const HISTORY_TOTAL = 5;

    private const PAGES = 'builder_pages';

    private ?PageHistory $history = null;

    private ?PageDrafts $drafts = null;

    /**
     * @return array{config: array<string, mixed>, revision: int, schema_version: int, updated_at: string|null}|null
     */
    public function find(string $pageKey, string $status): ?array
    {
        $this->assertStatus($status);

        $row = DB::table(self::PAGES)
            ->where('page_key', $pageKey)
            ->where('status', $status)
            ->first(['config', 'revision', 'schema_version', 'updated_at']);

        if ($row === null) {
            return null;
        }

        return [
            'config' => $this->decode($row->config),
            'revision' => (int) $row->revision,
            'schema_version' => (int) $row->schema_version,
            'updated_at' => $row->updated_at !== null ? (string) $row->updated_at : null,
        ];
    }

    /**
     * History list — times, editor id, version number, kind and preset id only (no layout body), newest first
     * ({@see PageHistory::list()}).
     *
     * @return list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null, kind: string, preset: string|null}>
     */
    public function historyList(string $pageKey): array
    {
        return $this->history()->list($pageKey);
    }

    /**
     * The newest backup history id (null when none) — for the artisan export. "Before a preset" by default; "before an
     * import" can be asked for too.
     */
    public function latestBackupId(string $pageKey, string $kind = self::KIND_PRESET_BACKUP): ?int
    {
        return $this->history()->latestBackupId($pageKey, $kind);
    }

    /**
     * Applies a preset to the draft — one transaction:
     *   1. back up the current layout (the draft if there is one, else the published layout, else no backup) — a
     *      `preset_backup` row with marker and time in the history table
     *   2. write the cleaned preset layout to the **draft**
     *   3. leave the published layout alone
     * If 1 fails, 2 does not happen (exception → the whole transaction rolls back).
     *
     * @param  array<string, mixed>  $config  cleaned preset layout (board slugs resolved)
     * @return int|null backup history id (null when there was nothing to back up)
     */
    public function applyPreset(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $presetId): ?int
    {
        return $this->drafts()->backupThenReplace($this->history(), $pageKey, $this->encode($config), $schemaVersion, $userId, self::KIND_PRESET_BACKUP, $presetId);
    }

    /**
     * @return array{config: array<string, mixed>, revision: int, schema_version: int}|null
     */
    public function historyFind(string $pageKey, int $historyId): ?array
    {
        return $this->history()->find($pageKey, $historyId);
    }

    /**
     * Inserts or updates the draft row (an edit save — the version the draft is based on: {@see PageDrafts::write()}).
     *
     * @param  array<string, mixed>  $config  cleaned layout
     */
    public function saveDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId, ?int $baseRevision = null): void
    {
        $this->drafts()->write($pageKey, $this->encode($config), $schemaVersion, $userId, false, $baseRevision);
    }

    /** Replaces the whole draft (preset, restore, import — based on the current published version) */
    public function replaceDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId): void
    {
        $this->drafts()->write($pageKey, $this->encode($config), $schemaVersion, $userId, true);
    }

    /** Copies the published layout to the draft (the published version, or null without one) */
    public function copyToDraft(string $pageKey, ?int $userId): ?int
    {
        return $this->drafts()->copyFromPublished($pageKey, $userId);
    }

    /** Version numbers and stored layout strings of the draft and the published layout (not decoded) */
    public function pair(string $pageKey): array
    {
        return $this->drafts()->pair($pageKey);
    }

    /**
     * Publishes — the previous published layout moves to history; the new version number is also the draft's base.
     *
     * @param  array<string, mixed>  $config  cleaned layout
     * @return int the new published version number
     */
    public function publish(string $pageKey, array $config, int $schemaVersion, ?int $userId): int
    {
        return $this->publishAs($pageKey, $config, $schemaVersion, $userId, self::KIND_PUBLISH);
    }

    /** Direct-edit save — like publishing; the published layout just before goes to `direct_backup` history, the draft stays */
    public function publishDirect(string $pageKey, array $config, int $schemaVersion, ?int $userId): int
    {
        return $this->publishAs($pageKey, $config, $schemaVersion, $userId, self::KIND_DIRECT_BACKUP);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function publishAs(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $kind): int
    {
        return DB::transaction(function () use ($pageKey, $config, $schemaVersion, $userId, $kind): int {
            $now = now();

            $current = DB::table(self::PAGES)
                ->where('page_key', $pageKey)
                ->where('status', self::STATUS_PUBLISHED)
                ->lockForUpdate()
                ->first(['id', 'revision', 'schema_version', 'config', 'updated_by', 'updated_at']);

            $next = (new PageRevisions)->next($pageKey);

            if ($current !== null) {
                $this->history()->insert($pageKey, $current, (int) $current->revision, $now, $kind, null);

                DB::table(self::PAGES)
                    ->where('id', $current->id)
                    ->where('status', self::STATUS_PUBLISHED)
                    ->update([
                        'schema_version' => $schemaVersion,
                        'revision' => $next,
                        'config' => $this->encode($config),
                        'updated_by' => $userId,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table(self::PAGES)->insert([
                    'page_key' => $pageKey,
                    'status' => self::STATUS_PUBLISHED,
                    'schema_version' => $schemaVersion,
                    'revision' => $next,
                    'config' => $this->encode($config),
                    'updated_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($kind === self::KIND_PUBLISH) {
                $this->drafts()->syncAfterPublish($pageKey, $next);
            }

            $this->history()->prune($pageKey);

            return $next;
        });
    }

    /**
     * Deletes only the row of that status; history is kept. Before the published row goes, its version number is
     * remembered ({@see PageRevisions}).
     *
     * @return int rows deleted (0 or 1)
     */
    public function clear(string $pageKey, string $status): int
    {
        $this->assertStatus($status);

        return DB::transaction(function () use ($pageKey, $status): int {
            $query = static fn () => DB::table(self::PAGES)->where('page_key', $pageKey)->where('status', $status);

            if ($status === self::STATUS_PUBLISHED) {
                $row = $query()->lockForUpdate()->first(['revision']);
                (new PageRevisions)->remember($pageKey, $row === null ? 0 : (int) $row->revision);
            }

            return $query()->delete();
        });
    }

    /**
     * History row count (for reports).
     */
    public function historyCount(string $pageKey): int
    {
        return $this->history()->count($pageKey);
    }

    private function history(): PageHistory
    {
        return $this->history ??= new PageHistory;
    }

    private function drafts(): PageDrafts
    {
        return $this->drafts ??= new PageDrafts;
    }

    private function assertStatus(string $status): void
    {
        if ($status !== self::STATUS_DRAFT && $status !== self::STATUS_PUBLISHED) {
            throw new RuntimeException('상태는 draft 또는 published 입니다.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $raw): array
    {
        $config = json_decode((string) $raw, true);

        return is_array($config) ? $config : [];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function encode(array $config): string
    {
        return json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
