<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Admin generator — a block's detail settings drawn as a table without borders: field names on one line, their
 * controls on the next (fields declared with `row: settings`). Dropdowns, switches and whole-number inputs only; an
 * image cell or a repeated list keeps its own place in the form.
 *
 * - Lines: up to five fields a line while wide, three while narrow; more fields take more lines (nine fields: 5 + 4
 *   wide, 3 + 3 + 3 narrow). Columns are as wide as their content needs (a name at most 12rem — a longer one wraps) and
 *   share what is left over up to 16rem each, and every line of one table uses the same columns, so the names and
 *   controls of all lines stand under each other.
 * - The switch is made on the width of the table itself (a container query), not of the window: the editor's width
 *   does not follow the window width (the side menu folds away on smaller windows and the editor gets wider again).
 *   800px is a table width at which the longest values of the social links' five dropdowns fit on one line (measured
 *   in Korean; by letter widths the English ones need about 760px). A value that still does not fit wraps inside its
 *   dropdown.
 * - The form sits at the depth limit, so there is no wrapper per field: the table is one grid whose children are the
 *   names and the controls themselves, in reading order (name, control, name, control …). `order`, set from the grid
 *   by child place ({@see settingsLines()}), puts each line's names above its controls.
 * - Every control is named by its field name (`aria-labelledby`; a switch by `ariaLabel`). A yes/no field declared
 *   `as: choice` is drawn as a two-way dropdown (stored as true/false as before). A field `hint` becomes the name's
 *   hover text and the control's description (a number input); the dropdown's description lands on a box that never
 *   has focus, so there it is also part of the name, and a switch (which takes no description) gets it in its name.
 * - A field that is only in use while another field has one value (`show_when`, `hide_when`) or while a yes/no field
 *   is on (`off_unless`) is not taken away but dimmed: its control is `disabled` (not focusable, read as unavailable)
 *   and its name faded, so the table keeps its shape. Its value stays as it is and is saved as it is — the same as
 *   while the field was hidden.
 * - A field `note` is a line under the table, shown under the same condition as in the one-field-per-line form (the
 *   field is dimmed, but a note 0.11.0 hid — e.g. the video height note of an upright video — stays hidden).
 */
trait AdminSettingsRow
{
    /** table width from which the wide lines are used */
    public const SETTINGS_WIDE = '800px';

    /** fields a line: narrow, wide */
    public const SETTINGS_COLS = [3, 5];

    /** most fields one table takes (five narrow lines, three wide) */
    public const SETTINGS_MAX = 15;

    /**
     * widest a column grows: a name is at most 12rem, a dropdown needs a little more for its padding and arrow.
     * A table of two or three fields does not spread over the whole form — what is left stays empty on the right.
     * Five columns reach it from a 1328px table on (5 × 256 + 4 × 12), three only right under the 800px switch.
     */
    public const SETTINGS_COL_MAX = '16rem';

    /**
     * a field name: at most 12rem wide, so a long name wraps (between words, Korean too) instead of widening its column
     * (the names sit at the foot of their line, right over their controls)
     */
    private const C_SET_LABEL = 'gbuilder:self-end gbuilder:max-w-48 gbuilder:break-keep gbuilder:text-sm gbuilder:font-medium gbuilder:text-gray-700 gbuilder:dark:text-gray-200';

    /**
     * compact dropdown: 12px letters while narrow, 14px once the table is wide. The admin dropdown cuts its chosen
     * value with "…"; here a value too long for its column wraps inside the dropdown instead (`[&>span]` is that value).
     * The dark border is gray-500: over 3:1 against both the card and the dropdown's own background.
     */
    private const C_SET_SELECT = 'gbuilder:w-full gbuilder:min-w-0 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-1.5 gbuilder:py-1.5 gbuilder:text-xs gbuilder:text-gray-900 gbuilder:dark:border-gray-500 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100 gbuilder:[&>span]:whitespace-normal gbuilder:[&>span]:text-clip';

