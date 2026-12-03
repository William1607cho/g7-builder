<?php

namespace Plugins\G7\Builder\Schema;

use Closure;

/**
 * 구성 스키마 판 변환기 — 순수 함수.
 *
 * 판 번호는 `_meta.version`(1 이상의 정수)이다. 판 N 에서 N+1 로 바꾸는 단계를 `$steps[N]` 에 두고,
 * 지금 판({@see CURRENT})에 이를 때까지 차례로 적용한다. 지금 판이면 그대로 통과한다.
 * 판 번호가 없거나, 지금 판보다 크거나, 단계가 빠져 있으면 오류다(추측해서 고치지 않는다).
 *
 * 0.9.0: 판 2 — 폭 세 단계({@see WidthScheme}). 단계는 구성이 속한 페이지 키(맥락)를 함께 받는다.
 * 저장된 줄은 고치지 않고 읽을 때 바꾸며, 다시 저장하면 새 판으로 기록된다.
 */
final class SchemaMigrator
{
    /** 지금 스키마 판 */
    public const CURRENT = 2;

    /** @var array<int, Closure(array<string, mixed>, ?string): array<string, mixed>> 판 N → N+1 변환 */
    private array $steps;

    /**
     * @param  array<int, Closure(array<string, mixed>, ?string): array<string, mixed>>|null  $steps  시험용 주입(없으면 기본 단계)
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
