<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;

/*
 * The shared settings table (AdminSettingsRow): line rules for any number of fields, and the cells it draws for
 * dropdowns, switches and whole numbers — the same values and changes as the one-field-per-line form, with a field
 * that is not in use dimmed instead of taken away.
 */

/**
 * Where the children of a table of $n fields land: [row, column] per child (1-based), from the line rules alone.
 * Rules are applied as the browser would: the matching rule with the most pseudo-classes wins per property; two
 * matching rules of the same weight that disagree make the result depend on stylesheet order, which is a failure.
 *
 * @return array{0: array<int, array{0: int, 1: int}>, 1: list<string>}
 */
function g7b_st_place(int $n, bool $wide): array
{
    $w = 'gbuilder:@['.AdminLayoutGenerator::SETTINGS_WIDE.']:';
    $rules = [];
    foreach (explode(' ', AdminLayoutGenerator::settingsLines($n, $w)) as $cls) {
        $isWide = str_starts_with($cls, $w);
        if (preg_match('/\[&>((?::nth-child\([^)]+\))+)\]:(order-\d+|col-start-1|col-start-auto)$/', $cls, $m) !== 1) {
            return [[], ['읽지 못한 규칙 '.$cls]];
        }
        preg_match_all('/:nth-child\(([^)]+)\)/', $m[1], $parts);
        $rules[] = ['wide' => $isWide, 'parts' => $parts[1], 'prop' => str_starts_with($m[2], 'order') ? 'order' : 'col', 'value' => $m[2]];
    }
    $match = static function (string $p, int $i): bool {
        if ($p === 'n') {
            return true;
        }
        if ($p === 'odd' || $p === 'even') {
            return ($i % 2 === 1) === ($p === 'odd');
        }
        if (preg_match('/^n\+(\d+)$/', $p, $m) === 1) {
            return $i >= (int) $m[1];
        }

        return $i === (int) $p;
    };
    $errors = [];
    $items = [];
    for ($i = 1; $i <= 2 * $n; $i++) {
        $hits = ['order' => [], 'col' => []];
        foreach ($rules as $r) {
            if ($r['wide'] && ! $wide) {
                continue;
            }
            foreach ($r['parts'] as $p) {
                if (! $match($p, $i)) {
                    continue 2;
                }
            }
            $hits[$r['prop']][count($r['parts'])][$r['value']] = true;
        }
        $won = [];
        foreach ($hits as $prop => $byWeight) {
            krsort($byWeight);
            $top = $byWeight === [] ? [$prop === 'order' ? 'order-0' : 'col-start-auto' => true] : reset($byWeight);
            if (count($top) > 1) {
                $errors[] = "자식 {$i}: 가장 무거운 규칙끼리 다름(".implode(' / ', array_keys($top)).')';
            }
            $won[$prop] = (string) array_key_first($top);
        }
        $items[] = ['i' => $i, 'order' => (int) substr($won['order'], 6), 'first' => $won['col'] === 'col-start-1'];
    }
    // grid auto placement in the order of `order`, then of the children (no more columns than fields)
    usort($items, static fn (array $a, array $b): int => [$a['order'], $a['i']] <=> [$b['order'], $b['i']]);
    $cols = min($n, AdminLayoutGenerator::SETTINGS_COLS[$wide ? 1 : 0]);
    $row = 1;
    $col = 1;
    $at = [];
    foreach ($items as $it) {
        if ($it['first'] && $col > 1) {
            $row++;
            $col = 1;
        }
        if ($col > $cols) {
            $row++;
            $col = 1;
        }
        $at[$it['i']] = [$row, $col];
        $col++;
    }

    return [$at, $errors];
}

T::case('설정 표 — 칸 2~15개: 줄 나누기(넓음 5칸·좁음 3칸), 칸 이름 바로 아래 그 칸, 규칙끼리 겨루지 않음', function (): void {
    foreach (range(2, AdminLayoutGenerator::SETTINGS_MAX) as $n) {
        foreach ([false, true] as $wide) {
            [$at, $errors] = g7b_st_place($n, $wide);
            T::same([], $errors, "{$n}칸 ".($wide ? '넓음' : '좁음').' 규칙 겨룸 없음');
            $cols = $wide ? 5 : 3;
            $want = [];
            $got = [];
            for ($k = 1; $k <= $n; $k++) {
                $line = intdiv($k - 1, $cols);
                $c = ($k - 1) % $cols + 1;
                $want[] = [[2 * $line + 1, $c], [2 * $line + 2, $c]];
                $got[] = [$at[2 * $k - 1] ?? null, $at[2 * $k] ?? null];
            }
            T::same($want, $got, "{$n}칸 ".($wide ? '넓음' : '좁음').' 자리(칸 이름 줄 · 그 아래 칸 줄, 열)');
        }
    }
    [$nine] = g7b_st_place(9, true);
    T::same([[1, 5], [3, 1], [3, 4]], [$nine[9], $nine[11], $nine[17]], '9칸 넓음 = 5 + 4');
    [$nineN] = g7b_st_place(9, false);
    T::same([[1, 3], [3, 1], [5, 3]], [$nineN[5], $nineN[7], $nineN[17]], '9칸 좁음 = 3 + 3 + 3');
});

T::case('설정 표 — 5칸 규칙은 0.11.0 SNS 표와 글자까지 같음, 표 크기가 달라도 같은 줄 규칙은 같은 글자(CSS 공유)', function (): void {
    $w = 'gbuilder:@[800px]:';
    $sns = 'gbuilder:[&>:nth-child(odd)]:order-1 gbuilder:[&>:nth-child(even)]:order-2'
        .' gbuilder:[&>:nth-child(n+7):nth-child(odd)]:order-3 gbuilder:[&>:nth-child(n+7):nth-child(even)]:order-4'
        .' '.$w.'[&>:nth-child(n+7):nth-child(odd):nth-child(n)]:order-1 '.$w.'[&>:nth-child(n+7):nth-child(even):nth-child(n)]:order-2'
        .' gbuilder:[&>:nth-child(8)]:col-start-1 '.$w.'[&>:nth-child(8):nth-child(n)]:col-start-auto';
    T::same($sns, AdminLayoutGenerator::settingsLines(5, $w), '5칸');
    T::same('gbuilder:[&>:nth-child(odd)]:order-1 gbuilder:[&>:nth-child(even)]:order-2', AdminLayoutGenerator::settingsLines(3, $w), '3칸은 한 줄(줄 규칙 없음)');
    $eight = explode(' ', AdminLayoutGenerator::settingsLines(8, $w));
    $nine = explode(' ', AdminLayoutGenerator::settingsLines(9, $w));
    T::same([], array_values(array_diff($eight, $nine)), '8칸 규칙은 모두 9칸 규칙 안에 있음');
});

