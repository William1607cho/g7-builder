<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Store\PageStore;

/**
 * "Is the saved draft the same as the published layout?" without sanitizing both for every template.
 *
 * The draft row records the published revision it was based on ({@see \Plugins\G7\Builder\Store\PageDrafts}):
 *   base ≠ published revision → not the same (the published layout moved since, or the draft came from another base)
 *   base = published revision  → same when the stored layouts are the same string (no decode, no sanitize);
 *                                another string (sanitizer change, key order) → sanitize both and compare
 *   base 0 — old draft rows with no record → the old way: sanitize both and compare
 */
final class DraftStatus
{
    public function __construct(
        private readonly PageRepository $store,
        private readonly PageSanitizer $sanitizer,
    ) {}

    /**
     * List entry status in the {@see TemplateStatus::draftPending()} shape.
     *
     * @param  array{draft: array{revision: int, config: string}|null, published: array{revision: int, config: string}|null}  $pair
     * @return array{source: string, same_as_published: bool}
     */
    public function forList(string $pageKey, array $pair): array
    {
        if ($pair['draft'] === null) {
            return $pair['published'] === null
                ? ['source' => 'empty', 'same_as_published' => false]
                : ['source' => PageStore::STATUS_PUBLISHED, 'same_as_published' => true];
        }

        return ['source' => PageStore::STATUS_DRAFT, 'same_as_published' => $this->same($pageKey, $pair)];
    }

    /**
     * @param  array{draft: array{revision: int, config: string}|null, published: array{revision: int, config: string}|null}  $pair
     */
    public function same(string $pageKey, array $pair): bool
    {
        if ($pair['draft'] === null || $pair['published'] === null) {
            return false;
        }

        if ($pair['draft']['revision'] > 0) {
            if ($pair['draft']['revision'] !== $pair['published']['revision']) {
                return false;
            }

            if ($pair['draft']['config'] === $pair['published']['config']) {
                return true;
            }
        }

        // old draft row (no base revision), or same revision with another stored string: sanitize both, compare
        $draft = $this->sanitized($pageKey, PageStore::STATUS_DRAFT);
        $published = $this->sanitized($pageKey, PageStore::STATUS_PUBLISHED);

        return $draft !== null && $published !== null && PageEditor::sameConfig($draft, $published);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function sanitized(string $pageKey, string $status): ?array
    {
        $row = $this->store->find($pageKey, $status);
        $result = $row === null ? null : $this->sanitizer->sanitize($row['config'], $pageKey);

        return ($result !== null && $result->ok) ? $result->config : null;
    }
}
