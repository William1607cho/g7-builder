<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Page layout (schema version 2) check and clean-up — pure functions (no HTTP or DB). A version 1 layout goes through the
 * version converter first.
 *
 * Shape:
 *   { "_meta": {"version": 2},
 *     "sections": [ { "id", ["name"], "settings": {background, padding, width, hide_mobile, [border_*]},
 *                     "columns": [ { "id", "width", "blocks": [ { "id", "type", "props": {…} } ] } ] } ],
 *     ["options": {[hide_page_title]}] }   template settings ({@see TemplateOptions}), kept only when given
 *
 * Rules
 * - **Refused (an error, nothing is written)**: the top is not an object, a version problem, `sections` is not a list,
 *   more than 50 sections, a column count outside 1–4, more than 200 blocks in all.
 * - **Cleaned (a note is kept and it goes on)**: unknown keys are dropped (retired section fields
 *   {@see SectionSettings::RETIRED} without a note). Values off the allow list become the default. Strings are made plain
 *   text ({@see PlainText}). Unregistered block types and sections, columns or blocks that are not objects are dropped.
 *   An id of the wrong shape or a repeated one becomes a place-based id (`s1`, `s1-c2`, `s1-c2-b3`).
 */
final class PageSanitizer
{
    public const MAX_SECTIONS = 50;

    public const MAX_BLOCKS = 200;

    public const MIN_COLUMNS = 1;

    public const MAX_COLUMNS = 4;

    /**
     * 1.1.0: section name (admin edit screen only — the screen data never carries it), in characters. Kept in history,
     * exports and preset slots like the rest of the stored layout.
     */
    public const SECTION_NAME_MAX = 30;

    private const ID_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,39}$/D';

    /** Note for a refused address (the admin screen shows it from the save result's notes) */
    public const REJECTED_LINK = '허용되지 않는 주소라 비웠습니다.';

    private const COLUMN_FIELDS = [
        'width' => ['kind' => 'int', 'min' => 1, 'max' => self::MAX_COLUMNS, 'default' => 1],
    ];

    /** @var array<string, true> ids used in this clean-up */
    private array $usedIds = [];

    /** @var list<string> */
    private array $notes = [];

    /** @var array<int, array{section: int, column: int, block: string, field: string, item: int|null, item_field: string|null}> note number => place */
    private array $places = [];

    /** place of the section being cleaned in the output (sections dropped before it are not counted) */
    private int $sectionAt = 0;

    /** place of the column being cleaned in its section (columns are never dropped) */
    private int $columnAt = 0;

    public function __construct(
        private readonly BlockRegistry $blocks,
        private readonly SchemaMigrator $migrator = new SchemaMigrator,
    ) {}

    /**
     * @param  mixed  $doc  the JSON decoded to an associative array
     * @param  string|null  $pageKey  the page the layout belongs to (context of an older version's conversion, {@see WidthScheme}) — always given for stored rows and imported files
     */
    public function sanitize(mixed $doc, ?string $pageKey = null): SanitizeResult
    {
        $this->usedIds = [];
        $this->notes = [];
        $this->places = [];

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
        $out = $this->sections($sections, $errors);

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

        return SanitizeResult::ok($config, $this->notes, $this->places);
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
     * @param  list<mixed>  $sections
     * @param  list<string>  $errors
     * @return list<array<string, mixed>>
     */
    private function sections(array $sections, array &$errors): array
    {
        $out = [];
        $blockTotal = 0;

        foreach ($sections as $i => $section) {
            $pos = 's'.($i + 1);

            if (! is_array($section) || ($section !== [] && array_is_list($section))) {
                $this->notes[] = "{$pos}: 객체가 아닌 섹션을 버렸습니다.";

                continue;
            }

            $this->sectionAt = count($out);
            $clean = $this->section($section, $pos, $errors, $blockTotal);

            if ($clean !== null) {
                $out[] = $clean;
            }
        }

        if ($blockTotal > self::MAX_BLOCKS) {
            $errors[] = '블록이 '.$blockTotal.'개로 상한('.self::MAX_BLOCKS.')을 넘었습니다.';
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  list<string>  $errors
     * @return array<string, mixed>|null
     */
    private function section(array $section, string $pos, array &$errors, int &$blockTotal): ?array
    {
        $this->noteUnknownKeys($section, ['id', 'name', 'settings', 'columns'], $pos);

        $id = $this->claimId($section['id'] ?? null, $pos);
        // 1.1.0: the section's name for the admin edit screen — single-line plain text; empty → no key
        $name = PlainText::singleLine($section['name'] ?? null, self::SECTION_NAME_MAX);
        // optional fields (block border) stay out unless given — the field flag, the same way as block fields
        $settings = FieldSanitizer::sanitizeAll(SectionSettings::fields(), $section['settings'] ?? []);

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
                // becomes an empty column to keep the column count (dropping it would change the count)
                $this->notes[] = "{$cpos}: 객체가 아닌 열을 빈 열로 바꿨습니다.";
                $column = [];
            }

            $this->columnAt = $j;
            $outColumns[] = $this->column($column, $cpos, $blockTotal);
        }

        // a section without a name keeps its exact stored form (the key only when there is a name)
        return [
            'id' => $id,
            ...($name !== '' ? ['name' => $name] : []),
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

        // an address that is not allowed is stored empty and the admin screen is told (with the field's place)
        $rejected = [];

        foreach (FieldSanitizer::rejectedLinks($fields, $block['props'] ?? []) as $where) {
            $rejected[count($this->notes)] = $where;
            $this->notes[] = "{$pos}.props.{$where}: ".self::REJECTED_LINK;
        }

        // the id after the notes above, as before (a changed id's note comes after them)
        $id = $this->claimId($block['id'] ?? null, $pos);

        foreach ($rejected as $note => $where) {
            $this->places[$note] = $this->place($id, $where, $block['props'] ?? []);
        }

        return [
            'id' => $id,
            'type' => $type,
            'props' => FieldSanitizer::sanitizeAll($fields, $block['props'] ?? []),
        ];
    }

    /**
     * Where an emptied address is in the sanitized layout. `$where` is `field` or `field[number].item field`
     * ({@see FieldSanitizer::rejectedLinks()}); the number counts the items given, so the items the clean-up drops before
     * it (not objects, {@see FieldSanitizer::items()}) are taken off to get its place in the saved list.
     *
     * @return array{section: int, column: int, block: string, field: string, item: int|null, item_field: string|null}
     */
    private function place(string $blockId, string $where, mixed $props): array
    {
        $field = $where;
        $item = null;
        $itemField = null;

        if (preg_match('/^([^\[\]]+)\[(\d+)\]\.(.+)$/D', $where, $m) === 1) {
            $field = $m[1];
            $itemField = $m[3];
            $given = is_array($props) && is_array($props[$field] ?? null) ? array_slice($props[$field], 0, (int) $m[2]) : [];
            $item = count(array_filter($given, static fn (mixed $x): bool => is_array($x) && ($x === [] || ! array_is_list($x))));
        }

        return ['section' => $this->sectionAt, 'column' => $this->columnAt, 'block' => $blockId, 'field' => $field, 'item' => $item, 'item_field' => $itemField];
    }

    /**
     * A usable id as it is, otherwise (wrong shape or repeated) a place-based id.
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