/** a generator whose private table methods are called directly (synthetic fields) */
function g7b_st_call(string $method, mixed ...$args): mixed
{
    $g = new AdminLayoutGenerator(BlockRegistry::defaults());
    $m = new ReflectionMethod($g, $method);

    return $m->invoke($g, ...$args);
}

T::case('설정 표 — 드롭다운·스위치·숫자 칸: 값과 바꾸는 식은 한 줄 폼과 같음, 칸 이름으로 이름 붙음', function (): void {
    $all = [
        'mode' => ['kind' => 'enum', 'values' => ['a', 'b'], 'default' => 'a', 'row' => 'settings'],
        'on' => ['kind' => 'bool', 'default' => true, 'row' => 'settings'],
        'px' => ['kind' => 'int', 'min' => 8, 'max' => 400, 'default' => 40, 'row' => 'settings'],
    ];
    $table = g7b_st_call('settingsRow', 'x', $all, $all);
    $kids = $table['children'][0]['children'];
    T::same(['Label', 'Select', 'Label', 'Toggle', 'Label', 'Input'], array_column($kids, 'name'), '이름 → 칸 순서, 선언 순서대로');
    $gc = ' '.$table['children'][0]['props']['className'].' ';
    T::true(str_contains($gc, ' gbuilder:grid-cols-[repeat(3,minmax(auto,16rem))] ') && str_contains($gc, ' gbuilder:@[800px]:grid-cols-[repeat(3,minmax(auto,16rem))] '), '열 수는 칸 수를 넘지 않음(3칸 → 3열), 열은 내용 폭 이상 16rem 이하');
    T::same('16rem', AdminLayoutGenerator::SETTINGS_COL_MAX, '열 상한 16rem = 칸 이름 상한 12rem + 드롭다운 여백·화살표 몫');
    $two = g7b_st_call('settingsRow', 'x', array_slice($all, 0, 2), $all)['children'][0]['props']['className'];
    T::true(str_contains(' '.$two.' ', ' gbuilder:@[800px]:grid-cols-[repeat(2,minmax(auto,16rem))] ') && ! str_contains($two, ',auto)]'), '2칸 표도 넓은 폭에서 열이 16rem 을 넘지 않음(남는 폭은 오른쪽 빈자리)');
    foreach (['mode' => 1, 'on' => 3, 'px' => 5] as $name => $k) {
        $line = g7b_st_call('field', 'x', $name, $all[$name], "blk.props?.{$name}", fn (string $v): string => "M({$name}: {$v})");
        $one = $line['children'][1];
        $mine = g7b_st_call('settingsControl', 'x', $name, $all[$name], "gbuilder-admin-f-x-{$name}");
        T::same([$one['name'], $one['props']['value'] ?? null, $one['props']['checked'] ?? null, $one['props']['options'] ?? null], [$mine['name'], $mine['props']['value'] ?? null, $mine['props']['checked'] ?? null, $mine['props']['options'] ?? null], $name.' 값 식이 한 줄 폼과 같음');
        T::same([1, 'setState', 'change'], [count($kids[$k]['actions']), $kids[$k]['actions'][0]['handler'], $kids[$k]['actions'][0]['type']], $name.' 바뀔 때 상태 하나만 바꿈');
        T::true(str_contains((string) $kids[$k]['actions'][0]['params']['sections'], "props: {...b.props, {$name}: "), $name.' 바꾸는 식은 자기 칸만');
        T::same(null, $kids[$k]['if'] ?? null, $name.' 칸에 if 없음(늘 그려짐)');
    }
    T::same([null, '$t:g7-builder.admin.field.x.on', 'gbuilder:self-center'], [$kids[3]['props']['aria-labelledby'] ?? null, $kids[3]['props']['ariaLabel'] ?? null, $kids[3]['props']['className'] ?? null], '스위치는 ariaLabel 로 이름, 줄 가운데');
    T::same("{{'gb-set-x-px-' + ci + '-' + bi}}", $kids[5]['props']['aria-labelledby'] ?? null, '숫자 칸 이름 = 칸 이름');
    T::true(str_contains(' '.$kids[0]['props']['className'].' ', ' gbuilder:max-w-48 ') && str_contains(' '.$kids[0]['props']['className'].' ', ' gbuilder:break-keep '), '긴 칸 이름은 12rem 에서 낱말 단위로 줄을 바꿈(열이 넓어지지 않게)');
    T::same(['number', 8, 400, 1], [$kids[5]['props']['type'], $kids[5]['props']['min'], $kids[5]['props']['max'], $kids[5]['props']['step']], '숫자 칸 범위');
    T::true(str_contains($kids[5]['props']['className'], 'gbuilder:disabled:opacity-50'), '숫자 칸은 쓰이지 않을 때 흐림');
});

T::case('설정 표 — 조건부 칸(show_when·hide_when)은 숨기지 않고 흐림: disabled = 예전 숨김 조건의 반대, 칸 이름도 흐림', function (): void {
    $all = [
        'pos' => ['kind' => 'enum', 'values' => ['below', 'overlay'], 'default' => 'below', 'row' => 'settings'],
        'layer' => ['kind' => 'enum', 'values' => ['55', '60'], 'default' => '60', 'row' => 'settings', 'show_when' => ['pos', 'overlay']],
        'auto' => ['kind' => 'bool', 'default' => false, 'row' => 'settings', 'show_when' => ['pos', 'overlay']],
        'h' => ['kind' => 'int', 'min' => 1, 'max' => 9, 'default' => 4, 'row' => 'settings', 'show_when' => ['pos', 'overlay'], 'hide_when' => "blk.props?.x === 'y'"],
    ];
    $kids = g7b_st_call('settingsRow', 'x', $all, $all)['children'][0]['children'];
    $show = "(blk.props?.pos ?? 'below') === 'overlay'";
    T::same([null, null], [$kids[1]['props']['disabled'] ?? null, $kids[0]['props']['data-off'] ?? null], '조건 없는 칸은 늘 쓰임');
    foreach ([3 => $show, 5 => $show, 7 => $show." && !(blk.props?.x === 'y')"] as $k => $inUse) {
        T::same(['{{!('.$inUse.')}}', '{{!('.$inUse.')}}'], [$kids[$k]['props']['disabled'] ?? null, $kids[$k - 1]['props']['data-off'] ?? null], $kids[$k]['name'].' 흐림 조건');
        T::true(str_contains($kids[$k - 1]['props']['className'], 'gbuilder:data-[off=true]:opacity-50'), $kids[$k]['name'].' 칸 이름 흐림');
        T::same(1, count($kids[$k]['actions']), $kids[$k]['name'].' 동작은 값 바꾸기 하나뿐(조건이 바뀌어도 값을 지우지 않음)');
    }
    // the one-field-per-line form wrote the same condition in `if` (hidden) — the table only turns it round
    $line = g7b_st_call('blockField', 'x', 'layer', $all['layer'], $all)[0];
    T::same("{{blk.type === 'x' && {$show}}}", $line['if'], '한 줄 폼의 숨김 조건과 같은 글자');
});

