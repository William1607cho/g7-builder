<?php

namespace Plugins\G7\Builder\Import;

/**
 * 가져오기 보고서의 비교 칸 — 순수 함수(1e). 변환 결과(정제 전)와 정제된 구성을 블록 자리끼리 맞대어 센다.
 *
 * - `sanitize_changed`: 정제기가 값을 바꾼 칸 이름 => 건수(값은 싣지 않는다)
 * - `html_removed_elements`: HTML 블록에서 정제로 빠진 요소(여는 태그) 수의 합
 * - `missing_boards`: 구성이 가리키는데 활성 게시판에 없는 id(정렬). 활성 목록을 모르면 null
 *
 * 정제기는 등록된 종류의 블록을 버리지 않으므로(변환기는 등록된 종류만 만든다) 자리 순서가 같다.
 */
final class ImportReport
{
    /** 여는 태그 — 이름이 글자로 시작하는 것만(`<!--`·`</x>`·`< ` 제외) */
    private const OPEN_TAG = '/<[A-Za-z][A-Za-z0-9-]*/';

    /**
     * @param  array<string, mixed>  $before  변환 결과(정제 전)
     * @param  array<string, mixed>  $after  정제된 구성
     * @param  list<int>|null  $activeBoardIds
     * @return array{sanitize_changed: array<string, int>, html_removed_elements: int, missing_boards: list<int>|null}
     */
    public static function compare(array $before, array $after, ?array $activeBoardIds): array
    {
        $changed = [];
        $removed = 0;
        $referenced = [];
        $a = self::blocks($after);

        foreach (self::blocks($before) as $i => $block) {
            $clean = $a[$i]['props'] ?? [];

            foreach ($block['props'] ?? [] as $name => $value) {
                if (($clean[$name] ?? null) !== $value) {
                    $changed[$name] = ($changed[$name] ?? 0) + 1;
                }
            }

            if (($block['type'] ?? '') === 'html') {
                $removed += max(0, self::elements((string) ($block['props']['html'] ?? '')) - self::elements((string) ($clean['html'] ?? '')));
            }

            foreach ($clean['boards']['ids'] ?? [] as $id) {
                $referenced[(int) $id] = true;
            }
        }

        ksort($changed);
        $missing = null;

        if ($activeBoardIds !== null) {
            $active = array_fill_keys(array_map('intval', $activeBoardIds), true);
            $missing = array_values(array_filter(array_keys($referenced), static fn (int $id): bool => ! isset($active[$id])));
            sort($missing);
        }

        return ['sanitize_changed' => $changed, 'html_removed_elements' => $removed, 'missing_boards' => $missing];
    }

    public static function elements(string $html): int
    {
        return (int) preg_match_all(self::OPEN_TAG, $html);
    }

    /**
     * @param  array<string, mixed>  $doc
     * @return list<array<string, mixed>>
     */
    private static function blocks(array $doc): array
    {
        $out = [];

        foreach ($doc['sections'] ?? [] as $section) {
            foreach ($section['columns'] ?? [] as $column) {
                foreach ($column['blocks'] ?? [] as $block) {
                    $out[] = is_array($block) ? $block : [];
                }
            }
        }

        return $out;
    }
}
