<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `button` — a group of 1–3 buttons. Item fields and screen data: {@see ButtonItems} (the same as the hero's).
 *
 * Group fields: alignment (left · centre · right) and stacking on phones. On phones the engine `responsive` swaps the
 * group class as a whole. With no button to draw (link and words all empty) the block draws nothing.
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
            // `row: settings` (admin form only): the dropdown and the switch are drawn as one table under the buttons —
            // names on one line, controls on the next (stored data unchanged)
            'align' => ['kind' => 'enum', 'values' => array_keys(self::ALIGN), 'default' => 'left', 'row' => 'settings'],
            'stack_mobile' => ['kind' => 'bool', 'default' => true, 'row' => 'settings'],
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
     * Group classes (desktop and phone) — the hero uses them too.
     *
     * @return array{group_class: string, group_mobile_class: string}
     */
    public static function groupClasses(mixed $align, bool $stack): array
    {
        $row = self::ROW.' '.(self::ALIGN[is_string($align) ? $align : ''] ?? self::ALIGN['left']);

        return ['group_class' => $row, 'group_mobile_class' => $stack ? self::STACK : $row];
    }
}
