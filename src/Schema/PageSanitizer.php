<?php

namespace Plugins\G7\Builder\Schema;

/**
 * 페이지 구성(스키마 판 2) 검증·정제 — 순수 함수(HTTP·DB 없음). 판 1 구성은 먼저 판 변환기를 지난다.
 *
 * 형태:
 *   { "_meta": {"version": 2},
 *     "sections": [ { "id", "settings": {background, padding, width, hide_mobile, [border_*]},
 *                     "columns": [ { "id", "width", "blocks": [ { "id", "type", "props": {…} } ] } ] } ],
 *     ["options": {[hide_page_title]}] }   template settings ({@see TemplateOptions}), kept only when given
 *
 * 규칙
 * - **거부(오류, 아무것도 쓰지 않음)**: 최상위가 객체가 아님, 판 번호 문제, `sections` 가 목록이 아님,
 *   섹션 50개 초과, 열 수가 1~4 밖, 블록 합계 200개 초과.
 * - **정제(경고만 남기고 계속)**: 모르는 키는 버린다(은퇴한 섹션 칸 {@see SectionSettings::RETIRED} 은 경고 없이). 허용 목록 밖 값은 기본값으로 바꾼다. 문자열은 일반 텍스트로
 *   맞춘다({@see PlainText}). 등록되지 않은 블록 종류·객체가 아닌 섹션·열·블록은 버린다. 형식이 틀리거나 겹친 id 는
 *   자리 기반 id(`s1`, `s1-c2`, `s1-c2-b3`)로 바꾼다.
 */
final class PageSanitizer
{
    public const MAX_SECTIONS = 50;

    public const MAX_BLOCKS = 200;

    public const MIN_COLUMNS = 1;

    public const MAX_COLUMNS = 4;

