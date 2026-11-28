<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `button` — 버튼 1~3개 묶음(1d-1). 항목 칸·화면 데이터는 {@see ButtonItems}(히어로와 같다).
 *
 * 묶음 칸: 정렬(왼쪽·가운데·오른쪽), 모바일에서 세로로 쌓기. 모바일 구간은 엔진 `responsive` 로 묶음 클래스를 통째로 바꾼다.
 * 그릴 버튼이 없으면(링크·글자가 모두 비면) 블록이 아무것도 그리지 않는다.
 */
final class ButtonBlock implements BlockType
{
    public const MIN = 1;

    public const MAX = 3;

    private const ALIGN = [
        'left' => 'gbuilder:justify-start',
        'center' => 'gbuilder:justify-center',
        'right' => 'gbuilder:justify-end',
    ];

    private const ROW = 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-3';

    private const STACK = 'gbuilder:flex gbuilder:flex-col gbuilder:items-stretch gbuilder:gap-3';

    public function type(): string
    {
        return 'button';
    }

    public function fields(): array
    {
        return [
            'buttons' => ButtonItems::listField(self::MIN, self::MAX),
            'align' => ['kind' => 'enum', 'values' => array_keys(self::ALIGN), 'default' => 'left'],
            'stack_mobile' => ['kind' => 'bool', 'default' => true],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $buttons = ButtonItems::view($props['buttons'] ?? [], $tone);

        return [
            'wrap_class' => 'gbuilder:w-full',
            ...self::groupClasses($props['align'] ?? 'left', ($props['stack_mobile'] ?? true) === true),
            'buttons' => $buttons,
            'has_buttons' => $buttons !== [],
        ];
    }

    /**
     * 묶음 클래스(데스크톱·모바일) — 히어로도 쓴다.
     *
     * @return array{group_class: string, group_mobile_class: string}
     */
    public static function groupClasses(mixed $align, bool $stack): array
    {
        $row = self::ROW.' '.(self::ALIGN[is_string($align) ? $align : ''] ?? self::ALIGN['left']);

        return ['group_class' => $row, 'group_mobile_class' => $stack ? self::STACK : $row];
    }
}