/** blocks drawn with a settings table: the fields in it (declaration order) and the field the table follows */
const G7B_ST_BLOCKS = [
    'social' => [['display', 'new_tab', 'size', 'shape', 'align'], 'items'],
    // the image block's text fields (caption title, caption, link) come before the table
    'image' => [['decorative', 'caption_pos', 'caption_v', 'overlay', 'fit', 'radius', 'align', 'max_width'], 'href'],
    'slider' => [['ratio', 'fit', 'caption_pos', 'caption_v', 'overlay', 'autoplay', 'interval', 'arrows', 'dots'], 'items'],
    'hero' => [['heading', 'align', 'height', 'background', 'overlay'], 'buttons'],
];

/**
 * The eight blocks drawn with a table — the fields in it and the field the table follows (null: the
 * table is the first thing of the block's form)
 */
const G7B_ST_BLOCKS2 = [
    'spacer' => [['height_px', 'line', 'thickness', 'tone', 'line_width'], null],
    'stats' => [['cols', 'cols_mobile', 'style', 'animate'], 'items'],
    'faq' => [['mode', 'open_first', 'style'], 'items'],
    'cta' => [['align', 'inner', 'padding'], 'buttons'],
    'grid' => [['cols', 'cols_mobile', 'style'], 'items'],
    // S2: the title and caption (text) come before the table
    'youtube' => [['aspect', 'height_mode', 'height', 'start'], 'caption'],
    'text' => [['size', 'align'], 'body'],
    'button' => [['align', 'stack_mobile'], 'buttons'],
    'popular' => [['limit', 'period'], 'boards'],
    'map' => [['height', 'radius'], 'caption'],
];

T::case('설정 표 — 인기글·지도: 두 칸 표, 값은 한 줄 폼 때와 같은 식으로 읽고 바꿈, 다른 게시판 블록의 개수 칸은 한 줄 그대로', function (): void {
    $registry = BlockRegistry::defaults();
    $layout = (new AdminLayoutGenerator($registry))->build();
    foreach (['popular' => ['Input', 'Select'], 'map' => ['Input', 'Select']] as $type => $names) {
        $kids = g7b_st_node($layout, 'gbuilder-admin-set-'.$type)[0]['children'][0]['children'] ?? [];
        T::same(['Label', $names[0], 'Label', $names[1]], array_column($kids, 'name'), $type.' 이름·칸 두 쌍');
        T::same([1, 1, false, false], [count($kids[1]['actions']), count($kids[3]['actions']), isset($kids[1]['props']['disabled']), isset($kids[3]['props']['disabled'])], $type.' 동작은 자기 값 바꾸기 하나뿐, 흐린 칸 없음');
        foreach ([1, 3] as $k) {
            $name = substr((string) $kids[$k]['props']['data-testid'], strlen("gbuilder-admin-f-{$type}-"));
            $f = $registry->get($type)->fields()[$name];
            unset($f['row']);
            $line = g7b_st_call('blockField', $type, $name, $f, $registry->get($type)->fields())[0]['children'][1];
            T::same([$line['props']['value'], $line['props']['min'] ?? null, $line['props']['max'] ?? null, $line['props']['options'] ?? null, $line['actions']], [$kids[$k]['props']['value'], $kids[$k]['props']['min'] ?? null, $kids[$k]['props']['max'] ?? null, $kids[$k]['props']['options'] ?? null, $kids[$k]['actions']], "{$type}.{$name} 값·범위·선택지·바꾸는 식이 한 줄 폼과 글자 그대로 같음");
        }
    }
    foreach (['recent', 'ticker', 'gallery', 'webzine'] as $type) {
        T::same(false, isset($registry->get($type)->fields()['limit']['row']), $type.' 개수 칸은 표 선언 없음');
    }
});

