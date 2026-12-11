<?php

declare(strict_types=1);

namespace G7BuilderDev;

/**
 * Admin generator — controls for links and repeated items, used by {@see AdminLayoutGenerator}.
 *
 * - link: a text input, a line on what is accepted and an "address not allowed" line shown as soon as it applies (a
 *   rough check with the engine's string methods). The server's checker (`LinkUrl`) has the last word: a refused address
 *   is stored empty and its place is named in the save notes.
 * - list: one row per item (item field name + input, up, down, remove) and "add item" at the end. The limits are those
 *   of the server field declaration (`min`, `max`).
 *
 * Depth: a field wrapper sits at level 7 of the block form, so an item row is at 8 and its inputs and buttons at 9 (the
 * leaves) — item inputs have no wrapper of their own.
 */
trait AdminRepeatKinds
{
    /**
     * Rough address check (the server has the last word); true shows the "address not allowed" line.
     */
    private function badUrlExpr(string $valueExpr, bool $image): string
    {
        $v = "String({$valueExpr} ?? '').trim().toLowerCase()";
        $site = "({$v}.startsWith('/') && !{$v}.startsWith('//'))";
        $ok = $image
            ? "{$v} === '' || {$site} || {$v}.startsWith('https://')"
            : "{$v} === '' || {$site} || {$v}.startsWith('#') || {$v}.startsWith('https://') || {$v}.startsWith('http://') || {$v}.startsWith('mailto:') || {$v}.startsWith('tel:')";

        return "!({$ok}) || {$v}.includes('".'\\\\'."') || {$v}.includes('&#')";
    }

    /**
     * @param  callable(string): string  $update
     * @return list<array<string, mixed>>
     */
    private function urlControls(string $valueExpr, callable $update, string $testid, bool $leafOnly = false): array
    {
        $nodes = [
            $this->input('Input', ['type' => 'text', 'inputMode' => 'url', 'maxLength' => 2048, 'spellCheck' => 'false', 'placeholder' => '/boards/free'], "{{{$valueExpr} ?? ''}}", $update('$event.target.value'), $testid),
        ];

        if (! $leafOnly) {
            $nodes[] = $this->text('P', self::C_MUTED, self::LANG.'link_hint');
        }

        $nodes[] = $this->text('P', self::C_WARN, self::LANG.'link_rejected', '{{'.$this->badUrlExpr($valueExpr, false).'}}');

        return $nodes;
    }

    /**
     * Repeated items — one row per item (iteration `it`, `ii`) and "add item".
     *
     * @param  array<string, mixed>  $field  the `kind: list` field declaration
     * @param  callable(string): string  $update  new list expression → new sections expression
     * @return list<array<string, mixed>>
     */
    private function listControls(string $scope, string $name, array $field, string $valueExpr, callable $update, string $testid): array
    {
        if (($field['row'] ?? '') === 'icon_tile') {
            // social links: icon box · name over link · up, down, remove (AdminIconUploads)
            return $this->iconTileList($scope, $name, $field, $valueExpr, $update, $testid);
        }
        if (($field['row'] ?? '') === 'image_tile') {
            // slider slides: picture box · fields · up, down, remove (AdminSliderItems)
            return $this->imageTileList($scope, $name, $field, $valueExpr, $update, $testid);
        }

        $list = "({$valueExpr} ?? [])";
        $min = (int) ($field['min'] ?? 0);
        $max = (int) ($field['max'] ?? 0);
        $item = is_array($field['item'] ?? null) ? $field['item'] : [];
        $cells = [];

        foreach ($item as $sub => $subField) {
            $set = fn (string $value): string => $update("{$list}.map((x, k) => k === ii ? {...x, {$sub}: {$value}} : x)");
            // a name takes a line of its own (after a switch it would otherwise stand right beside it)
            $cells[] = $this->text('Span', self::C_MUTED.' gbuilder:w-full', self::LANG."item.{$scope}.{$sub}");
            array_push($cells, ...$this->itemControl($scope, (string) $sub, $subField, "it.{$sub}", $set, "{$testid}-{$sub}-{{ii + 1}}", $name));
        }

        $row = $this->div('gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:gap-2 gbuilder:rounded-md gbuilder:border gbuilder:border-gray-200 gbuilder:p-2 gbuilder:dark:border-gray-700', [
            ...$cells,
            $this->button(self::C_BTN_SMALL, self::LANG.'move_up', [$this->edit($update("ii > 0 ? {$list}.map((x, k) => k === ii - 1 ? {$list}[ii] : (k === ii ? {$list}[ii - 1] : x)) : {$list}"))], ['disabled' => '{{ii === 0}}', 'aria-label' => self::LANG.'move_up']),
            $this->button(self::C_BTN_SMALL, self::LANG.'move_down', [$this->edit($update("ii < {$list}.length - 1 ? {$list}.map((x, k) => k === ii + 1 ? {$list}[ii] : (k === ii ? {$list}[ii + 1] : x)) : {$list}"))], ['disabled' => "{{ii >= {$list}.length - 1}}", 'aria-label' => self::LANG.'move_down']),
            $this->button(self::C_BTN_SMALL, self::LANG.'remove', [$this->edit($update("{$list}.filter((x, k) => k !== ii)"))], ['disabled' => "{{{$list}.length <= {$min}}}", 'aria-label' => self::LANG.'remove', 'data-testid' => "{$testid}-remove-{{ii + 1}}"]),
        ], ['data-testid' => "{$testid}-item-{{ii + 1}}"]);
        $row['iteration'] = ['source' => "{{{$list}}}", 'item_var' => 'it', 'index_var' => 'ii'];

        return [
            $row,
            $this->button(self::C_BTN_SMALL, self::LANG.'list_add', [$this->edit($update("[...{$list}, ".$this->defaultsLiteral($item).']'))], [
                'disabled' => "{{{$list}.length >= {$max}}}",
                'data-testid' => "{$testid}-add",
            ]),
            $this->text('P', self::C_MUTED, self::LANG.'list_range_'.$scope.'_'.$name),
        ];
    }

    /**
     * The leaf controls of one item field (no wrapper).
     *
     * @param  array<string, mixed>  $f
     * @param  callable(string): string  $set
     * @return list<array<string, mixed>>
     */
    private function itemControl(string $scope, string $sub, array $f, string $valueExpr, callable $set, string $testid, string $list = ''): array
    {
        $kind = (string) ($f['kind'] ?? '');

        return match ($kind) {
            'text' => [$this->input('Input', ['type' => 'text', 'maxLength' => (int) ($f['max'] ?? 200)], "{{{$valueExpr} ?? ''}}", $set('$event.target.value'), $testid)],
            'multiline' => [$this->input('Textarea', ['rows' => 2, 'maxLength' => (int) ($f['max'] ?? 500)], "{{{$valueExpr} ?? ''}}", $set('$event.target.value'), $testid)],
            'int' => [$this->intControl($f, $valueExpr, $set, $testid)],
            'link' => $this->urlControls($valueExpr, $set, $testid, true),
            'enum' => [$this->select($scope, $sub, (array) ($f['values'] ?? []), "{{{$valueExpr} ?? '".(string) ($f['default'] ?? '')."'}}", $set('$event.target.value'), $testid)],
            'bool' => [$this->switchControl("item.{$scope}.{$sub}", $valueExpr, $set, $testid)],
            'icon' => $this->iconControls($scope, $valueExpr, $testid, (string) ($f['default'] ?? ''), $list),
            default => throw new \RuntimeException("알 수 없는 항목 칸 종류: {$scope}.{$sub} ({$kind})"),
        };
    }
}
