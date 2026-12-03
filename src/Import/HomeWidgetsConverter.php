<?php

namespace Plugins\G7\Builder\Import;

use Plugins\G7\Builder\Schema\IconSet;
use Plugins\G7\Builder\Schema\SchemaMigrator;

/**
 * home-widgets 홈 섹션 설정 → 빌더 구성(지금 스키마 판) 변환 — 순수 함수(1e).
 *
 * 대응(REPORT 4-1 표): 켜진 섹션 하나 = 빌더 섹션 하나(단 수 = 열 수, 열 하나에 블록 하나). 위젯 6종은 같은 이름의
 * 빌더 블록으로(제목·아이콘·개수·게시판 선택·인기글 기간·HTML). 꺼진 섹션과 알 수 없는 종류는 버린다(다른 블록으로 바꾸지 않는다).
 *
 * - 결과에는 home-widgets 식별자·캐시 키·내부 id 를 남기지 않는다. 섹션·열·블록 id 는 비워 두어 정제기가 자리 기반 id 를 준다.
 * - 이 결과는 아직 정제 전이다. 저장·보고 전에 관리자 저장과 같은 정제기({@see \Plugins\G7\Builder\Schema\PageSanitizer})를 지난다.
 * - 같은 입력은 같은 결과(멱등).
 */
final class HomeWidgetsConverter
{
    /**
     * 섹션 설정 — home-widgets 섹션(배경·폭 칸 없음, 칸 사이 1.5rem)에 가장 가까운 값(DECISIONS D-3).
     * 0.9.0: home-widgets 영역 폭(홈 바깥 틀 안쪽, 최대 1216px)은 와이드(`outer`)다.
     */
    public const SECTION_SETTINGS = ['background' => '', 'padding' => 'sm', 'width' => 'outer', 'hide_mobile' => false];

    /** Font Awesome 6 의 같은 그림 다른 이름(home-widgets 목록 → 빌더 목록, DECISIONS D-4) */
    public const ICON_ALIASES = [
        'home' => 'house',
        'cog' => 'gear',
        'info-circle' => 'circle-info',
        'check-circle' => 'circle-check',
        'calendar-alt' => 'calendar-days',
        'file-alt' => 'file-lines',
    ];

    /**
     * @param  array{state: string, extra_sections: int, sections: list<array<string, mixed>>}  $layout  {@see HomeWidgetsLayout::normalize()}
     * @return array{doc: array<string, mixed>, widgets: list<array{pos: string, from: string, to: string|null, result: string}>, notes: array<string, int>}
     */
    public static function convert(array $layout): array
    {
        $sections = [];
        $widgets = [];
        $notes = [];

        foreach ($layout['sections'] as $i => $section) {
            $sKey = 's'.($i + 1);
            $columns = [];
            $kept = 0;

            foreach ($section['cols'] as $c => $col) {
                $pos = $sKey.'c'.($c + 1);
                $from = is_string($col['type'] ?? null) ? $col['type'] : '?';

                if (! $section['enabled']) {
                    $widgets[] = ['pos' => $pos, 'from' => $from, 'to' => null, 'result' => '버림(꺼진 섹션)'];

                    continue;
                }

                if (! is_string($col['type'] ?? null)) {
                    $widgets[] = ['pos' => $pos, 'from' => '?', 'to' => null, 'result' => '버림(알 수 없는 종류)'];
                    $columns[] = ['width' => 1, 'blocks' => []];

                    continue;
                }

                $columns[] = ['width' => 1, 'blocks' => [self::block($col, $notes)]];
                $widgets[] = ['pos' => $pos, 'from' => $from, 'to' => $col['type'], 'result' => '대응'];
                $kept++;
            }

            if (! $section['enabled']) {
                self::count($notes, '꺼진 섹션 버림');

                continue;
            }

            if ($kept === 0) {
                self::count($notes, '블록이 하나도 없는 섹션 버림');

                continue;
            }

            $sections[] = ['settings' => self::SECTION_SETTINGS, 'columns' => $columns];
        }

        return [
            'doc' => ['_meta' => ['version' => SchemaMigrator::CURRENT], 'sections' => $sections],
            'widgets' => $widgets,
            'notes' => $notes,
        ];
    }

    /**
     * @param  array<string, mixed>  $col  정리된 칸
     * @param  array<string, int>  $notes
     * @return array{type: string, props: array<string, mixed>}
     */
    private static function block(array $col, array &$notes): array
    {
        $type = (string) $col['type'];
        $props = ['title' => (string) $col['title']];
        $icon = self::icon((string) $col['icon'], $notes);

        // 빈 아이콘은 칸을 두지 않는다 — 정제기가 블록 기본 아이콘을 채운다(원본도 빈 값 = 위젯 기본 아이콘)
        if ($icon !== '') {
            $props['icon'] = $icon;
        }

        if ($type === 'html') {
            $props['html'] = (string) ($col['html'] ?? '');
            // 원본 HTML 위젯도 쓰지 않는 칸(개수 1 고정·게시판 없음)
            self::count($notes, '버린 칸: html.limit·html.boards(원본도 쓰지 않음)');

            return ['type' => 'html', 'props' => $props];
        }

        $props['boards'] = $col['boards'];
        $props['limit'] = (int) $col['limit'];

        if ($type === 'popular') {
            $props['period'] = (string) ($col['period'] ?? 'week');
        }

        return ['type' => $type, 'props' => $props];
    }

    /**
     * 빈 값은 그대로(= 블록 기본 아이콘, 원본과 같다). 빌더 목록 안이면 그대로, 같은 그림 다른 이름이면 바꾸고, 그 밖은 빈 값.
     *
     * @param  array<string, int>  $notes
     */
    private static function icon(string $icon, array &$notes): string
    {
        if ($icon === '' || IconSet::has($icon)) {
            return $icon;
        }

        if (isset(self::ICON_ALIASES[$icon])) {
            self::count($notes, '바뀐 값: icon(같은 그림 다른 이름)');

            return self::ICON_ALIASES[$icon];
        }

        self::count($notes, '바뀐 값: icon(빌더 목록 밖 → 블록 기본 아이콘)');

        return '';
    }

    /**
     * @param  array<string, int>  $notes
     */
    private static function count(array &$notes, string $name): void
    {
        $notes[$name] = ($notes[$name] ?? 0) + 1;
    }
}
