<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SchemaMigrator;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Store\PageStore;

/**
 * The admin editing service — reading and saving the draft, direct saves, publishing, discarding the draft, the history
 * and its restore.
 *
 * - Every write stores only what the sanitizer ({@see PageSanitizer}) let through; when it refuses, nothing is written.
 * - The sanitizer always gets the page key (an older layout is converted for that page when read, and is stored in the
 *   new form when saved again).
 * - A restore goes into the **draft** only (nothing is published).
 * - The permission is decided by the route middleware (`permission:admin,g7-builder.pages.manage`), not again here.
 * - No HTTP or framework (the store and the invalidation are interfaces), so unit tests can put fakes in.
 */
final class PageEditor
{
    /** Most bytes of a layout: the body of a save request, and a file for `page-import` */
    public const MAX_BYTES = 1048576;

    /**
     * @param  IconFiles|null  $icons  uploaded icon files — restoring history drops addresses of icons deleted since
     * @param  ImageFiles|null  $images  uploaded image files — the same for image references
     */
    public function __construct(
        private readonly PageRepository $store,
        private readonly PageSanitizer $sanitizer,
        private readonly Invalidator $invalidator,
        private readonly ?IconFiles $icons = null,
        private readonly ?ImageFiles $images = null,
    ) {}

    /**
     * The draft to edit, else the published layout, else an empty one ({@see EditView::draft()}).
     *
     * @return array{source: string, config: array<string, mixed>, revision: int, updated_at: string|null, same_as_published: bool}
     */
    public function draft(string $pageKey): array
    {
        return (new EditView($this->store, $this->sanitizer))->draft($pageKey);
    }

    /**
     * The edit screen's data for an edit mode ({@see EditView::editing()}).
     *
     * @return array<string, mixed>
     */
    public function editing(string $pageKey, mixed $mode): array
    {
        return (new EditView($this->store, $this->sanitizer))->editing($pageKey, $mode);
    }