T::case('설정 표 — 숫자 칸은 드롭다운과 같은 높이 식(고정 높이를 풀고 같은 여백·글자 크기), 다크 테두리는 둘 다 gray-500', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $kids = g7b_st_node($layout, 'gbuilder-admin-set-spacer')[0]['children'][0]['children'] ?? [];
    $cls = static fn (array $n): array => array_values(array_filter(explode(' ', (string) $n['props']['className']), static fn (string $c): bool => preg_match('/(:|^)(text-(xs|sm)|py-|border(-|$)|h-|min-h-)/', substr($c, 9)) === 1));
    T::same(['Input', 'Select'], [$kids[1]['name'], $kids[3]['name']], '간격 블록 앞 두 칸');
    T::same($cls($kids[3]), array_values(array_diff($cls($kids[1]), ['gbuilder:h-auto'])), '높이를 정하는 클래스가 같음(h-auto 만 더 있음)');
    T::true(in_array('gbuilder:h-auto', $cls($kids[1]), true), '코어 입력 칸의 고정 높이를 풂');
    foreach ([$kids[1], $kids[3]] as $n) {
        T::true(str_contains((string) $n['props']['className'], ' gbuilder:dark:border-gray-500 ') && ! str_contains((string) $n['props']['className'], 'dark:border-gray-600'), $n['name'].' 다크 테두리');
    }
    $css = (string) preg_replace('/\s+/', '', (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css'));
    T::true(str_contains($css, '.gbuilder\:h-auto{height:auto') && str_contains($css, '.gbuilder\:dark\:border-gray-500'), '두 클래스가 빌드된 CSS 에 있음');
});

T::case('설정 표 — 간격 「높이(px)」: 짧은 칸 이름, 범위는 도움말(칸 이름의 마우스 안내 + 입력 칸의 설명 — 숫자 입력은 설명을 직접 가짐)', function (): void {
    $lang = static fn (string $code): array => json_decode((string) file_get_contents(dirname(__DIR__, 2)."/resources/lang/{$code}.json"), true)['admin'] ?? [];
    T::same(['높이(px)', '0~240 — 모바일도 같음', 'Height (px)', '0–240 — same on mobile'], [$lang('ko')['field']['spacer']['height_px'], $lang('ko')['spacer_height_hint'], $lang('en')['field']['spacer']['height_px'], $lang('en')['spacer_height_hint']], '문구 ko·en');
    $kids = g7b_st_node((new AdminLayoutGenerator(BlockRegistry::defaults()))->build(), 'gbuilder-admin-set-spacer')[0]['children'][0]['children'] ?? [];
    $desc = end($kids);
    T::same('$t:g7-builder.admin.spacer_height_hint', $kids[0]['props']['title'] ?? null, '칸 이름에 마우스 안내');
    T::same(['Span', '$t:g7-builder.admin.spacer_height_hint', 'gbuilder:sr-only', $kids[1]['props']['aria-describedby'] ?? null], [$desc['name'], $desc['text'] ?? null, $desc['props']['className'] ?? null, $desc['props']['id'] ?? ''], '숨은 설명이 입력 칸의 설명으로 이어짐');
    T::same($kids[0]['props']['id'], $kids[1]['props']['aria-labelledby'] ?? null, '이름은 칸 이름만(설명이 두 번 읽히지 않게)');
});

T::case('설정 표 — 유튜브 안내: 제목 설명은 제목 칸 아래, 시작 시각 안내는 시작 시각 이야기만', function (): void {
    $lang = static fn (string $code): array => json_decode((string) file_get_contents(dirname(__DIR__, 2)."/resources/lang/{$code}.json"), true)['admin'] ?? [];
    T::same('제목은 재생 단추와 플레이어의 이름이고, 비우면 「동영상」입니다.', $lang('ko')['youtube_title_note'], '문장은 예전 그대로');
    T::same([false, false], [str_contains($lang('ko')['youtube_start_note'], '제목'), str_contains($lang('en')['youtube_start_note'], 'title')], '시작 시각 안내에서 빠짐');
    $card = g7b_st_node((new AdminLayoutGenerator(BlockRegistry::defaults()))->build(), 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}')[0]['children'] ?? [];
    $forms = array_values(array_filter($card, static fn (array $f): bool => str_contains((string) ($f['if'] ?? ''), "blk.type === 'youtube'")));
    $at = null;
    foreach ($forms as $i => $f) {
        if (str_contains((string) json_encode($f), '"gbuilder-admin-f-youtube-title"')) {
            $at = $i;
        }
    }
    T::same(['gbuilder-admin-note-youtube-title', '$t:g7-builder.admin.youtube_title_note', g7b_open_if("{{blk.type === 'youtube'}}")], [$forms[$at + 1]['props']['data-testid'] ?? null, $forms[$at + 1]['text'] ?? null, $forms[$at + 1]['if'] ?? null], '제목 칸 바로 아래, 칸 이름 없이');
});

T::case('설정 표 — 배너: 5칸(넓음 5 · 좁음 3 + 2), 제목 단계 안내는 표 아래, 배경색·배경 그림 칸은 표 뒤에 그대로(숨김)', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $forms = g7b_st_node($layout, 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}')[0]['children'] ?? [];
    $ids = array_map(static fn (array $f): string => (string) ($f['props']['data-testid'] ?? ''), $forms);
    $at = array_search('gbuilder-admin-set-hero', $ids, true);
    T::same('gbuilder-admin-hero-heading-note', $ids[$at + 1] ?? null, '제목 단계 안내는 표 바로 아래');
    $rest = (string) json_encode(array_slice($forms, $at + 2, 2));
    T::true(str_contains($rest, 'gbuilder-admin-f-hero-bg_color') && str_contains($rest, 'gbuilder-admin-f-hero-bg_upload-cell'), '배경색·배경 그림 칸은 표 다음');
    $kids = $forms[$at]['children'][0]['children'];
    T::same("{{!((blk.props?.background ?? 'none') === 'image')}}", $kids[9]['props']['disabled'] ?? null, '덮개는 이미지 배경이 아니면 흐림');
    T::same(4, count(array_filter($kids, static fn (array $k): bool => isset($k['props']['disabled']) === false && $k['name'] === 'Select')), '나머지 네 칸은 늘 쓰임');
});

T::case('설정 표 — 슬라이더: 9칸(넓음 5 + 4 · 좁음 3 + 3 + 3), 자동 넘김 안내는 표 아래, 겹침 캡션 두 칸은 흐림', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $forms = g7b_st_node($layout, 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}')[0]['children'] ?? [];
    $ids = array_map(static fn (array $f): string => (string) ($f['props']['data-testid'] ?? ''), $forms);
    $at = array_search('gbuilder-admin-set-slider', $ids, true);
    T::same('gbuilder-admin-note-slider-autoplay', $ids[$at + 1] ?? null, '안내 줄은 표 바로 아래');
    T::same(g7b_open_if("{{blk.type === 'slider'}}"), $forms[$at + 1]['if'] ?? null, '안내 줄은 늘 보임(칸도 늘 그려짐)');
    $kids = $forms[$at]['children'][0]['children'];
    T::same(['Select', 'Select', 'Select', 'Select', 'Select', 'Toggle', 'Select', 'Toggle', 'Toggle'], array_column(array_values(array_filter($kids, static fn (array $k): bool => $k['name'] !== 'Label')), 'name'), '드롭다운 6 · 스위치 3');
    foreach (['caption_v' => 7, 'overlay' => 9] as $n => $k) {
        T::same("{{!((blk.props?.caption_pos ?? 'below') === 'overlay')}}", $kids[$k]['props']['disabled'] ?? null, $n.' 겹침이 아니면 흐림');
    }
    T::same(false, isset($kids[11]['props']['disabled']), '자동 넘김 스위치는 늘 쓰임');
});

/** @return list<array<string, mixed>> nodes whose props carry the given test id (this file runs before the shared helpers load) */
function g7b_st_node(mixed $tree, string $testId): array
{
    $out = [];
    if (is_array($tree)) {
        if (($tree['props']['data-testid'] ?? null) === $testId) {
            $out[] = $tree;
        }
        foreach ($tree as $v) {
            array_push($out, ...g7b_st_node($v, $testId));
        }
    }

    return $out;
}

T::case('설정 표 — 블록별: 표 안 칸(선언 순서)·표 자리(글자 칸 뒤, 그 밖에는 첫 표 칸이 선언된 곳)·칸마다 하나뿐', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $forms = g7b_st_node($layout, 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}')[0]['children'] ?? [];
    $registry = BlockRegistry::defaults();
    foreach (G7B_ST_BLOCKS as $type => [$names, $before]) {
        $table = g7b_st_node($layout, 'gbuilder-admin-set-'.$type);
        T::same(1, count($table), $type.' 표 하나');
        $kids = $table[0]['children'][0]['children'];
        $cells = array_values(array_filter($kids, static fn (array $k): bool => $k['name'] !== 'Label' && $k['name'] !== 'Span'));
        T::same(array_map(static fn (string $n): string => "gbuilder-admin-f-{$type}-{$n}", $names), array_map(static fn (array $c): string => $c['props']['data-testid'], $cells), $type.' 표 안 칸 = 선언 순서');
        $declared = array_keys(array_filter($registry->get($type)->fields(), static fn (array $f): bool => ($f['row'] ?? '') === 'settings'));
        T::same($names, $declared, $type.' 선언의 표 칸');
        foreach ($names as $n) {
            T::same(1, count(g7b_st_node($layout, "gbuilder-admin-f-{$type}-{$n}")), "{$type}.{$n} 칸은 표 안 하나뿐");
        }
        // the table comes right after the field before its first field in the block's form
        $ids = array_map(static fn (array $f): string => (string) ($f['props']['data-testid'] ?? ''), $forms);
        $at = array_search('gbuilder-admin-set-'.$type, $ids, true);
        $prev = $forms[$at - 1] ?? [];
        T::true($at !== false && str_contains((string) json_encode($prev), "gbuilder-admin-f-{$type}-{$before}"), "{$type} 표는 {$before} 바로 뒤");
    }
});

