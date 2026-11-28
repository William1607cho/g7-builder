<?php

namespace Plugins\G7\Builder\Import;

/**
 * home-widgets 0.5.0 홈 섹션 설정(`home_layout`) 정리 규칙의 사본 — 순수 함수(DB·코어 없음, 1e).
 * 원본: g7-home-widgets v0.5.0 `src/Home/HomeLayoutSettings.php`(정리·기본값)와 `src/Home/Widgets/*Widget.php`
 * (`defaults()`·`limitRange()`·`normalize()`). home-widgets 클래스를 부르지 않는다(런타임 의존 없음).
 *
 * 원본과 다른 점(가져오기용 — 「몰래 바꾸지 않는다」):
 * - 알 수 없는 위젯 종류는 원본처럼 그 자리 기본 종류로 바꾸지 않고 **버린다**(보고서에 남긴다).
 * - 원본이 조용히 고친 값(개수 범위·단 수·방식 등)과 버린 칸을 {@see self::$notes} 에 이름·건수로 남긴다(값은 남기지 않는다).
 * - 기본값의 공지 티커 게시판은 숫자 id 대신 slug 표식(`notice`)으로 둔다 — 빌더가 표시 때 열람 가능 게시판에서 푼다
 *   (원본 `HomeLayoutService::build()` 의 `idBySlug('notice')` 와 같은 결과).
 */
final class HomeWidgetsLayout
{
    public const SECTION_COUNT = 5;

    public const TITLE_MAX = 60;

    public const HTML_MAX = 20000;

    public const MAX_BOARD_IDS = 500;

    public const MODES = ['all', 'only', 'exclude'];

    public const PERIODS = ['week', 'month', 'year'];

    /** 원본 위젯 등록 순서·기본값·개수 범위 */
    public const TYPES = [
        'recent' => ['limit' => 10, 'range' => [1, 20], 'boards' => ['mode' => 'exclude', 'ids' => []]],
        'popular' => ['limit' => 10, 'range' => [1, 20], 'boards' => ['mode' => 'exclude', 'ids' => []]],
        'ticker' => ['limit' => 5, 'range' => [1, 20], 'boards' => ['mode' => 'only', 'ids' => []]],
        'html' => ['limit' => 1, 'range' => [1, 1], 'boards' => ['mode' => 'all', 'ids' => []]],
        'gallery' => ['limit' => 8, 'range' => [1, 20], 'boards' => ['mode' => 'exclude', 'ids' => []]],
        'webzine' => ['limit' => 5, 'range' => [1, 20], 'boards' => ['mode' => 'exclude', 'ids' => []]],
    ];

    /** 칸 하나의 원본 키(공통 + 종류 전용) */
    private const COL_KEYS = ['type', 'title', 'icon', 'limit', 'boards', 'period', 'html'];

    public const NOTICE_SLUG = 'notice';

    /** @var array<string, int> 이름 => 건수 */
    public array $notes = [];

    /**
     * 원값을 정리한 섹션 5개. 칸은 정리된 칸이거나, 알 수 없는 종류면 `['type' => null, 'raw_type' => …]`.
     *
     * @return array{state: string, extra_sections: int, sections: list<array{enabled: bool, columns: int, cols: list<array<string, mixed>>}>}
     */
    public function normalize(mixed $raw): array
    {
        $this->notes = [];
        $defaults = self::defaults();

        if (! is_array($raw) || ! is_array($raw['sections'] ?? null)) {
            $this->note('원값 없음 또는 형식 틀림 → 원본 기본 구성');

            return ['state' => 'defaults', 'extra_sections' => 0, 'sections' => $defaults];
        }

        $sections = [];
        for ($i = 0; $i < self::SECTION_COUNT; $i++) {
            $in = $raw['sections'][$i] ?? null;
            if (! is_array($in)) {
                $this->note('섹션 원값 없음 → 그 자리 기본 섹션');
                $sections[] = $defaults[$i];

                continue;
            }
            $sections[] = $this->section($in, $defaults[$i]);
        }

        $extra = max(0, count($raw['sections']) - self::SECTION_COUNT);
        if ($extra > 0) {
            $this->note('섹션 6번째부터(원본도 읽지 않음) 버림', $extra);
        }

        // 1e-2 검토 F1 처리(1e-3)
        if (HomeWidgetsImporter::sameConfig($sections, $defaults)) {
            $this->note('정리 결과 = 원본 기본 구성');

            return ['state' => 'defaults', 'extra_sections' => $extra, 'sections' => $defaults];
        }

        return ['state' => 'stored', 'extra_sections' => $extra, 'sections' => $sections];
    }

