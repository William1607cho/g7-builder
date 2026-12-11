<?php

namespace Plugins\G7\Builder\Schema;

/**
 * What the sanitizer gives back: the sanitized layout and its notes, or the errors (and no layout).
 */
final class SanitizeResult
{
    /**
     * @param  array<string, mixed>|null  $config
     * @param  list<string>  $errors
     * @param  list<string>  $notes
     */
    private function __construct(
        public readonly bool $ok,
        public readonly ?array $config,
        public readonly array $errors,
        public readonly array $notes,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $notes
     */
    public static function ok(array $config, array $notes = []): self
    {
        return new self(true, $config, [], $notes);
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
