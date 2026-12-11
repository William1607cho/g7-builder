<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Store\PageStore;

/**
 * What the edit screen shows of a page: the draft or the published layout, always sanitized for that page, and how the
 * two stand to each other. Reads only ({@see PageEditor} writes).
 */
final class EditView
{
    private readonly DraftStatus $status;

    public function __construct(
        private readonly PageRepository $store,
        private readonly PageSanitizer $sanitizer,
    ) {
        $this->status = new DraftStatus($store, $sanitizer);
    }

    /**
     * The layout of draft editing: the draft, else a copy of the published layout in the same shape (not saved), else an
     * empty layout. `same_as_published`: the saved draft is the published layout (right after publishing, say).
     *
     * @return array{source: string, config: array<string, mixed>, revision: int, updated_at: string|null, same_as_published: bool}
     */
    public function draft(string $pageKey): array
    {
        return $this->draftView($pageKey, $this->status->same($pageKey, $this->store->pair($pageKey)));
    }

    /**
     * The edit screen's data for an edit mode ({@see EditMode}): direct edit shows the published layout (empty when none),
     * draft edit {@see draft()}. Added: whether a draft and a published layout exist, the revision the draft was based on
     * (`base_revision`), the published revision, and `stale` — the draft is based on another revision than the published
     * one, so publishing it would lose what was edited directly in between. A draft with no recorded base (0) is stale
     * only when its content differs from the published layout.
     *
     * @return array<string, mixed>
     */
    public function editing(string $pageKey, mixed $mode): array
    {
        $pair = $this->store->pair($pageKey);
        $hasDraft = $pair['draft'] !== null;
        $hasPublished = $pair['published'] !== null;
        $same = $this->status->same($pageKey, $pair);
        $mode = EditMode::resolve($mode, $hasDraft);

        return ($mode === EditMode::DIRECT ? $this->published($pageKey) : $this->draftView($pageKey, $same)) + [
            'mode' => $mode,
            'has_draft' => $hasDraft,
            'has_published' => $hasPublished,
            'base_revision' => $pair['draft']['revision'] ?? 0,
            'published_revision' => $pair['published']['revision'] ?? 0,
            'stale' => $hasDraft && $hasPublished && $pair['draft']['revision'] !== $pair['published']['revision']
                && ($pair['draft']['revision'] !== 0 || ! $same),
            // whatever the mode: a saved draft that differs from the published layout (the edit header's pill)
            'draft_pending' => $hasDraft && ! $same,
        ];
    }

    /**
     * @return array{source: string, config: array<string, mixed>, revision: int, updated_at: string|null, same_as_published: bool}
     */
    private function draftView(string $pageKey, bool $same): array
    {
        foreach ([PageStore::STATUS_DRAFT, PageStore::STATUS_PUBLISHED] as $status) {
            $row = $this->store->find($pageKey, $status);
            $config = $row === null ? null : $this->sanitizer->sanitize($row['config'], $pageKey)->config;

            if ($row !== null && $config !== null) {
                $published = $status === PageStore::STATUS_PUBLISHED;

                return self::view($status, $config, $published ? $row['revision'] : 0, $row['updated_at'] ?? null, $published || $same);
            }
        }

        return self::view('empty');
    }

    /**
     * @return array{source: string, config: array<string, mixed>, revision: int, updated_at: string|null, same_as_published: bool}
     */
    private function published(string $pageKey): array
    {
        $row = $this->store->find($pageKey, PageStore::STATUS_PUBLISHED);
        $config = $row === null ? null : $this->sanitizer->sanitize($row['config'], $pageKey)->config;

        if ($row === null || $config === null) {
            // a published row that cannot be sanitized: `invalid` (the editor blocks direct save instead of overwriting
            // it with the empty layout shown here)
            return self::view($row === null ? 'empty' : 'invalid');
        }

        return self::view(PageStore::STATUS_PUBLISHED, $config, $row['revision'], $row['updated_at'] ?? null, true);
    }

    /**
     * @param  array<string, mixed>|null  $config  null: the empty layout
     * @return array{source: string, config: array<string, mixed>, revision: int, updated_at: string|null, same_as_published: bool}
     */
    private static function view(string $source, ?array $config = null, int $revision = 0, ?string $updatedAt = null, bool $same = false): array
    {
        return ['source' => $source, 'config' => $config ?? PageEditor::emptyConfig(), 'revision' => $revision, 'updated_at' => $updatedAt, 'same_as_published' => $same];
    }
}