    /**
     * Direct edit: the same check as saving a draft, then straight into the published layout (the one before goes to the
     * history).
     *
     * `$notePlaces` (optional, filled in): one entry per note, its place in the saved layout or null
     * ({@see \Plugins\G7\Builder\Schema\SanitizeResult::notePlaces()}); empty when refused. The returned array is not changed by it.
     *
     * @param  list<array<string, mixed>|null>|null  $notePlaces
     * @return array{ok: bool, errors: list<string>, notes: list<string>, config: array<string, mixed>|null, revision: int}
     */
    public function saveDirect(string $pageKey, mixed $doc, ?int $userId, ?array &$notePlaces = null): array
    {
        $notePlaces = [];
        $result = $this->sanitizer->sanitize($doc, $pageKey);

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'errors' => $result->errors === [] ? ['invalid'] : $result->errors, 'notes' => [], 'config' => null, 'revision' => 0];
        }

        $revision = $this->store->publishDirect($pageKey, $result->config, SchemaMigrator::CURRENT, $userId);
        $this->invalidator->published($pageKey);
        $notePlaces = $result->notePlaces();

        return ['ok' => true, 'errors' => [], 'notes' => $result->notes, 'config' => $result->config, 'revision' => $revision];
    }

    /**
     * "Copy the template layout to the draft" — writes nothing when no layout is published.
     *
     * @return array{ok: bool, error: string|null, revision: int}
     */
    public function copyToDraft(string $pageKey, ?int $userId): array
    {
        $revision = $this->store->copyToDraft($pageKey, $userId);

        if ($revision === null) {
            return ['ok' => false, 'error' => 'no_published', 'revision' => 0];
        }

        // the copy is the stored text as it is (an old schema is converted when read, like the published layout)
        $this->invalidator->draftChanged($pageKey);

        return ['ok' => true, 'error' => null, 'revision' => $revision];
    }

    /**
     * Are two sanitized layouts the same? (compared as JSON — the sanitizer always writes the keys in one order)
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public static function sameConfig(array $a, array $b): bool
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        return json_encode($a, $flags) === json_encode($b, $flags);
    }

    /**
     * Template list status of a page ({@see DraftStatus::forList()}) — from its stored pair of rows when the caller has
     * read it already.
     *
     * @param  array{draft: array{revision: int, config: string}|null, published: array{revision: int, config: string}|null}|null  $pair
     * @return array{source: string, same_as_published: bool}
     */
    public function listStatus(string $pageKey, ?array $pair = null): array
    {
        return (new DraftStatus($this->store, $this->sanitizer))->forList($pageKey, $pair ?? $this->store->pair($pageKey));
    }

    /**
     * Saves the draft. `$shownRevision`: the published revision the editor showed — recorded as the base of a first draft.
     *
     * `$notePlaces`: as for {@see saveDirect()}.
     *
     * @param  list<array<string, mixed>|null>|null  $notePlaces
     * @return array{ok: bool, errors: list<string>, notes: list<string>, config: array<string, mixed>|null}
     */
    public function saveDraft(string $pageKey, mixed $doc, ?int $userId, ?int $shownRevision = null, ?array &$notePlaces = null): array
    {
        $notePlaces = [];
        $result = $this->sanitizer->sanitize($doc, $pageKey);

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'errors' => $result->errors, 'notes' => [], 'config' => null];
        }

        $this->store->saveDraft($pageKey, $result->config, SchemaMigrator::CURRENT, $userId, $shownRevision);
        $this->invalidator->draftChanged($pageKey);
        $notePlaces = $result->notePlaces();

        return ['ok' => true, 'errors' => [], 'notes' => $result->notes, 'config' => $result->config];
    }

    /**
     * Publishes the saved draft; the store moves the layout before into the history (the latest 5, of every kind).
     * `$shownRevision` (editor): the published revision the dialog was shown with. When the draft is based on another
     * revision than the current published one (direct edits in between would be lost) and the editor had not seen the
     * current one, nothing is written (`stale_changed`) — the editor reloads and shows the warning. null (artisan): as before.
     *
     * @return array{ok: bool, error: string|null, revision: int}
     */
    public function publish(string $pageKey, ?int $userId, ?int $shownRevision = null): array
    {
        $row = $this->store->find($pageKey, PageStore::STATUS_DRAFT);

        if ($row === null) {
            return ['ok' => false, 'error' => 'no_draft', 'revision' => 0];
        }

        if ($shownRevision !== null) {
            $pair = $this->store->pair($pageKey);
            $now = $pair['published']['revision'] ?? null;

            if ($now !== null && ($pair['draft']['revision'] ?? 0) !== $now && $shownRevision !== $now) {
                return ['ok' => false, 'error' => 'stale_changed', 'revision' => 0];
            }
        }

        $result = $this->sanitizer->sanitize($row['config'], $pageKey);

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'error' => 'invalid_draft', 'revision' => 0];
        }

        $revision = $this->store->publish($pageKey, $result->config, SchemaMigrator::CURRENT, $userId);
        $this->invalidator->published($pageKey);

        return ['ok' => true, 'error' => null, 'revision' => $revision];
    }

    /**
     * Deletes the draft only (the published layout and the history stay).
     *
     * @return int rows deleted (0 or 1)
     */
    public function discardDraft(string $pageKey): int
    {
        $deleted = $this->store->clear($pageKey, PageStore::STATUS_DRAFT);
        $this->invalidator->draftChanged($pageKey);

        return $deleted;
    }

    /**
     * @return list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null}>
     */
    public function history(string $pageKey): array
    {
        return $this->store->historyList($pageKey);
    }

    /**
     * Brings one history entry back into the draft (nothing is published).
     *
     * @return array{ok: bool, error: string|null, revision: int}
     */
    public function restoreToDraft(string $pageKey, int $historyId, ?int $userId): array
    {
        $row = $this->store->historyFind($pageKey, $historyId);

        if ($row === null) {
            return ['ok' => false, 'error' => 'history_not_found', 'revision' => 0];
        }

        $result = $this->sanitizer->sanitize($row['config'], $pageKey);

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'error' => 'invalid_history', 'revision' => 0];
        }

        // an icon deleted since that history was written: its item shows its name (address emptied)
        $config = $this->icons === null ? $result->config : IconRef::dropMissing($result->config, $this->icons->exists(...));
        // the same for an uploaded image deleted since: its place shows the empty image note (reference emptied)
        if ($this->images !== null) {
            $config = ImageRef::dropMissing($config, $this->images->exists(...));
        }

        // the restored draft replaces the draft — based on the published revision now
        $this->store->replaceDraft($pageKey, $config, SchemaMigrator::CURRENT, $userId);
        $this->invalidator->draftChanged($pageKey);

        return ['ok' => true, 'error' => null, 'revision' => $row['revision']];
    }

    /**
     * @return array{_meta: array{version: int}, sections: list<never>}
     */
    public static function emptyConfig(): array
    {
        return ['_meta' => ['version' => SchemaMigrator::CURRENT], 'sections' => []];
    }
}
