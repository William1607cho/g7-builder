<?php

namespace Plugins\G7\Builder\Support;

/**
 * The data of the two admin save answers (direct save, draft save) — built here so the fields can be checked without
 * HTTP. The fields they had before keep their names, values and order; `note_places` (where each save note points to,
 * {@see \Plugins\G7\Builder\Schema\SanitizeResult::notePlaces()}) comes after them.
 *
 * Admin answers only: the public page answers, the bot output and the previews are built elsewhere and never read this.
 */
final class SaveAnswer
{
    /**
     * @param  array<string, mixed>  $result  {@see PageEditor::saveDirect()} when ok
     * @param  list<mixed>  $places  the places it filled in
     * @return array{revision: mixed, config: mixed, notes: mixed, note_places: list<mixed>}
     */
    public static function direct(array $result, array $places): array
    {
        return ['revision' => $result['revision'], 'config' => $result['config'], 'notes' => $result['notes'], 'note_places' => array_values($places)];
    }

    /**
     * @param  array<string, mixed>  $result  {@see PageEditor::saveDraft()} when ok
     * @param  list<mixed>  $places  the places it filled in
     * @return array{config: mixed, notes: mixed, note_places: list<mixed>}
     */
    public static function draft(array $result, array $places): array
    {
        return ['config' => $result['config'], 'notes' => $result['notes'], 'note_places' => array_values($places)];
    }
}
