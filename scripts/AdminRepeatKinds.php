<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Schema\IconSet;

/**
 * 관리자 생성기 — 1d-1 칸 종류의 입력 부품(링크·이미지 주소·반복 항목). {@see AdminLayoutGenerator} 가 쓴다.
 *
 * - link·image: 글자 입력 + 허용 형태 안내 + 「허용되지 않는 주소」 안내(입력 즉시, 엔진 식의 문자열 메서드로 대강 판정).
 *   최종 판정은 서버 검사기(`LinkUrl`)다 — 거부하면 빈 값으로 저장하고 저장 결과 안내(notes)에도 위치가 나온다.
 * - list: 항목마다 한 줄(항목 칸 이름 + 입력 + 위·아래·삭제), 끝에 「항목 추가」. 개수 상한·하한은 서버 칸 선언(`min`·`max`)과 같다.
 *
 * 깊이: 칸 감싸개가 블록 폼에서 7단이므로 항목 줄은 8단, 항목 입력·버튼은 9단(잎)이다 — 항목 입력은 감싸개 없이 잎으로만 둔다.
 */
trait AdminRepeatKinds
{
    /**
     * 주소 판정 식(대강 — 서버 검사기가 최종). 참이면 「허용되지 않는 주소」 안내를 보인다.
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
    private function urlControls(string $valueExpr, callable $update, string $testid, bool $image, bool $leafOnly = false): array
    {
        $nodes = [
            $this->input('Input', ['type' => 'text', 'inputMode' => 'url', 'maxLength' => 2048, 'spellCheck' => 'false', 'placeholder' => $image ? '/storage/…' : '/boards/free'], "{{{$valueExpr} ?? ''}}", $update('$event.target.value'), $testid),
        ];

        if (! $leafOnly) {
            $nodes[] = $this->text('P', self::C_MUTED, self::LANG.($image ? 'image_hint' : 'link_hint'));
        }

        if ($image && ! $leafOnly) {
            // 관리자 미리보기 자리표시(4-5): 이미지 주소가 비면 화면에는 아무것도 그리지 않는다는 안내 상자
            $nodes[] = $this->text('P', 'gbuilder:rounded-md gbuilder:border gbuilder:border-dashed gbuilder:border-gray-300 gbuilder:bg-gray-50 gbuilder:p-3 gbuilder:text-center gbuilder:text-sm gbuilder:text-gray-600 gbuilder:dark:border-gray-600 gbuilder:dark:bg-gray-800 gbuilder:dark:text-gray-300', self::LANG.'image_placeholder', "{{String({$valueExpr} ?? '').trim() === ''}}");
        }

        $nodes[] = $this->text('P', self::C_WARN, self::LANG.'link_rejected', '{{'.$this->badUrlExpr($valueExpr, $image).'}}');

        return $nodes;
    }

    /**
     * 반복 항목 — 항목 줄 iteration(`it`·`ii`) + 항목 추가.
     *
     * @param  array<string, mixed>  $field  `kind: list` 칸 선언
     * @param  callable(string): string  $update  새 목록 식 → 새 sections 식
     * @return list<array<string, mixed>>
     */
    private function listControls(string $scope, string $name, array $field, string $valueExpr, callable $update, string $testid): array
    {
        $list = "({$valueExpr} ?? [])";
        $min = (int) ($field['min'] ?? 0);
        $max = (int) ($field['max'] ?? 0);
        $item = is_array($field['item'] ?? null) ? $field['item'] : [];
        $cells = [];

        foreach ($item as $sub => $subField) {
            $set = fn (string $value): string => $update("{$list}.map((x, k) => k === ii ? {...x, {$sub}: {$value}} : x)");
            $cells[] = $this->text('Span', self::C_MUTED, self::LANG."item.{$scope}.{$sub}");
            array_push($cells, ...$this->itemControl($scope, (string) $sub, $subField, "it.{$sub}", $set, "{$testid}-{$sub}-{{ii + 1}}"));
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
     * 항목 칸 하나의 잎 부품(감싸개 없음).
     *
     * @param  array<string, mixed>  $f
     * @param  callable(string): string  $set
     * @return list<array<string, mixed>>
     */
    private function itemControl(string $scope, string $sub, array $f, string $valueExpr, callable $set, string $testid): array
    {
        $kind = (string) ($f['kind'] ?? '');

        return match ($kind) {
            'text' => [$this->input('Input', ['type' => 'text', 'maxLength' => (int) ($f['max'] ?? 200)], "{{{$valueExpr} ?? ''}}", $set('$event.target.value'), $testid)],
            'multiline' => [$this->input('Textarea', ['rows' => 2, 'maxLength' => (int) ($f['max'] ?? 500)], "{{{$valueExpr} ?? ''}}", $set('$event.target.value'), $testid)],
            'link', 'image' => $this->urlControls($valueExpr, $set, $testid, $kind === 'image', true),
            'enum' => [$this->select($scope, $sub, (array) ($f['values'] ?? []), "{{{$valueExpr} ?? '".(string) ($f['default'] ?? '')."'}}", $set('$event.target.value'), $testid)],
            'bool' => [[
                'type' => 'composite',
                'name' => 'Toggle',
                'props' => ['checked' => "{{{$valueExpr} === true}}", 'size' => 'sm', 'ariaLabel' => self::LANG."item.{$scope}.{$sub}", 'data-testid' => $testid],
                'actions' => [$this->edit($set('$event.target.checked === true'), [], 'change')],
            ]],
            'icon' => $this->iconControls($valueExpr, $set, $testid, (string) ($f['default'] ?? '')),
            default => throw new \RuntimeException("알 수 없는 항목 칸 종류: {$scope}.{$sub} ({$kind})"),
        };
    }

    /**
     * 아이콘 선택지 한 벌(1d-1 순서 10) — 화면 상태 `_local.gbIcons` 초기값. 아이콘 칸마다 같은 61개 목록을 되풀이해 적던 것을
     * 한 곳으로 모은다(1c NEXT 「아이콘 선택지를 데이터 소스 하나로」). 이름이 곧 표시 글자라 번역이 없다.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function iconStateOptions(): array
    {
        $options = [];

        foreach (IconSet::names() as $name) {
            $options[] = ['value' => $name, 'label' => $name];
        }

        return $options;
    }

    /**
     * 아이콘 선택 상자의 선택지.
     *
     * - 필수 칸(1c 게시판 블록 6종): 화면 상태 한 벌을 읽는 식 `{{_local.gbIcons ?? []}}` — 표시 글자가 아이콘 이름이라 번역이 없다.
     * - 기본값이 빈 값인 칸(1d-1 버튼·히어로·격자 항목): 맨 앞 「없음」 선택지가 번역 키(`$t:`)라 선택지를 그대로 적는다
     *   (식 결과 안의 번역 키 처리는 확인하지 않았다 — 화면 글자가 바뀔 위험을 피한다).
     *
     * @return string|list<array{value: string, label: string}>
     */
    private function iconOptions(bool $optional): string|array
    {
        if (! $optional) {
            return '{{_local.gbIcons ?? []}}';
        }

        return [['value' => '', 'label' => self::LANG.'none'], ...self::iconStateOptions()];
    }
}
