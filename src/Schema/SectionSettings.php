<?php

namespace Plugins\G7\Builder\Schema;

/**
 * 섹션 설정 칸 선언과 화면 클래스 — 배경·여백·폭·안쪽 내용 폭·모바일 숨김(스키마 판 2).
 *
 * - 배경: `#rrggbb` 또는 없음(''). 형식 밖이면 없음. 화면에서는 열 영역 노드의 CSS 변수 `--gbuilder-accent` 로 넘긴다.
 * - 여백: none·sm·md·lg
 * - 폭(0.9.0): content(본문 폭, 최대 896px)·outer(와이드, 최대 1216px)·full(전체 폭, 창 너비)
 * - 안쪽 내용 폭(0.9.0, 선택 칸): 전체 폭 섹션의 블록 폭 — outer(기본)·content·full(끝까지). 칸이 없으면 outer.
 * - 모바일 숨김: bool
 *
 * 1b-1 데이터 호환: 1b-1 의 폭 값(narrow·normal·wide)은 허용 목록 밖이라 정제에서 기본값 content 가 된다.
 * 그래서 새 와이드의 저장 값은 `wide` 가 아니라 `outer` 다. 판 1 의 홈 content 는 읽을 때 outer 로 바뀐다({@see WidthScheme}).
 *
 * 관리자 폼 생성기(`scripts/build-admin.php`)도 이 선언을 읽는다.
 */
final class SectionSettings
{
    /** 여백 단계 → 섹션 클래스 */
    public const PADDING = [
        'none' => 'gbuilder:py-0',
        'sm' => 'gbuilder:py-4',
        'md' => 'gbuilder:py-8',
        'lg' => 'gbuilder:py-12',
    ];

    /**
     * 폭 단계 → 섹션 줄 클래스(기본·모바일·태블릿 구간).
     *
     * 1c 실측(1440 창, 단계 A): home-widgets 영역 = 템플릿 `main_content` 의 안쪽(좌우 안쪽 여백을 뺀 폭, 1216px).
     * - content: 그 폭 그대로(`w-full`) — home-widgets 영역과 좌우 경계가 같다.
     * - full: 템플릿 본문 영역(`main_content`) 전체 — 템플릿 안쪽 여백만큼 음수 바깥 여백으로 넓힌다.
     *   템플릿 `main_content` 의 안쪽 여백은 기본 1rem(px-4)·데스크톱 2rem(px-8)이라 같은 구간 이름(`desktop`)으로 나눈다.
     *   템플릿 클래스를 덮지 않고 빌더 클래스만 쓴다.
     */
    public const WIDTH = [
        'content' => 'gbuilder:w-full',
        'outer' => 'gbuilder:w-full',
        'full' => 'gbuilder:-mx-4',
    ];

    /** 폭 단계 → 데스크톱 구간 섹션 줄 클래스(템플릿 main_content 데스크톱 px-8 에 맞춤) */
    public const WIDTH_DESKTOP = [
        'content' => 'gbuilder:w-full',
        'outer' => 'gbuilder:w-full',
        'full' => 'gbuilder:-mx-8',
    ];

    /** 0.9.0 안쪽 내용 폭(전체 폭 섹션에서만 씀) — 첫 값이 기본 */
    public const INNER_WIDTHS = ['outer', 'content', 'full'];

    public const DEFAULT_INNER_WIDTH = 'outer';

    /**
     * Block card border (every block card of the section, outside only). Drawn only when a colour is set; values go
     * to the screen as CSS variables (`--gbuilder-bc`·`--gbuilder-bw`·`--gbuilder-br`), so bot pages — which do not
     * send style objects — keep the class fallbacks: no border (decoration is not sent to bots, text is).
     */
    public const BORDER_WIDTHS = ['1', '2', '4'];

    public const BORDER_STYLES = ['solid', 'dotted', 'dashed'];

    public const BORDER_RADII = ['0', '4', '8', '16'];

    /** Border line style → class (width/colour/radius come from the variables, with "none" fallbacks) */
    public const BORDER_STYLE_CLASS = [
        'solid' => 'gbuilder:border-solid!',
        'dotted' => 'gbuilder:border-dotted!',
        'dashed' => 'gbuilder:border-dashed!',
    ];

    public const BORDER_BASE_CLASS = 'gbuilder:border-[length:var(--gbuilder-bw,0)]! gbuilder:border-[color:var(--gbuilder-bc,transparent)]!';

    /** Only when a radius is picked — "none" leaves each block's own corners as they are */
    public const BORDER_RADIUS_CLASS = 'gbuilder:rounded-[var(--gbuilder-br,0)]!';

    /** Fields kept only when given (the sanitizer does not add them — stored layouts without them stay byte for byte) */
    public const OPTIONAL = ['border_color', 'border_width', 'border_style', 'border_radius', 'inner_width'];

    public const DEFAULT_PADDING = 'md';

    public const DEFAULT_WIDTH = 'content';

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function fields(): array
    {
        return [
            'background' => ['kind' => 'color', 'default' => ''],
            // block card border group — width/style/radius are dimmed (kept) while the colour is "none"
            'border_color' => ['kind' => 'color', 'default' => ''],
            'border_width' => ['kind' => 'enum', 'values' => self::BORDER_WIDTHS, 'default' => '1', 'off_unless' => 'border_color'],
            'border_style' => ['kind' => 'enum', 'values' => self::BORDER_STYLES, 'default' => 'solid', 'off_unless' => 'border_color'],
            'border_radius' => ['kind' => 'enum', 'values' => self::BORDER_RADII, 'default' => '0', 'off_unless' => 'border_color'],
            'padding' => ['kind' => 'enum', 'values' => array_keys(self::PADDING), 'default' => self::DEFAULT_PADDING],
            'width' => ['kind' => 'enum', 'values' => array_keys(self::WIDTH), 'default' => self::DEFAULT_WIDTH],
            // 0.9.0: only used while the width is full (dimmed — kept — otherwise)
            'inner_width' => ['kind' => 'enum', 'values' => self::INNER_WIDTHS, 'default' => self::DEFAULT_INNER_WIDTH, 'on_if' => ['width', 'full']],
            'hide_mobile' => ['kind' => 'bool', 'default' => false],
        ];
    }
}
