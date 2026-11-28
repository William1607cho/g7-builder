<?php

namespace Plugins\G7\Builder\Import;

use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SchemaMigrator;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\Invalidator;
use Plugins\G7\Builder\Support\PresetApplier;
use Plugins\G7\Builder\Support\PageKeys;

/**
 * home-widgets 구성 가져오기(1e, 명령서 4-2) — 정리({@see HomeWidgetsLayout}) → 변환({@see HomeWidgetsConverter})
 * → **관리자 저장과 같은 정제기**({@see PageSanitizer}: HTML 정제·링크 검사기·반복 칸·섹션 50·블록 200) → (선택) 초안 쓰기.
 *
 * - 기본은 쓰기 0: 결과와 보고서만 돌려준다.
 * - `apply` 면 페이지 `home` 의 **초안에만** 쓴다. 쓰기 전 지금 구성을 이력 「가져오기 전 백업」으로 남기고, 백업이 실패하면
 *   쓰지 않는다(한 트랜잭션, {@see PageStore::applyImport()}). 게시하지 않는다.
 * - 정제기를 건너뛰는 길은 없다 — 정제에 실패하면(상한 초과 등) 쓰지 않는다.
 * - 보고서에는 이름·건수·게시판 id 만 싣는다(제목·HTML 원문·게시글 내용 없음).
 */
final class HomeWidgetsImporter
{
    public const MAX_BYTES = 1048576;

    public const MAX_DEPTH = 32;

    /** 이력 표식(원천) */
    public const SOURCE = 'home-widgets';

    /** 입력 상태(1e-2, 4-3) — 저장 구성을 읽음 / 저장 구성 없음·형식 틀림이라 원본 기본 구성 / `--from-file` */
    public const STATE_STORED = 'stored';

    public const STATE_DEFAULTS = 'defaults';

    public const STATE_FILE = 'file';

    /** `--apply` 결과(보고서 `apply` 칸) */
    public const APPLY_WRITTEN = '초안에 씀';

    public const APPLY_UNCHANGED = '변화 없음';

    public const APPLY_REFUSED_DEFAULTS = '거부(기본 구성)';

    public function __construct(
        private readonly PageSanitizer $sanitizer,
        private readonly PageStore $store,
        private readonly Invalidator $invalidator,
    ) {}

    /**
     * `--from-file` 읽기 — 절대경로·일반 파일·크기 1MB·JSON 깊이 32. 설정 파일 전체(`{home_layout: …}`)를 줘도 그 칸만 쓴다.
     *
     * @return array{ok: bool, raw: mixed, error: string|null}
     */
    public static function readFile(string $path): array
    {
        if (! str_starts_with($path, '/') || ! is_file($path) || ! is_readable($path)) {
            return ['ok' => false, 'raw' => null, 'error' => '읽을 수 있는 절대경로 파일이 아닙니다.'];
        }

        $size = filesize($path);
        if ($size === false || $size > self::MAX_BYTES) {
            return ['ok' => false, 'raw' => null, 'error' => '파일이 너무 큽니다(상한 '.self::MAX_BYTES.'바이트).'];
        }

        return self::decode((string) file_get_contents($path, false, null, 0, self::MAX_BYTES + 1));
    }

    /**
     * @return array{ok: bool, raw: mixed, error: string|null}
     */
    public static function decode(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            return ['ok' => false, 'raw' => null, 'error' => '입력이 너무 큽니다(상한 '.self::MAX_BYTES.'바이트).'];
        }

        try {
            $raw = json_decode($json, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            // 1e-3(4-4): 예외 메시지 대신 JSON 오류 코드만
            return ['ok' => false, 'raw' => null, 'error' => 'JSON 을 읽지 못했습니다(형식 또는 깊이 상한 '.self::MAX_DEPTH.', 오류 코드 '.(int) $e->getCode().').'];
        }

        if (is_array($raw) && array_key_exists('home_layout', $raw)) {
            $raw = $raw['home_layout'];
        }

        return ['ok' => true, 'raw' => $raw, 'error' => null];
    }

    /**
     * 입력 상태 — 정리 결과가 기본 구성이면(원값 없음·형식 틀림) 원천과 관계없이 `defaults`, 아니면 원천(`stored`·`file`).
     */
    public static function inputState(string $normalizedState, string $source): string
    {
        if ($normalizedState === self::STATE_DEFAULTS) {
            return self::STATE_DEFAULTS;
        }

        return $source === self::STATE_FILE ? self::STATE_FILE : self::STATE_STORED;
    }