    /**
     * compact whole-number input: the same box as the compact dropdown, faded while not in use. `h-auto` undoes the
     * fixed 36px of the admin template's input, so its height comes from the same padding and letters as the dropdown's
     */
    private const C_SET_NUMBER = 'gbuilder:h-auto gbuilder:w-full gbuilder:min-w-0 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-1.5 gbuilder:py-1.5 gbuilder:text-xs gbuilder:text-gray-900 gbuilder:dark:border-gray-500 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-100 gbuilder:disabled:cursor-not-allowed gbuilder:disabled:opacity-50';

    /** a switch sits in the middle of its line */
    private const C_SET_SWITCH = 'gbuilder:self-center';

    /** the name of a field that is not in use (the dropdown and the switch fade themselves while disabled) */
    private const C_SET_OFF = 'gbuilder:data-[off=true]:opacity-50';

    /**
     * @param  array<string, array<string, mixed>>  $fields  the block's `row: settings` fields, in order
     * @param  array<string, array<string, mixed>>  $all  all fields of the block (the defaults `show_when` reads)
     * @return array<string, mixed>
     */
    private function settingsRow(string $type, array $fields, array $all): array
    {
        $n = count($fields);
        if ($n < 2 || $n > self::SETTINGS_MAX) {
            // a single field keeps its own line; more than fifteen would need more line rules
            throw new \RuntimeException("settings table takes 2 to ".self::SETTINGS_MAX." fields: {$type} ({$n})");
        }
        $wide = 'gbuilder:@['.self::SETTINGS_WIDE.']:';
        $cells = [];
        $hints = [];

        foreach ($fields as $name => $field) {
            [$label, $control, $hint] = $this->settingsCell($type, (string) $name, $field, $all, $wide);
            $cells[] = $label;
            $cells[] = $control;
            if ($hint !== null) {
                // read by assistive technology only; out of the grid's flow, and kept after the pairs so their places stay 1…2n
                $hints[] = $hint;
            }
        }

        // no more columns than fields: the first line is always full, so its controls stand under its names
        [$narrowCols, $wideCols] = [min($n, self::SETTINGS_COLS[0]), min($n, self::SETTINGS_COLS[1])];
        // each column as wide as its content needs, at most SETTINGS_COL_MAX
        $col = 'minmax(auto,'.self::SETTINGS_COL_MAX.')';

        return $this->div('gbuilder:@container', [
            $this->div("gbuilder:grid gbuilder:grid-cols-[repeat({$narrowCols},{$col})] gbuilder:gap-x-2 gbuilder:gap-y-1 {$wide}grid-cols-[repeat({$wideCols},{$col})] {$wide}gap-x-3 ".self::settingsLines($n, $wide), [...$cells, ...$hints]),
        ], ['data-testid' => 'gbuilder-admin-set-'.$type], "{{blk.type === '{$type}'}}");
    }

