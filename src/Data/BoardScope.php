<?php

namespace Plugins\G7\Builder\Data;

/**
 * The set of boards one block uses — a plain class.
 * Taken from the g7-home-widgets v0.5.0 board scope class (copied; only the namespace changed — absorbed, no runtime
 * call to that plugin).
 *
 * - `all`: every readable board
 * - `only`: readable ∩ the chosen list
 * - `exclude`: readable − the chosen list (new boards are included automatically)
 *
 * The readable list is the core `BoardService::getReadableActiveBoards()` result as it is — this class makes no
 * permission decision. Settings can only narrow what is shown, never widen permissions.
 */
final class BoardScope
{
    /** @var array<int, array{id: int, slug: string, name: string}> id => board */
    private array $readable = [];

    /**
     * @param  iterable<array{id: int, slug: string, name: string}>  $readable  readable active boards (core order)
     */
    public function __construct(iterable $readable)
    {
        foreach ($readable as $board) {
            $this->readable[(int) $board['id']] = [
                'id' => (int) $board['id'],
                'slug' => (string) $board['slug'],
                'name' => (string) $board['name'],
            ];
        }
    }

    /**
     * The boards actually used, from the block setting `boards` (core order kept).
     *
     * An id outside the readable list never comes out, whatever the mode.
     *
     * @param  array{mode?: string, ids?: array<int, int>}  $boards  the cleaned choice
     * @return array<int, array{id: int, slug: string, name: string}>
     */
    public function resolve(array $boards): array
    {
        $mode = $boards['mode'] ?? 'all';
        $ids = array_fill_keys(array_map('intval', $boards['ids'] ?? []), true);

        // default board slug marker — "only + nothing chosen + slug" becomes the one readable board with that slug (the
        // same place as `idBySlug(notice)` in home-widgets 0.5.0 `HomeLayoutService::build()`); none → empty, as there
        if ($mode === 'only' && $ids === [] && is_string($boards['slug'] ?? null)) {
            $id = $this->idBySlug($boards['slug']);
            $ids = $id === null ? [] : [$id => true];
        }

        $out = [];
        foreach ($this->readable as $id => $board) {
            if ($mode === 'only' && ! isset($ids[$id])) {
                continue;
            }
            if ($mode === 'exclude' && isset($ids[$id])) {
                continue;
            }
            $out[] = $board;
        }

        return $out;
    }

    /**
     * The id of the readable board with this slug (as `BoardScope::idBySlug()` in home-widgets v0.5.0).
     */
    public function idBySlug(string $slug): ?int
    {
        foreach ($this->readable as $id => $board) {
            if ($board['slug'] === $slug) {
                return $id;
            }
        }

        return null;
    }
}
