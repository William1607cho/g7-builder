<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * `spacer` — 간격·구분선(1d-1). 높이 단계 5개(데스크톱·모바일 따로), 구분선 없음·실선·점선, 굵기 1~2px, 회색·강조 톤, 폭 전체·가운데 절반.
 *
 * 꾸밈 요소다(화면 읽기 프로그램에는 숨긴다). 모바일 높이는 엔진 `responsive`(모바일 구간에서 클래스를 통째로 바꾼다)로.
 * 섹션에 배경이 있으면 회색 톤 선은 배경 대비 톤(흰·검은 반투명)으로 바꾼다. 강조 톤은 템플릿 강조색 변수.
 */
final class SpacerBlock implements BlockType
{
    public const HEIGHTS = ['xs', 'sm', 'md', 'lg', 'xl'];

    private const HEIGHT_CLASS = [
        'xs' => 'gbuilder:h-2',
        'sm' => 'gbuilder:h-6',
        'md' => 'gbuilder:h-12',
        'lg' => 'gbuilder:h-20',
        'xl' => 'gbuilder:h-32',
    ];

    private const BASE = 'gbuilder:flex gbuilder:w-full gbuilder:items-center gbuilder:justify-center';

    private const LINE_COLOR = [
        'gray' => 'gbuilder:border-gray-200 gbuilder:dark:border-gray-700',
        'accent' => 'gbuilder:border-[color:var(--color-primary-600,#2563eb)] gbuilder:dark:border-[color:var(--color-primary-400,#60a5fa)]',
    ];

    /** 배경 있는 섹션 위 회색 톤 */
    private const LINE_ON_TONE = [
        Contrast::ON_DARK => 'gbuilder:border-white/50',
        Contrast::ON_LIGHT => 'gbuilder:border-gray-900/40',
    ];

    public function type(): string
    {
        return 'spacer';
    }

    public function fields(): array
    {
        return [
            'height' => ['kind' => 'enum', 'values' => self::HEIGHTS, 'default' => 'md'],
            'height_mobile' => ['kind' => 'enum', 'values' => self::HEIGHTS, 'default' => 'sm'],
            'line' => ['kind' => 'enum', 'values' => ['none', 'solid', 'dashed'], 'default' => 'none'],
            'thickness' => ['kind' => 'enum', 'values' => ['1', '2'], 'default' => '1'],
            'tone' => ['kind' => 'enum', 'values' => ['gray', 'accent'], 'default' => 'gray'],
            'line_width' => ['kind' => 'enum', 'values' => ['full', 'half'], 'default' => 'full'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $pick = static fn (string $key, array $allowed, string $default): string => in_array($props[$key] ?? null, $allowed, true) ? $props[$key] : $default;
        $height = $pick('height', self::HEIGHTS, 'md');
        $heightMobile = $pick('height_mobile', self::HEIGHTS, 'sm');
        $line = $pick('line', ['none', 'solid', 'dashed'], 'none');
        $color = $pick('tone', ['gray', 'accent'], 'gray');

        $lineColor = $color === 'gray' && isset(self::LINE_ON_TONE[$tone ?? '']) ? self::LINE_ON_TONE[$tone] : self::LINE_COLOR[$color];
        $lineClass = implode(' ', [
            'gbuilder:m-0 gbuilder:h-0 gbuilder:border-0',
            $pick('thickness', ['1', '2'], '1') === '2' ? 'gbuilder:border-t-2' : 'gbuilder:border-t',
            $line === 'dashed' ? 'gbuilder:border-dashed' : 'gbuilder:border-solid',
            $lineColor,
            $pick('line_width', ['full', 'half'], 'full') === 'half' ? 'gbuilder:w-1/2' : 'gbuilder:w-full',
        ]);

        return [
            'wrap_class' => 'gbuilder:w-full',
            'space_class' => self::BASE.' '.self::HEIGHT_CLASS[$height],
            'space_mobile_class' => self::BASE.' '.self::HEIGHT_CLASS[$heightMobile],
            'has_line' => $line !== 'none',
            'line_class' => $lineClass,
        ];
    }
}