T::case('설정 표 — Tab 차례 = 읽는 차례: 모든 표에서 자식은 이름·칸 차례(선언 순서)이고 줄 규칙이 그 차례를 줄마다 왼쪽부터 놓음, 양수 tabindex 없음', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $registry = BlockRegistry::defaults();
    $seen = 0;
    foreach ($registry->names() as $type) {
        $table = g7b_st_node($layout, 'gbuilder-admin-set-'.$type)[0] ?? null;
        if ($table === null) {
            continue;
        }
        $seen++;
        $kids = $table['children'][0]['children'];
        $cells = array_values(array_filter($kids, static fn (array $k): bool => $k['name'] !== 'Span'));
        $n = intdiv(count($cells), 2);
        $declared = array_keys(array_filter($registry->get($type)->fields(), static fn (array $f): bool => ($f['row'] ?? '') === 'settings'));
        $got = [];
        for ($k = 0; $k < $n; $k++) {
            $got[] = [$cells[2 * $k]['name'], str_replace("gbuilder-admin-f-{$type}-", '', (string) $cells[2 * $k + 1]['props']['data-testid'])];
        }
        T::same(array_map(static fn (string $f): array => ['Label', $f], $declared), $got, $type.' 자식 차례 = 이름, 칸(선언 순서)');
        T::same($cells, array_slice($kids, 0, 2 * $n), $type.' 숨은 설명은 짝 뒤에');
        // where the line rules put control k (line, column): the order of the children is the reading order
        foreach ([false, true] as $wide) {
            [$at] = g7b_st_place($n, $wide);
            $order = range(1, $n);
            usort($order, static fn (int $a, int $b): int => $at[2 * $a] <=> $at[2 * $b]);
            T::same(range(1, $n), $order, $type.($wide ? ' 넓은' : ' 좁은').' 폭에서 보이는 차례 = 초점 차례');
        }
        T::same(0, preg_match('/"tab[iI]ndex"/', (string) json_encode($table)), $type.' tabindex 지정 없음');
    }
    T::same(14, $seen, '표가 있는 블록 14종');
    T::same('decorative', array_key_first(array_filter($registry->get('image')->fields(), static fn (array $f): bool => ($f['row'] ?? '') === 'settings')), '이미지 표의 첫 칸은 장식 이미지 — 화면에서도 Tab 으로도 처음');
});

/**
 * A generator over one made-up block 'x' with the given fields (for rules no shipped block shows yet).
 *
 * @param  array<string, array<string, mixed>>  $fields
 */
function g7b_st_fake(array $fields): AdminLayoutGenerator
{
    $block = new class($fields) implements \Plugins\G7\Builder\Schema\Blocks\BlockType
    {
        /** @param array<string, array<string, mixed>> $f */
        public function __construct(private array $f) {}

        public function type(): string
        {
            return 'x';
        }

        public function fields(): array
        {
            return $this->f;
        }

        public function view(array $props, ?string $tone = null): array
        {
            return [];
        }
    };

    return new AdminLayoutGenerator(new BlockRegistry([$block]));
}

/** @return list<array<string, mixed>> the form nodes of block 'x' */
function g7b_st_forms(AdminLayoutGenerator $g): array
{
    $m = new ReflectionMethod($g, 'blockForms');

    return $m->invoke($g, 'x', []);
}

T::case('설정 표 — 표 칸의 안내 줄은 한 줄 폼과 같은 표시 조건(show_when·hide_when·note_always):칸은 흐려도 안내는 예전처럼 숨음', function (): void {
    $fields = [
        'mode' => ['kind' => 'enum', 'values' => ['auto', 'fixed'], 'default' => 'auto', 'row' => 'settings'],
        // like the video height: in use only while fixed and not upright, its note shown whenever not upright
        'h' => ['kind' => 'int', 'min' => 1, 'max' => 9, 'default' => 4, 'show_when' => ['mode', 'fixed'], 'hide_when' => "blk.props?.up === true", 'note' => 'n_h', 'note_always' => true, 'row' => 'settings'],
        // a note that goes with its field (no note_always)
        'g' => ['kind' => 'enum', 'values' => ['a', 'b'], 'default' => 'a', 'show_when' => ['mode', 'fixed'], 'note' => 'n_g', 'row' => 'settings'],
        'k' => ['kind' => 'bool', 'default' => false, 'note' => 'n_k', 'row' => 'settings'],
    ];
    $forms = g7b_st_forms(g7b_st_fake($fields));
    $notes = [];
    foreach ($forms as $node) {
        $id = (string) ($node['props']['data-testid'] ?? '');
        if (str_starts_with($id, 'gbuilder-admin-note-x-')) {
            $notes[substr($id, strlen('gbuilder-admin-note-x-'))] = $node['if'] ?? null;
        }
    }
    $ids = array_map(static fn (array $f): string => (string) ($f['props']['data-testid'] ?? ''), $forms);
    T::same(['gbuilder-admin-set-x', 'gbuilder-admin-note-x-h', 'gbuilder-admin-note-x-g', 'gbuilder-admin-note-x-k'], $ids, '표 다음에 안내 줄(칸 선언 순서)');
    $one = static function (string $name) use ($fields): ?string {
        $f = $fields[$name];
        unset($f['row']);
        $line = g7b_st_call('blockField', 'x', $name, $f, $fields);

        return $line[1]['if'] ?? null;
    };
    foreach (['h', 'g', 'k'] as $name) {
        T::same($one($name), $notes[$name] ?? null, $name.' 안내 조건 = 한 줄 폼의 안내 조건(글자 그대로)');
    }
    T::same("{{blk.type === 'x' && !(blk.props?.up === true)}}", $notes['h'] ?? null, 'note_always: 흐린 동안에도 보이되 hide_when 이면 숨음');
    T::same("{{blk.type === 'x' && (blk.props?.mode ?? 'auto') === 'fixed'}}", $notes['g'] ?? null, 'note_always 없음: 칸이 쓰일 때만 보임');
    T::same("{{blk.type === 'x'}}", $notes['k'] ?? null, '조건 없는 칸의 안내는 늘 보임');
});