    /**
     * 원본 `HomeLayoutSettings::defaults()` — 1번 2단 최근글·인기글, 2번 1단 공지 티커, 3~5번 끔.
     *
     * @return list<array{enabled: bool, columns: int, cols: list<array<string, mixed>>}>
     */
    public static function defaults(): array
    {
        $ticker = self::defaultCol('ticker');
        $ticker['boards'] = ['mode' => 'only', 'ids' => [], 'slug' => self::NOTICE_SLUG];
        $off = ['enabled' => false, 'columns' => 1, 'cols' => [self::defaultCol('recent')]];

        return [
            ['enabled' => true, 'columns' => 2, 'cols' => [self::defaultCol('recent'), self::defaultCol('popular')]],
            ['enabled' => true, 'columns' => 1, 'cols' => [$ticker]],
            $off,
            $off,
            $off,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultCol(string $type): array
    {
        $t = self::TYPES[$type];
        $col = ['type' => $type, 'title' => '', 'icon' => '', 'limit' => $t['limit'], 'boards' => $t['boards']];
        if ($type === 'popular') {
            $col['period'] = 'week';
        }
        if ($type === 'html') {
            $col['html'] = '';
        }

        return $col;
    }

    /**
     * @param  array<string, mixed>  $in
     * @param  array{enabled: bool, columns: int, cols: list<array<string, mixed>>}  $default
     * @return array{enabled: bool, columns: int, cols: list<array<string, mixed>>}
     */
    private function section(array $in, array $default): array
    {
        $columns = self::toInt($in['columns'] ?? null);
        if (! in_array($columns, [1, 2], true)) {
            $this->note('단 수(1·2 밖) → 기본 단 수');
            $columns = $default['columns'];
        }

        $cols = [];
        for ($c = 0; $c < $columns; $c++) {
            $rawCol = $in['cols'][$c] ?? null;
            $fallback = $default['cols'][$c] ?? self::defaultCol('recent');
            if (! is_array($rawCol)) {
                $this->note('칸 원값 없음 → 그 자리 기본 칸');
                $cols[] = $fallback;

                continue;
            }
            $cols[] = $this->col($rawCol, $fallback);
        }

        $enabled = self::toBool($in['enabled'] ?? null);
        if ($enabled === null) {
            $this->note('켜짐 값 형식 틀림 → 기본값');
            $enabled = $default['enabled'];
        }

        return ['enabled' => $enabled, 'columns' => $columns, 'cols' => $cols];
    }

    /**
     * @param  array<string, mixed>  $in
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    private function col(array $in, array $default): array
    {
        foreach (array_keys($in) as $key) {
            if (! in_array($key, self::COL_KEYS, true)) {
                $name = is_string($key) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $key) === 1 ? $key : '?';
                $this->note('모르는 칸 버림: '.$name);
            }
        }

        $type = $in['type'] ?? null;
        if (! is_string($type) || ! isset(self::TYPES[$type])) {
            return ['type' => null];
        }

        $base = $type === $default['type'] ? $default : self::defaultCol($type);
        [$min, $max] = self::TYPES[$type]['range'];
        $limit = self::toInt($in['limit'] ?? null);
        if ($limit !== null && ($limit < $min || $limit > $max)) {
            $this->note('개수(범위 밖) → 범위로 자름');
        }

        $col = [
            'type' => $type,
            'title' => self::cleanTitle($in['title'] ?? ''),
            'icon' => is_string($in['icon'] ?? null) && preg_match('/^[a-z0-9-]{1,40}$/', $in['icon']) === 1 ? $in['icon'] : '',
            'limit' => $limit === null ? $base['limit'] : max($min, min($max, $limit)),
            'boards' => $this->boards($in['boards'] ?? null, $base['boards']),
        ];

        return $this->typed($type, $col + $base, $in);
    }

    /**
     * 종류 전용 칸 — 원본 `*Widget::normalize()`.
     *
     * @param  array<string, mixed>  $col
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    private function typed(string $type, array $col, array $in): array
    {
        if ($type === 'popular') {
            $period = $in['period'] ?? null;
            if ($period !== null && ! in_array($period, self::PERIODS, true)) {
                $this->note('인기글 기간(목록 밖) → 기본값');
            }
            $col['period'] = in_array($period, self::PERIODS, true) ? $period : ($col['period'] ?? 'week');
        }

        if ($type === 'ticker') {
            $ids = ($col['boards']['mode'] ?? '') === 'only' ? ($col['boards']['ids'] ?? []) : [];
            if (($col['boards']['mode'] ?? '') !== 'only' || count($ids) > 1) {
                $this->note('티커 게시판(1개만) → 첫 게시판 하나');
            }
            $col['boards'] = ['mode' => 'only', 'ids' => $ids === [] ? [] : [(int) $ids[0]]];
        }

        if ($type === 'html') {
            $html = $in['html'] ?? ($col['html'] ?? '');
            $col['html'] = is_string($html) ? mb_substr($html, 0, self::HTML_MAX) : '';
        }

        return $col;
    }

    /**
     * @param  array{mode: string, ids: list<int>}  $default
     * @return array{mode: string, ids: list<int>}
     */
    private function boards(mixed $in, array $default): array
    {
        if (! is_array($in)) {
            return $default;
        }
        $mode = in_array($in['mode'] ?? null, self::MODES, true) ? $in['mode'] : $default['mode'];
        if ($mode !== ($in['mode'] ?? null)) {
            $this->note('게시판 선택 방식(목록 밖) → 기본 방식');
        }
        $ids = [];
        foreach (is_array($in['ids'] ?? null) ? $in['ids'] : [] as $item) {
            $id = self::toInt($item);
            if ($id !== null && $id >= 1) {
                $ids[$id] = $id;
            }
        }
        ksort($ids);

        return ['mode' => $mode, 'ids' => array_slice(array_values($ids), 0, self::MAX_BOARD_IDS)];
    }

    private function note(string $name, int $count = 1): void
    {
        $this->notes[$name] = ($this->notes[$name] ?? 0) + $count;
    }

    private static function cleanTitle(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 0, self::TITLE_MAX);
    }

    private static function toInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && preg_match('/^-?\d{1,9}$/', $value) === 1 ? (int) $value : null;
    }

    private static function toBool(mixed $value): ?bool
    {
        return match (true) {
            is_bool($value) => $value,
            $value === 1, $value === '1', $value === 'true' => true,
            $value === 0, $value === '0', $value === 'false' => false,
            default => null,
        };
    }
}
