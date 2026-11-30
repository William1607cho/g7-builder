<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Store\PageStore;

/**
 * Admin template list status (0.8.0): "published", "draft pending", "not published".
 *
 * A draft counts as pending only when a saved draft exists and differs from the published layout
 * ({@see PageEditor::draft()} `same_as_published`). Missing, null or empty values count as "none".
 * Pure: the caller passes the draft summary it already loaded.
 */
final class TemplateStatus
{
    /**
     * @param  array<string, mixed>  $draft  {@see PageEditor::draft()} result
     */
    public static function draftPending(array $draft): bool
    {
        return ($draft['source'] ?? null) === PageStore::STATUS_DRAFT && ($draft['same_as_published'] ?? false) !== true;
    }

    /**
     * Adds `draft_pending` to a list entry and gives the home entry its display name (the server language string).
     *
     * @param  array<string, mixed>  $entry  {@see \Plugins\G7\Builder\Store\BundleStore::all()} row
     * @param  array<string, mixed>  $draft  {@see PageEditor::draft()} result for the same key
     * @return array<string, mixed>
     */
    public static function decorate(array $entry, array $draft, string $homeLabel): array
    {
        if (($entry['home'] ?? false) === true) {
            $entry['label'] = $homeLabel;
        }

        $entry['draft_pending'] = self::draftPending($draft);

        return $entry;
    }
}
