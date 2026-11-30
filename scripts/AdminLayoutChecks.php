<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * 관리자 레이아웃 구조 검사 — 순수 함수. 문제 목록을 돌려준다(빈 목록 = 통과).
 *
 * 1 깊이: slots·modals 의 노드 깊이 최대 < 10(0부터, `children`·`itemTemplate` 을 한 단으로 센다 — 코어 ValidLayoutStructure MAX_DEPTH 10)
 * 2 id 중복 0
 * 3 부품 ⊂ 허용 목록
 * 4 핸들러 ⊂ 허용 목록(코어 기본 핸들러만)
 * 5 `$t:g7-builder.*` 번역 키가 ko·en 에 모두 있음
 * 6 클래스는 모두 `gbuilder:` 접두(정적 값과 식 안 문자열)
 * 7 인라인 스타일 0(`style` 속성 키, style 뒤에 =" 가 붙은 문자열 — 이 줄은 check.py 2번에 걸리지 않게 나눠 적는다)
 */
final class AdminLayoutChecks
{
    public const MAX_DEPTH_EXCLUSIVE = 10;

    /**
     * @param  array<string, mixed>  $layout
     * @param  array<string, mixed>  $ko
     * @param  array<string, mixed>  $en
     * @return array{problems: list<string>, stats: array<string, int>}
     */
    public static function run(array $layout, array $ko, array $en): array
    {
        $problems = [];
        $stats = ['max_depth' => -1, 'nodes' => 0, 'ids' => 0, 'handlers' => 0, 'lang_keys' => 0, 'classes' => 0];
        $ids = [];
        $roots = array_merge($layout['slots']['content'] ?? [], $layout['modals'] ?? []);

        foreach ($roots as $root) {
            self::walk($root, 0, $stats, $ids, $problems);
        }

        if ($stats['max_depth'] >= self::MAX_DEPTH_EXCLUSIVE) {
            $problems[] = "깊이 {$stats['max_depth']} (상한 ".self::MAX_DEPTH_EXCLUSIVE.' 미만)';
        }

        $counts = array_count_values($ids);
        $stats['ids'] = count($ids);

        foreach ($counts as $id => $n) {
            if ($n > 1) {
                $problems[] = "id 중복: {$id} ×{$n}";
            }
        }

        $handlers = [];
        self::collectHandlers($layout, $handlers);
        $stats['handlers'] = count($handlers);

        foreach (array_unique($handlers) as $handler) {
            if (! in_array($handler, AdminLayoutGenerator::ALLOWED_HANDLERS, true)) {
                $problems[] = "허용 밖 핸들러: {$handler}";
            }
        }

        $json = json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        preg_match_all('/\$t:g7-builder\.([A-Za-z0-9_.]+)/', (string) $json, $m);
        $keys = array_values(array_unique($m[1]));
        $stats['lang_keys'] = count($keys);

        foreach ($keys as $key) {
            foreach (['ko' => $ko, 'en' => $en] as $lang => $tree) {
                if (! is_string(self::dig($tree, $key))) {
                    $problems[] = "번역 키 없음({$lang}): {$key}";
                }
            }
        }

        if (str_contains((string) $json, 'style'.'=\\"') || str_contains((string) $json, 'style'.'="')) {
            $problems[] = '인라인 스타일 문자열';
        }

        return ['problems' => $problems, 'stats' => $stats];
    }

    /**
     * @param  array<string, int>  $stats
     * @param  list<string>  $ids
     * @param  list<string>  $problems
     */
    private static function walk(mixed $node, int $depth, array &$stats, array &$ids, array &$problems): void
    {
        if (! is_array($node) || ! isset($node['type'], $node['name'])) {
            return;
        }

        $stats['nodes']++;
        $stats['max_depth'] = max($stats['max_depth'], $depth);
        $allowed = AdminLayoutGenerator::ALLOWED_COMPONENTS[$node['type']] ?? [];

        if (! in_array($node['name'], $allowed, true)) {
            $problems[] = "허용 밖 부품: {$node['type']}/{$node['name']}";
        }

        if (isset($node['id']) && is_string($node['id'])) {
            $ids[] = $node['id'];
        }

        // CSS variables only (the layout sketch): an object whose every key is `--gbuilder-…` and every value an expression
        $style = $node['props']['style'] ?? null;
        if (array_key_exists('style', $node['props'] ?? []) && ! self::cssVarsOnly($style)) {
            $problems[] = 'style 속성: '.($node['id'] ?? $node['name']);
        }

        $class = $node['props']['className'] ?? null;

        if (is_string($class)) {
            foreach (self::classTokens($class) as $token) {
                $stats['classes']++;

                if (! str_starts_with($token, 'gbuilder:')) {
                    $problems[] = "접두 없는 클래스: {$token}";
                }
            }
        }

        foreach ($node['responsive'] ?? [] as $bp) {
            foreach (self::classTokens((string) ($bp['props']['className'] ?? '')) as $token) {
                if (! str_starts_with($token, 'gbuilder:')) {
                    $problems[] = "접두 없는 클래스(responsive): {$token}";
                }
            }
        }

        foreach ($node['children'] ?? [] as $child) {
            self::walk($child, $depth + 1, $stats, $ids, $problems);
        }

        if (isset($node['itemTemplate'])) {
            self::walk($node['itemTemplate'], $depth + 1, $stats, $ids, $problems);
        }
    }

    /**
     * 정적 클래스 문자열은 공백으로, 식(`{{ … }}`)은 따옴표 안 문자열만 나눠 클래스 낱말을 모은다.
     *
     * @return list<string>
     */
    public static function classTokens(string $class): array
    {
        if (str_contains($class, '{{')) {
            preg_match_all("/'([^']*)'/", $class, $m);
            $class = implode(' ', $m[1]);
        }

        return array_values(array_filter(preg_split('/\s+/', trim($class)) ?: [], static fn (string $t): bool => $t !== ''));
    }

    /**
     * @param  list<string>  $out
     */
    private static function collectHandlers(mixed $value, array &$out): void
    {
        if (! is_array($value)) {
            return;
        }

        if (isset($value['handler']) && is_string($value['handler'])) {
            $out[] = $value['handler'];
        }

        foreach ($value as $child) {
            self::collectHandlers($child, $out);
        }
    }

    /**
     * @param  array<string, mixed>  $tree
     */
    private static function dig(array $tree, string $path): mixed
    {
        $cur = $tree;

        foreach (explode('.', $path) as $part) {
            if (! is_array($cur) || ! array_key_exists($part, $cur)) {
                return null;
            }

            $cur = $cur[$part];
        }

        return $cur;
    }

    /** Layout sketch variables only: rows, row, first column, span — the only `style` the admin layout may carry */
    public const STYLE_VARS = ['--gbuilder-sk-rows', '--gbuilder-sk-r', '--gbuilder-sk-c', '--gbuilder-sk-s'];

    /** A non-empty `style` object of STYLE_VARS keys whose values are `{{…}}` expressions with no quoted text */
    public static function cssVarsOnly(mixed $style): bool
    {
        if (! is_array($style) || $style === [] || array_is_list($style)) {
            return false;
        }

        foreach ($style as $key => $value) {
            if (! in_array((string) $key, self::STYLE_VARS, true) || ! is_string($value) || preg_match('/^\{\{[^{}\'"`]+\}\}$/', $value) !== 1) {
                return false;
            }
        }

        return true;
    }
}