T::case('설정 표 — 켜기/끄기 칸을 흐림 조건으로(off_unless):스위치가 켜져 보일 때만 쓰임, 값은 지우지 않음', function (): void {
    $all = [
        'auto' => ['kind' => 'bool', 'default' => false, 'row' => 'settings'],
        'iv' => ['kind' => 'enum', 'values' => ['4', '6'], 'default' => '6', 'off_unless' => 'auto', 'row' => 'settings'],
        // a yes/no drawn as a two-way dropdown, on by default: on unless saved as false
        'nt' => ['kind' => 'bool', 'default' => true, 'as' => 'choice', 'row' => 'settings'],
        'z' => ['kind' => 'int', 'min' => 1, 'max' => 9, 'default' => 4, 'off_unless' => 'nt', 'show_when' => ['iv', '4'], 'row' => 'settings'],
    ];
    $kids = g7b_st_call('settingsRow', 'x', $all, $all)['children'][0]['children'];
    T::same(['{{!(blk.props?.auto === true)}}', '{{!(blk.props?.auto === true)}}'], [$kids[3]['props']['disabled'] ?? null, $kids[2]['props']['data-off'] ?? null], '스위치가 꺼져 보이면(저장 안 됨·false) 흐림 — 스위치의 checked 식과 같은 판정');
    T::same('{{blk.props?.auto === true}}', $kids[1]['props']['checked'] ?? null, '그 스위치의 checked 식');
    T::same("{{!((blk.props?.iv ?? '6') === '4' && blk.props?.nt !== false)}}", $kids[7]['props']['disabled'] ?? null, '두 갈래 드롭다운(기본 켬)은 false 일 때만 꺼짐, show_when 과 함께');
    T::same([1, 1], [count($kids[3]['actions']), count($kids[7]['actions'])], '흐린 칸의 동작은 자기 값 바꾸기 하나뿐(값을 지우지 않음)');
    T::same(null, $kids[1]['props']['disabled'] ?? null, '조건 칸 자신은 늘 쓰임');
    foreach (['bool 아닌 칸' => ['iv' => $all['iv'], 'm' => ['kind' => 'enum', 'values' => ['a'], 'default' => 'a', 'off_unless' => 'iv', 'row' => 'settings']],
        '없는 칸' => ['iv' => $all['iv'], 'm' => ['kind' => 'enum', 'values' => ['a'], 'default' => 'a', 'off_unless' => 'nope', 'row' => 'settings']]] as $what => $f) {
        $threw = false;
        try {
            g7b_st_call('settingsRow', 'x', $f, $f);
        } catch (RuntimeException) {
            $threw = true;
        }
        T::true($threw, 'off_unless 가 '.$what.'을 가리키면 거부');
    }
    $threw = false;
    try {
        g7b_st_forms(g7b_st_fake(['auto' => $all['auto'], 'iv' => ['kind' => 'enum', 'values' => ['4', '6'], 'default' => '6', 'off_unless' => 'auto']]));
    } catch (RuntimeException) {
        $threw = true;
    }
    T::true($threw, 'off_unless 는 표 안 칸에만(한 줄 폼에는 흐림이 없음)');
    // an option its place does not read is refused, never dropped without a word
    $line = ['kind' => 'enum', 'values' => ['a', 'b'], 'default' => 'a'];
    foreach ([['hint' => 'h'], ['as' => 'choice'], ['off_if_empty' => 'auto'], ['off_if' => ['auto', 'x']], ['note_always' => true]] as $extra) {
        foreach ([[], ['row' => 'settings']] as $place) {
            $where = ($place === [] ? 'a line of its own' : 'the table').': '.array_key_first($extra);
            $threw = false;
            try {
                g7b_st_forms(g7b_st_fake(['auto' => $all['auto'], 'nt' => $all['nt'], 'm' => $line + $extra + $place]));
            } catch (RuntimeException $e) {
                $threw = str_contains($e->getMessage(), 'is not read here: x.m');
            }
            T::same($place === [] || ! in_array(array_key_first($extra), ['hint', 'as'], true), $threw, $where);
        }
    }
    // the shipped case: the slider's interval is dimmed while autoplay is off
    $slider = g7b_st_node((new AdminLayoutGenerator(BlockRegistry::defaults()))->build(), 'gbuilder-admin-f-slider-interval')[0] ?? [];
    T::same('{{!(blk.props?.autoplay === true)}}', $slider['props']['disabled'] ?? null, '슬라이더 넘김 간격은 자동 넘김이 꺼져 있으면 흐림');
    T::same('autoplay', BlockRegistry::defaults()->get('slider')->fields()['interval']['off_unless'] ?? null, '선언: interval off_unless autoplay');
});

T::case('설정 표 — 이미지 「장식 이미지」: 짧은 칸 이름, 긴 설명은 도움말', function (): void {
    $lang = static function (string $code): array {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2)."/resources/lang/{$code}.json"), true)['admin'] ?? [];
    };
    [$ko, $en] = [$lang('ko'), $lang('en')];
    T::same(['장식 이미지', 'Decorative'], [$ko['field']['image']['decorative'] ?? null, $en['field']['image']['decorative'] ?? null], '칸 이름은 짧게');
    T::true(str_starts_with((string) ($ko['image_decorative_hint'] ?? ''), '대체 글을 비웁니다') && str_contains((string) ($en['image_decorative_hint'] ?? ''), 'kept when the image is linked'), '설명은 도움말 키로(ko·en 같은 뜻)');
    T::same('image_decorative_hint', BlockRegistry::defaults()->get('image')->fields()['decorative']['hint'] ?? null, '선언: decorative hint');
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $kids = g7b_st_node($layout, 'gbuilder-admin-set-image')[0]['children'][0]['children'] ?? [];
    T::same(['$t:g7-builder.admin.field.image.decorative', '$t:g7-builder.admin.image_decorative_hint'], [$kids[0]['text'] ?? null, $kids[0]['props']['title'] ?? null], '칸 이름 + 도움말(마우스를 올리면 보임)');
});

