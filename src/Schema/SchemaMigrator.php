<?php

namespace Plugins\G7\Builder\Schema;

use Closure;

/**
 * Converts a layout to the current schema version — pure functions.
 *
 * The version is `_meta.version` (a whole number from 1 on). `$steps[N]` converts version N to N+1; the steps are applied
 * one after the other up to {@see CURRENT}, and a layout of that version passes as it is. No version, a newer one than
 * the current, or a missing step is an error (nothing is guessed).
 *
 * Version 2 (0.9.0): three widths ({@see WidthScheme}); its step also gets the key of the page the layout belongs to.
 * Stored rows are not rewritten: they are converted when read, and stored in the new form when saved again.
 */
final class SchemaMigrator
{
    /** The current schema version */
    public const CURRENT = 2;

    /** @var array<int, Closure(array<string, mixed>, ?string): array<string, mixed>> conversion of version N to N+1 */
    private array $steps;

    /**
     * @param  array<int, Closure(array<string, mixed>, ?string): array<string, mixed>>|null  $steps  given by tests (default: the steps below)
     */
    public function __construct(?array $steps = null, private readonly int $current = self::CURRENT)
    {
        $this->steps = $steps ?? self::defaultSteps();
    }

    /**
     * @return array<int, Closure(array<string, mixed>, ?string): array<string, mixed>>
     */
    public static function defaultSteps(): array
    {
        return [
            1 => static fn (array $doc, ?string $pageKey): array => WidthScheme::upgrade($doc, $pageKey),
        ];
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  string|null  $pageKey  the page the layout belongs to (null: none — e.g. a bundled preset file)
     * @return array{ok: bool, doc: array<string, mixed>, error: ?string, from: ?int}
     */
    public function migrate(array $doc, ?string $pageKey = null): array
    {
        $raw = is_array($doc['_meta'] ?? null) ? ($doc['_meta']['version'] ?? null) : null;

        if (is_string($raw) && preg_match('/^\d+$/', $raw) === 1) {
            $raw = (int) $raw;
        }

        if (! is_int($raw) || $raw < 1) {
            return ['ok' => false, 'doc' => $doc, 'error' => '판 번호(_meta.version)가 없거나 1 이상의 정수가 아닙니다.', 'from' => null];
        }

        if ($raw > $this->current) {
            return ['ok' => false, 'doc' => $doc, 'error' => "판 {$raw} 은 이 플러그인이 아는 판({$this->current})보다 새 판입니다.", 'from' => $raw];
        }

        $version = $raw;

        while ($version < $this->current) {
            $step = $this->steps[$version] ?? null;

            if ($step === null) {
                return ['ok' => false, 'doc' => $doc, 'error' => "판 {$version} → ".($version + 1).' 변환 단계가 없습니다.', 'from' => $raw];
            }

            $doc = $step($doc, $pageKey);
            $version++;
        }

        $doc['_meta'] = ['version' => $this->current];

        return ['ok' => true, 'doc' => $doc, 'error' => null, 'from' => $raw];
    }
}