    private const ID_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,39}$/';

    /** 거부 주소 안내 문구(관리자 화면이 저장 결과 notes 로 보인다) */
    public const REJECTED_LINK = '허용되지 않는 주소라 비웠습니다.';

    private const COLUMN_FIELDS = [
        'width' => ['kind' => 'int', 'min' => 1, 'max' => self::MAX_COLUMNS, 'default' => 1],
    ];

    /** @var array<string, true> 이번 정제에서 쓴 id */
    private array $usedIds = [];

    /** @var list<string> */
    private array $notes = [];

    public function __construct(
        private readonly BlockRegistry $blocks,
        private readonly SchemaMigrator $migrator = new SchemaMigrator,
    ) {}

    /**
     * @param  mixed  $doc  JSON 을 연관 배열로 디코드한 값
     * @param  string|null  $pageKey  구성이 속한 페이지(옛 판 변환의 맥락, {@see WidthScheme}) — 저장된 줄·가져올 파일은 반드시 준다
     */
    public function sanitize(mixed $doc, ?string $pageKey = null): SanitizeResult
    {
        $this->usedIds = [];
        $this->notes = [];

        if (! is_array($doc) || ($doc !== [] && array_is_list($doc))) {
            return SanitizeResult::fail(['최상위가 객체가 아닙니다.']);
        }

        $migrated = $this->migrator->migrate($doc, $pageKey);

        if (! $migrated['ok']) {
            return SanitizeResult::fail([(string) $migrated['error']]);
        }

        $doc = $migrated['doc'];

        foreach (array_keys($doc) as $key) {
            if ($key !== '_meta' && $key !== 'sections' && $key !== TemplateOptions::KEY) {
                $this->notes[] = "모르는 최상위 키를 버렸습니다: {$key}";
            }
        }

        $options = $this->options($doc);
        $sections = $doc['sections'] ?? [];

        if (! is_array($sections) || ! array_is_list($sections)) {
            return SanitizeResult::fail(['sections 가 목록이 아닙니다.']);
        }

        if (count($sections) > self::MAX_SECTIONS) {
            return SanitizeResult::fail(['섹션이 '.count($sections).'개로 상한('.self::MAX_SECTIONS.')을 넘었습니다.']);
        }

        $errors = [];
        $out = [];
        $blockTotal = 0;

        foreach ($sections as $i => $section) {
            $pos = 's'.($i + 1);

            if (! is_array($section) || ($section !== [] && array_is_list($section))) {
                $this->notes[] = "{$pos}: 객체가 아닌 섹션을 버렸습니다.";

                continue;
            }

            $clean = $this->section($section, $pos, $errors, $blockTotal);

            if ($clean !== null) {
                $out[] = $clean;
            }
        }

        if ($blockTotal > self::MAX_BLOCKS) {
            $errors[] = '블록이 '.$blockTotal.'개로 상한('.self::MAX_BLOCKS.')을 넘었습니다.';
        }

        if ($errors !== []) {
            return SanitizeResult::fail($errors);
        }

        $config = [
            '_meta' => ['version' => SchemaMigrator::CURRENT],
            'sections' => $out,
        ];

        if ($options !== []) {
            // template settings only when given — layouts without them keep their exact stored form
            $config[TemplateOptions::KEY] = $options;
        }

        return SanitizeResult::ok($config, $this->notes);
    }

    /**
     * Template settings ({@see TemplateOptions}): only the fields given are kept; not an object → dropped with a note.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    private function options(array $doc): array
    {
        if (! array_key_exists(TemplateOptions::KEY, $doc)) {
            return [];
        }

        $value = $doc[TemplateOptions::KEY];

        // an empty JSON object decodes to [] — that is an empty object, not a list
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            $this->notes[] = '템플릿 설정(options)이 객체가 아니라 버렸습니다.';

            return [];
        }

        $this->noteUnknownKeys($value, array_keys(TemplateOptions::fields()), TemplateOptions::KEY);

        return FieldSanitizer::sanitizeAll(TemplateOptions::fields(), $value);
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  list<string>  $errors
     * @return array<string, mixed>|null
     */
    private function section(array $section, string $pos, array &$errors, int &$blockTotal): ?array
    {
        $this->noteUnknownKeys($section, ['id', 'settings', 'columns'], $pos);

        $id = $this->claimId($section['id'] ?? null, $pos);
        $settings = FieldSanitizer::sanitizeAll(SectionSettings::fields(), $section['settings'] ?? []);
        // optional fields (block border) stay out unless given — older layouts keep their exact stored form
        foreach (SectionSettings::OPTIONAL as $optional) {
            if (! is_array($section['settings'] ?? null) || ! array_key_exists($optional, $section['settings'])) {
                unset($settings[$optional]);
            }
        }

        if (is_array($section['settings'] ?? null)) {
            // retired fields are left out quietly (not read, no note)
            $this->noteUnknownKeys($section['settings'], [...array_keys(SectionSettings::fields()), ...SectionSettings::RETIRED], "{$pos}.settings");
        }

        $columns = $section['columns'] ?? null;

        if (! is_array($columns) || ! array_is_list($columns)) {
            $errors[] = "{$pos}: columns 가 목록이 아닙니다.";

            return null;
        }

        $count = count($columns);

        if ($count < self::MIN_COLUMNS || $count > self::MAX_COLUMNS) {
            $errors[] = "{$pos}: 열이 {$count}개입니다(허용 ".self::MIN_COLUMNS.'~'.self::MAX_COLUMNS.').';

            return null;
        }

        $outColumns = [];

        foreach ($columns as $j => $column) {
            $cpos = "{$pos}-c".($j + 1);

            if (! is_array($column) || ($column !== [] && array_is_list($column))) {
                // 열 수를 지키려고 빈 열로 바꾼다(버리면 열 수가 달라진다).
                $this->notes[] = "{$cpos}: 객체가 아닌 열을 빈 열로 바꿨습니다.";
                $column = [];
            }

            $outColumns[] = $this->column($column, $cpos, $blockTotal);
        }

        return [
            'id' => $id,
            'settings' => $settings,
            'columns' => $outColumns,
        ];
    }

    /**
     * @param  array<string, mixed>  $column
     * @return array<string, mixed>
     */
    private function column(array $column, string $pos, int &$blockTotal): array
    {
        $this->noteUnknownKeys($column, ['id', 'width', 'blocks'], $pos);

        $id = $this->claimId($column['id'] ?? null, $pos);
        $width = FieldSanitizer::sanitizeAll(self::COLUMN_FIELDS, $column)['width'];
        $blocks = $column['blocks'] ?? [];

        if (! is_array($blocks) || ! array_is_list($blocks)) {
            $this->notes[] = "{$pos}: blocks 가 목록이 아니라 비웠습니다.";
            $blocks = [];
        }

        $out = [];

        foreach ($blocks as $k => $block) {
            $bpos = "{$pos}-b".($k + 1);
            $clean = $this->block($block, $bpos);

            if ($clean !== null) {
                $out[] = $clean;
                $blockTotal++;
            }
        }

        return [
            'id' => $id,
            'width' => $width,
            'blocks' => $out,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function block(mixed $block, string $pos): ?array
    {
        if (! is_array($block) || ($block !== [] && array_is_list($block))) {
            $this->notes[] = "{$pos}: 객체가 아닌 블록을 버렸습니다.";

            return null;
        }

        $type = $block['type'] ?? null;

        if (! is_string($type) || ! $this->blocks->has($type)) {
            $label = is_string($type) ? PlainText::singleLine($type, 32) : gettype($type);
            $this->notes[] = "{$pos}: 등록되지 않은 블록 종류를 버렸습니다: {$label}";

            return null;
        }

        $this->noteUnknownKeys($block, ['id', 'type', 'props'], $pos);

        $fields = $this->blocks->get($type)->fields();

        if (is_array($block['props'] ?? null)) {
            $this->noteUnknownKeys($block['props'], array_keys($fields), "{$pos}.props");
        }

        // 1d-1(4-4): 허용되지 않는 주소는 빈 값으로 저장하고 관리자 화면에 안내한다
        foreach (FieldSanitizer::rejectedLinks($fields, $block['props'] ?? []) as $where) {
            $this->notes[] = "{$pos}.props.{$where}: ".self::REJECTED_LINK;
        }

        return [
            'id' => $this->claimId($block['id'] ?? null, $pos),
            'type' => $type,
            'props' => FieldSanitizer::sanitizeAll($fields, $block['props'] ?? []),
        ];
    }

    /**
     * 쓸 수 있는 id 면 그대로, 아니면(형식 틀림·겹침) 자리 기반 id 를 준다.
     */
    private function claimId(mixed $id, string $pos): string
    {
        if (is_string($id) && preg_match(self::ID_PATTERN, $id) === 1 && ! isset($this->usedIds[$id])) {
            $this->usedIds[$id] = true;

            return $id;
        }

        if ($id !== null) {
            $this->notes[] = "{$pos}: id 를 자리 기반 id 로 바꿨습니다(형식 틀림 또는 겹침).";
        }

        $candidate = $pos;

        while (isset($this->usedIds[$candidate])) {
            $candidate .= 'x';
        }

        $this->usedIds[$candidate] = true;

        return $candidate;
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @param  list<string>  $known
     */
    private function noteUnknownKeys(array $value, array $known, string $pos): void
    {
        foreach (array_keys($value) as $key) {
            if (! in_array($key, $known, true)) {
                $label = PlainText::singleLine((string) $key, 40);
                $this->notes[] = "{$pos}: 모르는 키를 버렸습니다: {$label}";
            }
        }
    }
}