T::case('설정 표 — 도움말 있는 스위치: 화면 읽기 프로그램에도 도움말이 전달됨(스위치 이름 = 칸 이름: 도움말)', function (): void {
    $lang = static function (string $code): array {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2)."/resources/lang/{$code}.json"), true)['admin'] ?? [];
    };
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $switch = g7b_st_node($layout, 'gbuilder-admin-f-image-decorative')[0] ?? [];
    T::same(['Toggle', '$t:g7-builder.admin.field_hinted.image.decorative', null], [$switch['name'] ?? null, $switch['props']['ariaLabel'] ?? null, $switch['props']['title'] ?? null], '이름에 도움말까지(코어 스위치는 aria-describedby 를 받지 않음), 스위치에 마우스 안내는 없음(두 번 읽힘 — 마우스 안내는 옆의 칸 이름에)');
    foreach (['ko', 'en'] as $code) {
        $l = $lang($code);
        T::same($l['field']['image']['decorative'].': '.$l['image_decorative_hint'], $l['field_hinted']['image']['decorative'] ?? null, $code.' 스위치 이름 = 칸 이름 + ": " + 도움말(글자 그대로 — 둘이 어긋나지 않게)');
    }
    // every switch with a hint has such a name in both languages (made-up block: the generator only names the key)
    $kids = g7b_st_call('settingsRow', 'x', ['a' => ['kind' => 'bool', 'default' => false, 'hint' => 'h', 'row' => 'settings'], 'b' => ['kind' => 'bool', 'default' => false, 'row' => 'settings']], [])['children'][0]['children'];
    T::same(['$t:g7-builder.admin.field_hinted.x.a', '$t:g7-builder.admin.field.x.b'], [$kids[1]['props']['ariaLabel'] ?? null, $kids[3]['props']['ariaLabel'] ?? null], '도움말 없는 스위치는 칸 이름 그대로');
    $named = 0;
    foreach (BlockRegistry::defaults()->names() as $type) {
        foreach (BlockRegistry::defaults()->get($type)->fields() as $name => $f) {
            if (($f['kind'] ?? '') === 'bool' && ($f['as'] ?? '') !== 'choice' && ($f['row'] ?? '') === 'settings' && is_string($f['hint'] ?? null)) {
                $named++;
                T::true(is_string($lang('ko')['field_hinted'][$type][$name] ?? null) && is_string($lang('en')['field_hinted'][$type][$name] ?? null), "{$type}.{$name} 스위치 이름 키 ko·en");
            }
        }
    }
    T::same(1, $named, '도움말 있는 표 스위치는 지금 이미지 장식 하나');
});

T::case('설정 표 — 칸 순서 규칙:글자 입력 칸이 먼저, 표는 그 뒤 — 그림 칸·목록·그 밖의 칸은 표와의 앞뒤 그대로', function (): void {
    $enum = ['kind' => 'enum', 'values' => ['a', 'b'], 'default' => 'a', 'row' => 'settings'];
    $text = ['kind' => 'text', 'max' => 10, 'default' => ''];
    $fields = [
        't1' => $text,
        'list' => ['kind' => 'list', 'item' => ['q' => $text], 'min' => 0, 'max' => 3, 'default' => []],
        's1' => $enum,
        'c1' => ['kind' => 'color', 'default' => ''],
        't2' => ['kind' => 'multiline', 'max' => 10, 'default' => ''],
        's2' => $enum,
        'l1' => ['kind' => 'link', 'default' => ''],
    ];
    $forms = g7b_st_forms(g7b_st_fake($fields));
    $order = [];
    foreach ($forms as $node) {
        $json = (string) json_encode($node);
        if (($node['props']['data-testid'] ?? '') === 'gbuilder-admin-set-x') {
            $order[] = 'TABLE';
            continue;
        }
        foreach (['t1', 'list', 'c1', 't2', 'l1'] as $n) {
            // a list's controls carry the field's test id with a suffix (…-list-add)
            if (preg_match('/gbuilder-admin-f-x-'.$n.'["-]/', $json) === 1 && ! in_array($n, $order, true)) {
                $order[] = $n;
            }
        }
    }
    T::same(['t1', 'list', 't2', 'l1', 'TABLE', 'c1'], $order, '글자 칸(t2·l1)은 표 앞으로, 목록은 표 앞 그대로, 색 칸은 표 뒤 그대로(같은 종류끼리는 선언 순서)');
    $registry = BlockRegistry::defaults();
    T::same(['src', 'upload', 'focus', 'alt', 'decorative', 'caption_pos', 'caption_title', 'caption', 'caption_v', 'overlay', 'href', 'fit', 'radius', 'align', 'max_width'], array_keys($registry->get('image')->fields()), '이미지 선언 순서는 그대로(저장 자료의 키 순서와 새 블록 기본값이 바뀌지 않게 — 화면 순서는 생성기가 정함)');
    // the shipped blocks: no text field after the table, and what is not text keeps its side of the table
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $card = g7b_st_node($layout, 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}')[0]['children'] ?? [];
    foreach ($registry->names() as $type) {
        $ids = [];
        foreach ($card as $node) {
            if (str_contains((string) ($node['if'] ?? ''), "blk.type === '{$type}'")) {
                $ids[] = (string) json_encode($node);
            }
        }
        $at = null;
        foreach ($ids as $i => $j) {
            if (str_contains($j, '"gbuilder-admin-set-'.$type.'"')) {
                $at = $i;
            }
        }
        if ($at === null) {
            continue;
        }
        foreach ($registry->get($type)->fields() as $name => $f) {
            if (! in_array($f['kind'] ?? '', ['text', 'multiline', 'link'], true) || ($f['hidden'] ?? false) === true) {
                continue;
            }
            $where = null;
            foreach ($ids as $i => $j) {
                if (str_contains($j, "\"gbuilder-admin-f-{$type}-{$name}\"")) {
                    $where = $i;
                }
            }
            T::true($where !== null && $where < $at, "{$type}.{$name} 글자 칸은 표 앞");
        }
    }
});