    /**
     * 두 구성이 같은가 — 객체 칸의 순서만 무시하고(목록 순서·값·타입은 그대로) 비교한다. 순수 함수.
     *
     * @param  array<mixed>  $a
     * @param  array<mixed>  $b
     */
    public static function sameConfig(array $a, array $b): bool
    {
        return self::canonical($a) === self::canonical($b);
    }

    /**
     * @param  mixed  $raw  `home_layout` 원값(없으면 null — 원본처럼 기본 구성)
     * @param  string  $source  보고용 원천 이름(`stored`·`file`)
     * @param  list<int>|null  $activeBoardIds  활성 게시판 id(모르면 null — 없는 게시판 참조를 세지 않는다)
     * @param  bool  $allowDefaults  입력 상태가 `defaults` 여도 `--apply` 를 받는다(1e-2, 4-3 — 일부러 기본 구성을 넣을 때만)
     * @param  array<string, int>  $idBySlug  `--apply` 때 게시판 slug 표식을 풀 slug => id(1e-2, 4-4 #7 — 프리셋 적용과 같은 함수)
     * @param  (\Closure(array<string, mixed>, array<string, mixed>): void)|null  $beforeWrite  1e-3(4-3): 초안에 쓰기 직전에 (보고서, 쓸 구성)으로
     *         부른다 — 명령이 인코딩 등 실패할 수 있는 일을 미리 해 본다. 예외를 던지면 쓰지 않는다(예외는 그대로 올라감).
     * @return array{ok: bool, report: array<string, mixed>, result: array<string, mixed>|null}
     */
    public function run(mixed $raw, string $source, ?array $activeBoardIds, bool $apply, ?int $userId, bool $allowDefaults = false, array $idBySlug = [], ?\Closure $beforeWrite = null): array
    {
        $layout = new HomeWidgetsLayout;
        $normalized = $layout->normalize($raw);
        $converted = HomeWidgetsConverter::convert($normalized);
        $result = $this->sanitizer->sanitize($converted['doc']);

        $report = [
            'source' => $source,
            'state' => self::inputState($normalized['state'], $source),
            'widgets' => $converted['widgets'],
            'notes' => $layout->notes + $converted['notes'],
            // 1e-2(4-4 #8): 상한 판정은 정제기에 넣은 변환 결과의 실제 수로(실패 경로에도 같은 칸)
            'limits' => self::limits($converted['doc']),
        ];

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'report' => $report + ['errors' => $result->errors, 'written' => false], 'result' => null];
        }

        $config = $result->config;
        // 1e-2 검토 F1 처리(2차, 1e-4)
        if ($report['state'] !== self::STATE_DEFAULTS && ImportDefaults::matches($config, ImportDefaults::baseline($this->sanitizer), $idBySlug)) {
            $report['state'] = self::STATE_DEFAULTS;
            $report['notes']['결과 = 원본 기본 구성'] = 1;
        }
        $report += ImportReport::compare($converted['doc'], $config, $activeBoardIds) + [
            'sanitizer_notes' => count($result->notes),
            'sections' => count($config['sections']),
            'blocks' => $result->blockCount(),
            'written' => false,
        ];

        if (! $apply) {
            return ['ok' => true, 'report' => $report, 'result' => $config];
        }

        return $this->applyToDraft($config, $report, $userId, $allowDefaults, $idBySlug, $beforeWrite);
    }

    /**
     * 상한 칸 — 정제기 상한과 변환 결과의 실제 섹션·블록 수, 넘었는가. 순수 함수.
     *
     * @param  array<string, mixed>  $doc  변환 결과(정제 전)
     * @return array{sections: int, blocks: int, input_sections: int, input_blocks: int, exceeded: bool}
     */
    public static function limits(array $doc): array
    {
        $sections = is_array($doc['sections'] ?? null) ? $doc['sections'] : [];
        $blocks = 0;
        foreach ($sections as $section) {
            foreach (is_array($section['columns'] ?? null) ? $section['columns'] : [] as $column) {
                $blocks += is_array($column['blocks'] ?? null) ? count($column['blocks']) : 0;
            }
        }

        return [
            'sections' => PageSanitizer::MAX_SECTIONS,
            'blocks' => PageSanitizer::MAX_BLOCKS,
            'input_sections' => count($sections),
            'input_blocks' => $blocks,
            'exceeded' => count($sections) > PageSanitizer::MAX_SECTIONS || $blocks > PageSanitizer::MAX_BLOCKS,
        ];
    }

    /**
     * 구성 안에 남은 게시판 slug 표식(`{only, [], slug}`)의 slug 목록 — 순수 함수.
     *
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    public static function slugMarkers(array $config): array
    {
        $out = [];
        foreach ($config['sections'] ?? [] as $section) {
            foreach ($section['columns'] ?? [] as $column) {
                foreach ($column['blocks'] ?? [] as $block) {
                    $boards = $block['props']['boards'] ?? null;
                    if (is_array($boards) && ($boards['mode'] ?? '') === 'only' && ($boards['ids'] ?? []) === [] && is_string($boards['slug'] ?? null)) {
                        $out[] = $boards['slug'];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * `--apply` — 기본 구성 거부(4-3 #4) → slug 표식 풀기(4-4 #7) → 같은 구성 건너뜀(4-3 #3) → 백업 뒤 초안.
     *
     * @param  array<string, mixed>  $config  정제된 구성
     * @param  array<string, mixed>  $report
     * @param  array<string, int>  $idBySlug
     * @return array{ok: bool, report: array<string, mixed>, result: array<string, mixed>|null}
     */
    private function applyToDraft(array $config, array $report, ?int $userId, bool $allowDefaults, array $idBySlug, ?\Closure $beforeWrite): array
    {
        if ($report['state'] === self::STATE_DEFAULTS && ! $allowDefaults) {
            $report['apply'] = self::APPLY_REFUSED_DEFAULTS;
            $report['errors'] = ['저장 구성이 없거나 형식이 틀려 원본 기본 구성이 되었습니다 — 초안에 쓰지 않았습니다(일부러 넣으려면 --allow-defaults).'];

            return ['ok' => false, 'report' => $report, 'result' => $config];
        }

        // 프리셋 「초안에 적용」과 같은 함수로 slug 표식을 id 로 푼다. 풀 수 없으면 표식을 그대로 두고 보고한다(표시 때도 없으면 빈 목록).
        $before = count(self::slugMarkers($config));
        $config = PresetApplier::resolveSlugs($config, $idBySlug);
        $left = self::slugMarkers($config);
        $report['slugs'] = ['resolved' => $before - count($left), 'unresolved' => array_values(array_unique($left))];
        if ($beforeWrite !== null) {
            $beforeWrite($report, $config);
        }

        // 1e-3(4-2): 「변화 없음」 비교는 초안 쓰기와 같은 트랜잭션에서 초안 행을 잠근 뒤(PageStore::applyImport) — 판(schema_version)도 비교한다.
        $unchanged = static fn (array $draft, mixed $draftSchema): bool => self::sameSchema($draftSchema, SchemaMigrator::CURRENT) && self::sameConfig($draft, $config);
        $backupId = $this->store->applyImport(PageKeys::HOME, $config, SchemaMigrator::CURRENT, $userId, self::SOURCE, $unchanged);
        if ($backupId === false) {
            $report['apply'] = self::APPLY_UNCHANGED;

            return ['ok' => true, 'report' => $report, 'result' => $config];
        }

        $this->invalidator->draftChanged(PageKeys::HOME);
        $report['written'] = true;
        $report['backup_id'] = $backupId;
        $report['apply'] = self::APPLY_WRITTEN;

        return ['ok' => true, 'report' => $report, 'result' => $config];
    }

    /**
     * 저장된 판(schema_version 원값)이 지금 판과 같은가(1e-3, 4-2). 정수, 또는 DB 드라이버가 돌려주는 숫자 문자열만 값으로 본다.
     * null·칸 없음·빈 문자열·실수·그 밖의 값은 「다름」(건너뛰지 않는 쪽). 순수 함수.
     */
    public static function sameSchema(mixed $stored, int $current): bool
    {
        if (is_string($stored) && preg_match('/^\d{1,9}$/', $stored) === 1) {
            $stored = (int) $stored;
        }

        return is_int($stored) && $stored === $current;
    }

    /** 객체(연관 배열) 칸만 키 순으로 — 목록은 순서 그대로 */
    private static function canonical(mixed $value): string
    {
        return json_encode(self::sorted($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $out = array_map(self::sorted(...), $value);
        if (! array_is_list($out)) {
            ksort($out, SORT_STRING);
        }

        return $out;
    }
}
