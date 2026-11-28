<?php

namespace Plugins\G7\Builder\Schema;

/**
 * 정제 결과 — 성공이면 정제된 구성과 경고, 실패면 오류 목록(구성 없음).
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
     * 정제된 구성의 블록 합계(실패면 0).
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