    /**
     * One field of the table: its name, its control and (with a `hint`) the hidden description.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, array<string, mixed>>  $all
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>|null}
     */
    private function settingsCell(string $type, string $name, array $field, array $all, string $wide): array
    {
        $testid = "gbuilder-admin-f-{$type}-{$name}";
        $id = "{{'gb-set-{$type}-{$name}-' + ci + '-' + bi}}";
        $control = $this->settingsControl($type, $name, $field, $testid);
        $label = [
            'type' => 'basic',
            'name' => 'Label',
            'props' => ['id' => $id, 'className' => self::C_SET_LABEL],
            'text' => self::LANG."field.{$type}.{$name}",
        ];
        $switch = $control['name'] === 'Toggle';
        if ($switch) {
            $control['props']['className'] = self::C_SET_SWITCH;
        } else {
            $control['props']['className'] = ($control['name'] === 'Select' ? self::C_SET_SELECT : self::C_SET_NUMBER).' '.$wide.'px-2 '.$wide.'text-sm';
            $control['props']['aria-labelledby'] = $id;
        }
        $hint = null;

        if (is_string($field['hint'] ?? null)) {
            $descId = "{{'gb-set-{$type}-{$name}-desc-' + ci + '-' + bi}}";
            $label['props']['title'] = self::LANG.$field['hint'];
            if ($switch) {
                // the admin template's switch takes no `aria-describedby` (only a name, a hover text and a visible
                // description line), so — as with the dropdown — the hint is part of its name: "<name>: <hint>", one
                // string per language under `field_hinted` (a test keeps it equal to the name and the hint). No hover
                // text on the switch itself: it would be read a second time (the name beside it has it)
                $control['props']['ariaLabel'] = self::LANG."field_hinted.{$type}.{$name}";
            } else {
                $control['props']['aria-describedby'] = $descId;
                if ($control['name'] === 'Select') {
                    // the admin template's dropdown puts `aria-describedby` on its outer box, which never has focus — so
                    // the hint is also part of the control's name (name, hint, chosen value) and is read on focus; a
                    // number input carries the description itself
                    $control['props']['aria-labelledby'] = "{{'gb-set-{$type}-{$name}-' + ci + '-' + bi + ' gb-set-{$type}-{$name}-desc-' + ci + '-' + bi}}";
                }
                $hint = ['type' => 'basic', 'name' => 'Span', 'props' => ['id' => $descId, 'className' => 'gbuilder:sr-only', 'data-testid' => $testid.'-desc'], 'text' => self::LANG.$field['hint']];
            }
        }

        $inUse = $this->settingsInUse($field, $all);
        if ($inUse !== '') {
            // dimmed, not taken away: the same condition that used to hide the field, turned round
            $control['props']['disabled'] = "{{!({$inUse})}}";
            $label['props']['className'] .= ' '.self::C_SET_OFF;
            $label['props']['data-off'] = "{{!({$inUse})}}";
        }

        return [$label, $control, $hint];
    }

    /**
     * The control of one field — the same value and the same change as the one-field-per-line form draws.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function settingsControl(string $type, string $name, array $field, string $testid): array
    {
        $update = fn (string $value): string => $this->mapBlock("{...b, props: {...b.props, {$name}: {$value}}}");
        $kind = (string) ($field['kind'] ?? '');

        if ($kind === 'enum') {
            return $this->select($type, $name, (array) ($field['values'] ?? []), "{{blk.props?.{$name} ?? '".(string) ($field['default'] ?? '')."'}}", $update('$event.target.value'), $testid);
        }
        if ($kind === 'bool' && ($field['as'] ?? '') === 'choice') {
            // stored as true/false; a missing value reads as the default
            $default = ($field['default'] ?? false) === true;

            return $this->select($type, $name, ['on', 'off'], $default ? "{{blk.props?.{$name} === false ? 'off' : 'on'}}" : "{{blk.props?.{$name} === true ? 'on' : 'off'}}", $update("\$event.target.value !== 'off'"), $testid);
        }
        if ($kind === 'bool') {
            return $this->switchControl("field.{$type}.{$name}", "blk.props?.{$name}", $update, $testid);
        }
        if ($kind === 'int') {
            return $this->intControl($field, "blk.props?.{$name}", $update, $testid);
        }

        throw new \RuntimeException("a settings table takes dropdowns, switches and whole numbers only: {$type}.{$name} ({$kind})");
    }

    /**
     * The condition under which a field is in use ('' = always): `show_when` [field, value] and `hide_when`, written
     * exactly as the one-field-per-line form writes them, and `off_unless` <yes/no field> (table only): in use
     * while that field reads as on — the same reading as its own control shows (a switch is on when saved as true; a
     * two-way dropdown that is on by default is on unless saved as false). `show_when` compares strings, so a yes/no
     * field needs this instead.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, array<string, mixed>>  $all
     */
    private function settingsInUse(array $field, array $all): string
    {
        $parts = [];
        if (is_array($field['show_when'] ?? null)) {
            [$on, $is] = $field['show_when'];
            $default = (string) ($all[$on]['default'] ?? '');
            $parts[] = "(blk.props?.{$on} ?? '{$default}') === '{$is}'";
        }
        if (is_string($field['hide_when'] ?? null)) {
            $parts[] = "!({$field['hide_when']})";
        }
        if (isset($field['off_unless'])) {
            $on = (string) $field['off_unless'];
            $flag = $all[$on] ?? null;
            if (! is_array($flag) || ($flag['kind'] ?? '') !== 'bool') {
                throw new \RuntimeException("off_unless names a yes/no field of the block: {$on}");
            }
            $parts[] = ($flag['as'] ?? '') === 'choice' && ($flag['default'] ?? false) === true ? "blk.props?.{$on} !== false" : "blk.props?.{$on} === true";
        }

        return implode(' && ', $parts);
    }