T::case('설정 표 2단계 — 블록별: 표 안 칸(선언 순서)·표 자리·칸마다 하나뿐·드롭다운·스위치·숫자 칸만', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $card = g7b_st_node($layout, 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}')[0]['children'] ?? [];
    $registry = BlockRegistry::defaults();
    foreach (G7B_ST_BLOCKS2 as $type => [$names, $before]) {
        $table = g7b_st_node($layout, 'gbuilder-admin-set-'.$type);
        T::same(1, count($table), $type.' 표 하나');
        $kids = $table[0]['children'][0]['children'] ?? [];
        $cells = array_values(array_filter($kids, static fn (array $k): bool => $k['name'] !== 'Label' && $k['name'] !== 'Span'));
        T::same(array_map(static fn (string $n): string => "gbuilder-admin-f-{$type}-{$n}", $names), array_map(static fn (array $c): string => $c['props']['data-testid'], $cells), $type.' 표 안 칸 = 선언 순서');
        T::same([], array_values(array_diff(array_column($cells, 'name'), ['Select', 'Toggle', 'Input'])), $type.' 표 안은 드롭다운·스위치·숫자 칸뿐');
        $declared = array_keys(array_filter($registry->get($type)->fields(), static fn (array $f): bool => ($f['row'] ?? '') === 'settings'));
        T::same($names, $declared, $type.' 선언의 표 칸');
        foreach ($names as $n) {
            T::same(1, count(g7b_st_node($layout, "gbuilder-admin-f-{$type}-{$n}")), "{$type}.{$n} 칸은 표 안 하나뿐");
        }
        $forms = array_values(array_filter($card, static fn (array $f): bool => str_contains((string) ($f['if'] ?? ''), "blk.type === '{$type}'")));
        $ids = array_map(static fn (array $f): string => (string) ($f['props']['data-testid'] ?? ''), $forms);
        $at = array_search('gbuilder-admin-set-'.$type, $ids, true);
        if ($before === null) {
            T::same(0, $at, "{$type} 표가 폼 맨 앞");
        } else {
            T::true($at !== false && $at > 0 && str_contains((string) json_encode($forms[$at - 1]), "gbuilder-admin-f-{$type}-{$before}"), "{$type} 표는 {$before} 바로 뒤");
        }
    }
});

T::case('설정 표 — 표 아래 안내가 여럿이면 안내 앞에 칸 이름, 하나면 그대로(문구는 그대로)', function (): void {
    $enum = ['kind' => 'enum', 'values' => ['a', 'b'], 'default' => 'a', 'row' => 'settings'];
    $two = g7b_st_forms(g7b_st_fake(['p' => $enum + ['note' => 'n_p'], 'q' => $enum, 'r' => ['kind' => 'int', 'min' => 0, 'max' => 9, 'default' => 0, 'note' => 'n_r', 'row' => 'settings']]));
    $notes = array_values(array_filter($two, static fn (array $f): bool => str_starts_with((string) ($f['props']['data-testid'] ?? ''), 'gbuilder-admin-note-x-')));
    T::same(2, count($notes), '안내 둘');
    foreach (['p' => 'n_p', 'r' => 'n_r'] as $name => $key) {
        $n = array_values(array_filter($notes, static fn (array $f): bool => $f['props']['data-testid'] === "gbuilder-admin-note-x-{$name}"))[0] ?? [];
        T::same(['$t:g7-builder.admin.field.x.'.$name, ':', '$t:g7-builder.admin.'.$key], [$n['children'][0]['text'] ?? null, $n['children'][1]['text'] ?? null, $n['children'][2]['text'] ?? null], $name.' 안내 = 칸 이름 + 쌍점 + 안내 문구(그대로)');
        T::same(null, $n['text'] ?? null, $name.' 안내 글은 자식 셋으로');
        T::same(['gbuilder:font-bold', null, null], [$n['children'][0]['props']['className'] ?? null, $n['children'][0]['if'] ?? null, $n['children'][1]['if'] ?? null], $name.' 칸 이름은 굵게(700), 다른 안내가 늘 보이면 이름도 늘');
    }
    // conditional notes: the name shows only while another note does
    $cond = g7b_st_forms(g7b_st_fake([
        'p' => $enum + ['note' => 'n_p', 'hide_when' => 'blk.props?.up === true'],
        'q' => $enum + ['note' => 'n_q'],
        's' => ['kind' => 'enum', 'values' => ['a'], 'default' => 'a', 'note' => 'n_s', 'hidden' => true, 'row' => 'settings'],
    ]));
    $by = [];
    foreach ($cond as $f) {
        $by[(string) ($f['props']['data-testid'] ?? '')] = $f;
    }
    $up = "(blk.type === 'x' && !(blk.props?.up === true))";
    T::same(['{{'.$up.'}}', '{{'.$up.'}}', null], array_map(static fn (array $c): ?string => $c['if'] ?? null, $by['gbuilder-admin-note-x-q']['children']), 'q 안내의 이름·쌍점은 p 안내가 보일 때만, 문구는 늘');
    T::same([null, null, null], array_map(static fn (array $c): ?string => $c['if'] ?? null, $by['gbuilder-admin-note-x-p']['children']), 'p 안내의 이름은 늘(q 안내가 늘 보임)');
    T::same(false, isset($by['gbuilder-admin-note-x-s']), '숨은 칸의 안내는 그리지도 세지도 않음');
    // the shipped case: an upright video hides the height note, so the start note stands alone, without a name
    $start = g7b_st_node((new AdminLayoutGenerator(BlockRegistry::defaults()))->build(), 'gbuilder-admin-note-youtube-start')[0] ?? [];
    $height = g7b_st_node((new AdminLayoutGenerator(BlockRegistry::defaults()))->build(), 'gbuilder-admin-note-youtube-height')[0] ?? [];
    // the height note is drawn only in the open block (the start note too), so its condition = the name condition + "open"
    T::same(g7b_open_if('{{'.substr((string) ($start['children'][0]['if'] ?? ''), 3, -3).'}}'), $height['if'] ?? null, '유튜브 시작 시각 안내의 이름 조건 = 높이 안내의 표시 조건');
    T::same('{{(', substr((string) ($start['children'][0]['if'] ?? ''), 0, 3), '이름 조건은 괄호로 묶은 한 식');
    $one = g7b_st_forms(g7b_st_fake(['p' => $enum + ['note' => 'n_p'], 'q' => $enum]));
    $note = array_values(array_filter($one, static fn (array $f): bool => ($f['props']['data-testid'] ?? '') === 'gbuilder-admin-note-x-p'))[0] ?? [];
    T::same(['$t:g7-builder.admin.n_p', null], [$note['text'] ?? null, $note['children'] ?? null], '안내 하나면 예전 그대로(칸 이름 없음)');
});

T::case('설정 표 — 받지 않는 것: 1칸·16칸, 글·그림 칸', function (): void {
    $enum = ['kind' => 'enum', 'values' => ['a'], 'default' => 'a', 'row' => 'settings'];
    foreach ([1, AdminLayoutGenerator::SETTINGS_MAX + 1] as $n) {
        $f = [];
        for ($i = 0; $i < $n; $i++) {
            $f['f'.$i] = $enum;
        }
        $threw = false;
        try {
            g7b_st_call('settingsRow', 'x', $f, $f);
        } catch (RuntimeException) {
            $threw = true;
        }
        T::true($threw, $n.'칸은 표로 그리지 않음');
    }
    $threw = false;
    try {
        $f = ['a' => $enum, 'b' => ['kind' => 'text', 'max' => 10, 'default' => '', 'row' => 'settings']];
        g7b_st_call('settingsRow', 'x', $f, $f);
    } catch (RuntimeException) {
        $threw = true;
    }
    T::true($threw, '글 칸은 표에 넣지 않음');
});
