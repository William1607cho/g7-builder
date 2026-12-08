<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Admin generator — a block's detail settings drawn as a table without borders: field names on one line, their
 * dropdowns on the next (fields declared with `row: settings` — social links).
 *
 * - Wide: all fields on one row of five columns. Narrow: three columns, so five fields read as two small tables
 *   (three, then two) whose columns line up — the second row is not stretched. Columns are as wide as their content
 *   needs and share what is left over, so one long value ("New window (mail: same window)") does not wrap while the
 *   short ones have room to spare.
 * - The switch is made on the width of the group itself (a container query), not of the window: the editor's width
 *   does not follow the window width (the side menu folds away on smaller windows and the editor gets wider again).
 *   800px is a group width at which the longest values of all five dropdowns fit on one line (measured in Korean;
 *   by letter widths the English ones need about 760px). A value that still does not fit wraps inside its dropdown.
 * - The form sits at the depth limit, so there is no wrapper per field: the group is one grid whose children are the
 *   names and the dropdowns themselves, in reading order (name, dropdown, name, dropdown …). `order`, set from the
 *   grid by child place, puts them on their lines — narrow: names 1–3 / dropdowns 1–3 / names 4–5 / dropdowns 4–5;
 *   wide: names / dropdowns.
 * - Every dropdown is named by its field name (`aria-labelledby`). A yes/no field declared `as: choice` is drawn as a
 *   two-way dropdown (stored as true/false as before). A field `hint` becomes the name's hover text, the dropdown's
 *   description and — because that description lands on a box that never has focus — part of the dropdown's name.
 */
trait AdminSettingsRow
{
    /** group width from which the settings are one row */
    public const SETTINGS_WIDE = '800px';

    private const C_SET_LABEL = 'gbuilder:self-end gbuilder:text-sm gbuilder:font-medium gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    /**
     * compact dropdown: 12px letters while narrow, 14px once the group is one row. The admin dropdown cuts its chosen
     * value with "…"; here a value too long for its column wraps inside the dropdown instead (`[&>span]` is that value)
     */
    private const C_SET_SELECT = 'gbuilder:w-full gbuilder:min-w-0 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-1.5 gbuilder:py-1.5 gbuilder:text-xs gbuilder:text-gray-900 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100 gbuilder:[&>span]:whitespace-normal gbuilder:[&>span]:text-clip';

    /**
     * @param  array<string, array<string, mixed>>  $fields  the block's `row: settings` fields, in order (enum, or bool `as: choice`)
     * @return array<string, mixed>
     */
    private function settingsRow(string $type, array $fields): array
    {
        if (count($fields) !== 5) {
            // the line rules below are written for five fields (five columns wide, three + two narrow)
            throw new \RuntimeException("설정 줄은 5칸일 때만: {$type}");
        }
        $wide = 'gbuilder:@['.self::SETTINGS_WIDE.']:';
        $cells = [];
        $hints = [];

        foreach ($fields as $name => $field) {
            if (isset($field['note']) || isset($field['show_when']) || isset($field['hide_when']) || isset($field['note_always'])) {
                // these are drawn by the one-field-per-line form only; here they would be dropped without a word
                throw new \RuntimeException("설정 줄의 칸에는 note·show_when·hide_when·note_always 를 둘 수 없음: {$type}.{$name}");
            }
            $testid = "gbuilder-admin-f-{$type}-{$name}";
            $id = "{{'gb-set-{$type}-{$name}-' + ci + '-' + bi}}";
            $update = fn (string $value): string => $this->mapBlock("{...b, props: {...b.props, {$name}: {$value}}}");
            $kind = (string) ($field['kind'] ?? '');

            if ($kind === 'enum') {
                $select = $this->select($type, (string) $name, (array) ($field['values'] ?? []), "{{blk.props?.{$name} ?? '".(string) ($field['default'] ?? '')."'}}", $update('$event.target.value'), $testid);
            } elseif ($kind === 'bool' && ($field['as'] ?? '') === 'choice') {
                // stored as true/false; a missing value reads as the default
                $default = ($field['default'] ?? false) === true;
                $select = $this->select($type, (string) $name, ['on', 'off'], $default ? "{{blk.props?.{$name} === false ? 'off' : 'on'}}" : "{{blk.props?.{$name} === true ? 'on' : 'off'}}", $update("\$event.target.value !== 'off'"), $testid);
            } else {
                throw new \RuntimeException("설정 줄에 둘 수 없는 칸 종류: {$type}.{$name} ({$kind})");
            }

            $label = [
                'type' => 'basic',
                'name' => 'Label',
                'props' => ['id' => $id, 'className' => self::C_SET_LABEL],
                'text' => self::LANG."field.{$type}.{$name}",
            ];
            $select['props']['className'] = self::C_SET_SELECT.' '.$wide.'px-2 '.$wide.'text-sm';
            $select['props']['aria-labelledby'] = $id;

            if (is_string($field['hint'] ?? null)) {
                $descId = "{{'gb-set-{$type}-{$name}-desc-' + ci + '-' + bi}}";
                $label['props']['title'] = self::LANG.$field['hint'];
                $select['props']['aria-describedby'] = $descId;
                // the admin template's dropdown puts `aria-describedby` on its outer box, which never has focus — so
                // the hint is also part of the button's name (name, hint, chosen value) and is read on focus
                $select['props']['aria-labelledby'] = "{{'gb-set-{$type}-{$name}-' + ci + '-' + bi + ' gb-set-{$type}-{$name}-desc-' + ci + '-' + bi}}";
                // read by assistive technology only; out of the grid's flow, and kept after the pairs so their places stay 1…2n
                $hints[] = ['type' => 'basic', 'name' => 'Span', 'props' => ['id' => $descId, 'className' => 'gbuilder:sr-only', 'data-testid' => $testid.'-desc'], 'text' => self::LANG.$field['hint']];
            }

            $cells[] = $label;
            $cells[] = $select;
        }

        // The lines are set from the grid by child place (names are the odd children, dropdowns the even ones): the
        // admin template's dropdown passes only width classes on to its outer box, so a class on the dropdown itself
        // cannot place it. Narrow: places 1–6 → lines 1·2, places 7… → lines 3·4. Wide: names line 1, dropdowns line 2.
        $lines = 'gbuilder:[&>:nth-child(odd)]:order-1 gbuilder:[&>:nth-child(even)]:order-2'
            .' gbuilder:[&>:nth-child(n+7):nth-child(odd)]:order-3 gbuilder:[&>:nth-child(n+7):nth-child(even)]:order-4'
            // (one more `:nth-child(n)` so the wide rule outranks the narrow one whatever their order in the stylesheet)
            .' '.$wide.'[&>:nth-child(n+7):nth-child(odd):nth-child(n)]:order-1 '.$wide.'[&>:nth-child(n+7):nth-child(even):nth-child(n)]:order-2'
            // narrow: the second table has two names on a three-column line — its first dropdown (place 8) starts a
            // new line instead of filling the empty third column beside the names
            .' gbuilder:[&>:nth-child(8)]:col-start-1 '.$wide.'[&>:nth-child(8):nth-child(n)]:col-start-auto';

        return $this->div('gbuilder:@container', [
            $this->div('gbuilder:grid gbuilder:grid-cols-[repeat(3,auto)] gbuilder:gap-x-2 gbuilder:gap-y-1 '.$wide.'grid-cols-[repeat(5,auto)] '.$wide.'gap-x-3 '.$lines, [...$cells, ...$hints]),
        ], ['data-testid' => 'gbuilder-admin-set-'.$type], "{{blk.type === '{$type}'}}");
    }
}
