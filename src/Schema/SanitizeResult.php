<?php

namespace Plugins\G7\Builder\Schema;

/**
 * What the sanitizer gives back: the sanitized layout and its notes, or the errors (and no layout).
 *
 * A note may come with a place in the sanitized layout (an address field that was emptied) — the admin screen opens
 * that block and moves to that field after a save ({@see notePlaces()}).
 */
final class SanitizeResult
{
    /**
     * @param  array<string, mixed>|null  $config
     * @param  list<string>  $errors
     * @param  list<string>  $notes
     * @param  array<int, array{section: int, column: int, block: string, field: string, item: int|null, item_field: string|null}>  $places  note number => place
     */
    private function __construct(
        public readonly bool $ok,
        public readonly ?array $config,
        public readonly array $errors,
        public readonly array $notes,
        private readonly array $places = [],
    ) {}

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $notes
     * @param  array<int, array{section: int, column: int, block: string, field: string, item: int|null, item_field: string|null}>  $places  note number => place (notes without a place are left out)
     */
    public static function ok(array $config, array $notes = [], array $places = []): self
    {
        return new self(true, $config, [], $notes, $places);
    }

    /**
     * One entry per note, in the order of the notes: the place it is about, or null.
     *
     * Place: `section` and `column` count from 0 in the sanitized layout, `block` is the block's id there, `field` the
     * block field; for an item of a list field `item` (from 0, in the sanitized list) and `item_field`, else null.
     *
     * @return list<array{section: int, column: int, block: string, field: string, item: int|null, item_field: string|null}|null>
     */
    public function notePlaces(): array
    {
        $out = [];

        foreach (array_keys($this->notes) as $i) {
            $out[] = $this->places[$i] ?? null;
        }

        return $out;
    }

    /**
     * @param  list<string>  $errors
     */
    public static function fail(array $errors): self
    {
        return new self(false, null, $errors, []);
    }

    /**
     * Blocks in the sanitized layout (0 after a failure).
     */
    public function blockCount(): int
    {
        $total = 0;

        foreach ($this->config['sections'] ?? [] as $section) {
            foreach ($section['columns'] as $column) {
                $total += count($column['blocks']);
            }
        }

        return $total;
    }
}