    /**
     * Line rules of a table of $n fields, set on the grid by child place (names are the odd children, controls the even
     * ones): the admin template's dropdown passes only width classes on to its outer box, so a class on the dropdown
     * itself cannot place it.
     *
     * - Narrow line r (fields 3r+1 …) holds children 6r+1 … : names order 2r+1, controls order 2r+2. Wide line q
     *   (fields 5q+1 …) holds children 10q+1 … : names 2q+1, controls 2q+2.
     * - Each rule is open-ended (`n+…`); a later line outranks an earlier one by one more `:nth-child(n)`, and every
     *   wide rule outranks every narrow rule that reaches its children, whatever their order in the stylesheet.
     * - A line's first control starts at the first column: a short last line has fewer names than columns, and its
     *   first control would otherwise fill the empty column beside them. Narrow starts are undone while wide.
     * The rules depend only on the line number, so tables of different sizes share them.
     */
    public static function settingsLines(int $n, string $wide): string
    {
        [$narrowCols, $wideCols] = self::SETTINGS_COLS;
        $pad = static fn (int $k): string => str_repeat(':nth-child(n)', max(0, $k));
        $narrowLines = intdiv($n - 1, $narrowCols);
        $wideLines = intdiv($n - 1, $wideCols);
        $rules = ['gbuilder:[&>:nth-child(odd)]:order-1', 'gbuilder:[&>:nth-child(even)]:order-2'];

        for ($r = 1; $r <= $narrowLines; $r++) {
            $from = 2 * $narrowCols * $r + 1;
            $rules[] = "gbuilder:[&>:nth-child(n+{$from}):nth-child(odd){$pad($r - 1)}]:order-".(2 * $r + 1);
            $rules[] = "gbuilder:[&>:nth-child(n+{$from}):nth-child(even){$pad($r - 1)}]:order-".(2 * $r + 2);
        }
        for ($q = $narrowLines > 0 ? 0 : 1; $q <= $wideLines; $q++) {
            // from the first child a narrow rule moved (line 0) or the first child of wide line q
            $from = $q === 0 ? 2 * $narrowCols + 1 : 2 * $wideCols * $q + 1;
            // outranks the narrow lines that reach the last child of this wide line
            $over = intdiv(2 * $wideCols * $q + 2 * $wideCols - 1, 2 * $narrowCols);
            $rules[] = "{$wide}[&>:nth-child(n+{$from}):nth-child(odd){$pad($over)}]:order-".(2 * $q + 1);
            $rules[] = "{$wide}[&>:nth-child(n+{$from}):nth-child(even){$pad($over)}]:order-".(2 * $q + 2);
        }
        for ($r = 1; $r <= $narrowLines; $r++) {
            $at = 2 * $narrowCols * $r + 2;
            $rules[] = "gbuilder:[&>:nth-child({$at})]:col-start-1";
            $rules[] = "{$wide}[&>:nth-child({$at}):nth-child(n)]:col-start-auto";
        }
        for ($q = 1; $q <= $wideLines; $q++) {
            $at = 2 * $wideCols * $q + 2;
            $rules[] = "{$wide}[&>:nth-child({$at}):nth-child(n)]:col-start-1";
        }

        return implode(' ', $rules);
    }
}
