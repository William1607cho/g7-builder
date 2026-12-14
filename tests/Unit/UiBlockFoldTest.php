<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutChecks;
use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;

/*
 * Block cards fold: one card open at a time (`_local.gbOpen` = its block id), all folded at first and whenever another
 * layout is loaded, a new block opens alone, up · down · drag and section tabs keep it, the head buttons never change it,
 * folding sets no unsaved mark and is never saved, a folded head shows a summary, and after a save a note that points to
 * an emptied address opens that block and goes to the field.
 */

const G7B_BF_OPEN = "(_local.gbOpen ?? '') === blk.id";
const G7B_BF_CARD = 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}';

/** @return list<array<string, mixed>> every setState params in the tree (with where it was found) */
function g7b_bf_setstates(mixed $tree): array
{
    $out = [];
    if (is_array($tree)) {
        if (($tree['handler'] ?? null) === 'setState' && is_array($tree['params'] ?? null)) {
            $out[] = $tree['params'];
        }
        foreach ($tree as $v) {
            array_push($out, ...g7b_bf_setstates($v));
        }
    }

    return $out;
}

function g7b_bf_one(array $layout, string $testId): array
{
    $n = g7b_ts_node($layout, $testId);
    T::same(1, count($n), '노드 하나: '.$testId);

    return $n[0] ?? [];
}

T::case('접기 — 처음엔 모두 접힘(빈 값), 다른 구성을 불러오는 모든 곳에서 다시 모두 접힘, 저장 성공은 그대로', function (): void {
    $l = g7b_ts_layout();
    T::same('', $l['state']['gbOpen'] ?? null, '처음 값 빈 문자열(모두 접힘)');
    $reload = 0;
    $refill = 0;
    foreach (g7b_bf_setstates($l) as $p) {
        if (array_key_exists('sections', $p) && $p['sections'] === null) {
            $reload++;
            T::same('', $p['gbOpen'] ?? 'missing', '다시 불러오기마다 모두 접힘');
        }
        if (($p['sections'] ?? null) === '{{result.data?.config?.sections ?? null}}') {
            $refill++;
            // a save fills the layout from the answer: the open card stays unless a note points to another block
            T::true(! array_key_exists('gbOpen', $p) || str_contains((string) $p['gbOpen'], 'note_places'), '저장 성공 — 펼침 유지(안내 자리 때만 바뀜)');
        }
    }
    T::true($reload >= 6, '다시 불러오는 곳 6곳 이상(모드·발행·버리기·되돌리기·프리셋·복사·목록): '.$reload);
    T::same(2, $refill, '저장 응답으로 채우는 곳 둘(초안 저장·바로 저장)');
});

T::case('접기 — 펼침 단추: 하나만 펼침, 다시 누르면 접힘, 편집 표시 없음, 단추(type=button)·aria-expanded·aria-controls 없음', function (): void {
    $l = g7b_ts_layout();
    $t = g7b_bf_one($l, 'gbuilder-admin-blk-toggle-{{ci + 1}}-{{bi + 1}}');
    T::same(['Button', 'button'], [$t['name'] ?? null, $t['props']['type'] ?? null], '진짜 단추(Enter·Space 기본 동작)');
    T::same('{{'.G7B_BF_OPEN.'}}', $t['props']['aria-expanded'] ?? null, 'aria-expanded = 이 블록이 펼쳐졌는지');
    T::same(false, array_key_exists('aria-controls', $t['props'] ?? []), 'aria-controls 없음');
    $a = $t['actions'] ?? [];
    T::same(1, count($a), '동작 하나');
    T::same(['click', 'setState'], [$a[0]['type'] ?? null, $a[0]['handler'] ?? null], '누르면 상태 하나 바꿈');
    // one value for the whole screen: opening one block folds every other one; pressing the open one folds it
    T::same(['target' => 'local', 'gbOpen' => '{{'.G7B_BF_OPEN." ? '' : blk.id}}"], $a[0]['params'] ?? null, '펼친 블록 id 하나 — 다시 누르면 빈 값, 편집 표시(dirty)·구성(sections) 없음');
    T::same(0, substr_count((string) json_encode($t), 'dirty'), '펼침 단추 안 어디에도 편집 표시 없음');
});

T::case('접기 — 머리 띠: 손잡이와 위로·아래로·삭제는 펼침 단추 밖(누름 범위 = 아이콘~단추 앞), 그 단추들은 펼침 상태를 건드리지 않음', function (): void {
    $l = g7b_ts_layout();
    $head = g7b_bf_one($l, 'gbuilder-admin-blk-head-{{ci + 1}}-{{bi + 1}}')['children'] ?? [];
    T::same(['Span', 'Button', 'Button', 'Button', 'Button'], array_column($head, 'name'), '손잡이 · 펼침 단추 · 위로 · 아래로 · 삭제(형제)');
    T::same(true, $head[0]['props']['data-drag-handle'] ?? null, '손잡이는 펼침 단추 밖');
    T::same('g7-builder.Icon', $head[1]['children'][0]['name'] ?? null, '펼침 단추는 아이콘부터');
    T::same('gbuilder-admin-blk-arrow-{{ci + 1}}-{{bi + 1}}', end($head[1]['children'])['props']['data-testid'] ?? null, '…화살표까지(그 뒤가 위로 단추)');
    foreach (array_slice($head, 2) as $b) {
        $json = (string) json_encode($b);
        T::same(0, substr_count($json, 'gbOpen'), ($b['text'] ?? '').' — 펼침 상태 안 씀');
    }
    // drag: the sort end writes the sections only
    $sort = g7b_ts_find($l, 'itemTemplate', g7b_bf_one($l, G7B_BF_CARD))[0]['actions'][0]['params'] ?? [];
    T::same(['target', 'sections', 'dirty'], array_keys($sort), '끌어 옮기기 — 펼침 상태 그대로');
});

T::case('접기 — 위로·아래로: 구성 바꾸고 옮긴 카드를 보이게(초점은 그대로), 삭제는 그대로', function (): void {
    $head = g7b_bf_one(g7b_ts_layout(), 'gbuilder-admin-blk-head-{{ci + 1}}-{{bi + 1}}')['children'] ?? [];
    foreach ([2 => '{{bi + 0}}', 3 => '{{bi + 2}}'] as $i => $place) {
        $seq = $head[$i]['actions'][0] ?? [];
        T::same(['click', 'sequence'], [$seq['type'] ?? null, $seq['handler'] ?? null], $head[$i]['text'].' 차례 실행');
        T::same(['setState', 'g7-builder.reveal'], array_column($seq['actions'] ?? [], 'handler'), $head[$i]['text'].' 옮기기 → 보이게');
        T::same(['target', 'sections', 'dirty'], array_keys($seq['actions'][0]['params'] ?? []), $head[$i]['text'].' 구성·편집 표시만');
        T::same(['testid' => 'gbuilder-admin-blk-{{ci + 1}}-'.$place, 'focus' => false], $seq['actions'][1]['params'] ?? null, $head[$i]['text'].' 새 자리 카드, 초점 옮기지 않음');
    }
    T::same(['click', 'setState'], [$head[4]['actions'][0]['type'] ?? null, $head[4]['actions'][0]['handler'] ?? null], '삭제는 예전 그대로');
});

T::case('접기 — 카드의 입력 부분은 모두 「이 블록이 펼쳐짐」 조건, 머리 띠는 늘 보임, 감싸는 노드 없음', function (): void {
    $card = g7b_bf_one(g7b_ts_layout(), G7B_BF_CARD);
    $kids = $card['children'] ?? [];
    T::same('gbuilder-admin-blk-head-{{ci + 1}}-{{bi + 1}}', $kids[0]['props']['data-testid'] ?? null, '첫 자식 머리 띠');
    T::same(false, array_key_exists('if', $kids[0]), '머리 띠는 늘');
    $n = 0;
    foreach (array_slice($kids, 1) as $k) {
        $if = (string) ($k['if'] ?? '');
        T::true(str_ends_with($if, ') && '.G7B_BF_OPEN.'}}') && str_starts_with($if, '{{(') || $if === '{{'.G7B_BF_OPEN.'}}', '펼침 조건: '.($k['props']['data-testid'] ?? $k['name']));
        $n++;
    }
    T::same(73, $n, '입력 부분 수(19종 칸·안내·표·모양 단추)');
    // the forms of every block type are still drawn by their type condition, now inside the open condition
    foreach (BlockRegistry::defaults()->names() as $type) {
        $hit = array_filter(array_slice($kids, 1), static fn (array $k): bool => str_contains((string) ($k['if'] ?? ''), "blk.type === '{$type}'"));
        T::true(count($hit) >= 1, $type.' 입력 부분 있음');
    }
});

T::case('접기 — 조건 덧붙이기는 한 식만 받음(말없이 버리지 않음)', function (): void {
    $m = new ReflectionMethod(AdminLayoutGenerator::class, 'onlyOpen');
    T::same('{{(a || b) && '.G7B_BF_OPEN.'}}', $m->invoke(null, ['type' => 'basic', 'name' => 'Div', 'if' => '{{a || b}}'])['if'], '괄호로 묶어 덧붙임(|| 우선순위)');
    T::same('{{'.G7B_BF_OPEN.'}}', $m->invoke(null, ['type' => 'basic', 'name' => 'Div'])['if'], '조건 없는 노드');
    foreach (['a', '{{a}} {{b}}', true, '{{a'] as $bad) {
        $threw = false;
        try {
            $m->invoke(null, ['type' => 'basic', 'name' => 'Div', 'if' => $bad]);
        } catch (RuntimeException $e) {
            $threw = true;
        }
        T::true($threw, '거부: '.json_encode($bad));
    }
});

T::case('접기 — 새 블록: 「+」 상자가 만든 id 하나로 블록을 만들고 그 블록만 펼침', function (): void {
    $l = g7b_ts_layout();
    $box = g7b_bf_one($l, 'gbuilder-admin-add-box-{{ci + 1}}')['actions'][0]['actions'][0]['params']['gbAddCol'] ?? [];
    T::same("{{'b' + Date.now()}}", $box['id'] ?? null, '상자에서 id 한 번');
    $m = array_values(array_filter($l['modals'], static fn (array $x): bool => ($x['id'] ?? '') === AdminLayoutGenerator::ADD_BLOCK_MODAL))[0] ?? [];
    foreach (array_keys(AdminLayoutGenerator::BLOCK_ICONS) as $type) {
        if ($type === 'hero') {
            continue;
        }
        $set = g7b_ts_node($m, 'gbuilder-admin-add-'.$type)[0]['actions'][0]['actions'][0]['params'] ?? [];
        T::true(str_contains((string) ($set['sections'] ?? ''), "{id: (_global.gbAddCol?.id ?? ('b' + Date.now())), type: '{$type}'"), $type.' 블록 id = 상자의 id');
        T::same("{{_global.gbAddCol?.id ?? ''}}", $set['gbOpen'] ?? null, $type.' 그 블록만 펼침');
        T::same(true, $set['dirty'] ?? null, $type.' 편집 표시(블록 추가)');
    }
});

T::case('접기 — 저장 본문에 접힘 상태 없음(초안 저장·바로 저장), 탭 이동은 펼침 그대로', function (): void {
    $l = g7b_ts_layout();
    $bodies = [];
    foreach (g7b_ts_find($l, 'handler', 'apiCall') as $c) {
        if (in_array($c['params']['method'] ?? '', ['PUT', 'POST'], true) && isset($c['params']['body']['config'])) {
            $bodies[] = $c['params']['body'];
        }
    }
    T::same(2, count($bodies), '구성을 보내는 저장 둘');
    foreach ($bodies as $b) {
        T::same(['_meta', 'sections', 'options'], array_keys($b['config']), '보내는 구성 = 판·섹션·템플릿 설정');
        T::same(0, substr_count((string) json_encode($b), 'gbOpen'), '본문에 접힘 상태 없음');
    }
    // section tabs (left as they were): no tab move touches the open card
    foreach (g7b_ts_node($l, 'gbuilder-admin-tabs')[0]['children'] ?? [] as $tab) {
        T::same(0, substr_count((string) json_encode($tab), 'gbOpen'), '탭 이동 — 펼침 그대로');
    }
});

T::case('접기 — 접힌 줄 요약: 19종 모두 정해짐, 칸은 선언된 칸, 접혔을 때만, 흐린 글씨(밝음 gray-600 · 어두움 gray-400)·말줄임', function (): void {
    $want = [
        'text' => ['title'], 'recent' => ['title'], 'popular' => ['title'], 'ticker' => ['title'], 'html' => [],
        'gallery' => ['title'], 'webzine' => ['title'], 'spacer' => [], 'button' => ['buttons.0.label'],
        'image' => ['caption_title', 'alt'], 'grid' => ['items.0.title'], 'hero' => ['title'], 'cta' => ['title'],
        'stats' => ['items.0.label'], 'faq' => ['items.0.q'], 'social' => ['items.0.label'], 'youtube' => ['title'],
        'map' => ['title'], 'slider' => ['items.0.caption_title'],
    ];
    $reg = BlockRegistry::defaults();
    T::same(19, count($reg->names()), '블록 19종');
    T::same($want, AdminLayoutGenerator::BLOCK_SUMMARY, '종류별 요약 칸(차례 = 앞 칸이 비면 다음 칸)');
    T::same([], array_values(array_diff($reg->names(), array_keys($want))), '모든 종류에 요약 항목');
    $sum = g7b_bf_one(g7b_ts_layout(), 'gbuilder-admin-blk-sum-{{ci + 1}}-{{bi + 1}}');
    $text = (string) ($sum['text'] ?? '');
    T::true(str_starts_with($text, '{{'.G7B_BF_OPEN." ? '' : "), '펼치면 요약 없음');
    foreach ($want as $type => $paths) {
        $branch = "blk.type === '{$type}' ? (";
        T::same($paths === [] ? 0 : 1, substr_count($text, $branch), $type.($paths === [] ? ' 요약 없음(이름만)' : ' 요약 식'));
        foreach ($paths as $p) {
            $bits = explode('.', $p);
            $read = count($bits) === 3 ? "blk.props?.{$bits[0]}?.[0]?.{$bits[2]}" : "blk.props?.{$p}";
            T::true(str_contains($text, "String({$read} ?? '').trim()"), $type.' 칸 '.$p);
            $fields = $reg->get($type)->fields();
            T::true(count($bits) === 3 ? isset($fields[$bits[0]]['item'][$bits[2]]) : isset($fields[$p]), $type.' 칸 선언됨 '.$p);
        }
    }
    T::true(str_contains($text, "(String(blk.props?.caption_title ?? '').trim() || String(blk.props?.alt ?? '').trim())"), '이미지: 캡션 제목, 비면 대체 글');
    T::true(str_contains($text, "blk.type === 'hero' ? (String(blk.props?.title ?? '').trim()) :"), '히어로: 제목만(단추 글자를 집지 않음)');
    $cls = (string) ($sum['props']['className'] ?? '');
    foreach (['gbuilder:text-gray-600', 'gbuilder:dark:text-gray-400', 'gbuilder:truncate', 'gbuilder:absolute', 'gbuilder:inset-0'] as $c) {
        T::true(str_contains($cls, $c), '요약 '.$c);
    }
    // the summary is placed over an empty box that takes the room left: its length never widens the button (narrow
    // columns: the buttons wrap by the name, the summary is cut — browser check at 390 and 768)
    $box = g7b_bf_one(g7b_ts_layout(), 'gbuilder-admin-blk-sumbox-{{ci + 1}}-{{bi + 1}}');
    T::same([$sum], $box['children'] ?? null, '요약은 상자 안 하나');
    T::same(false, isset($box['text']), '상자에는 글자 없음(최소 폭 0)');
    foreach (['gbuilder:relative', 'gbuilder:h-5', 'gbuilder:min-w-0', 'gbuilder:flex-1'] as $c) {
        T::true(str_contains((string) ($box['props']['className'] ?? ''), $c), '요약 상자 '.$c);
    }
    T::same(false, str_contains($cls, 'gbuilder:text-gray-500'), '요약에 gray-500 없음(밝은 띠 대비 4.39)');
    $arrow = g7b_bf_one(g7b_ts_layout(), 'gbuilder-admin-blk-arrow-{{ci + 1}}-{{bi + 1}}');
    T::same(['true', '{{'.G7B_BF_OPEN." ? '▾' : '▸'}}"], [$arrow['props']['aria-hidden'] ?? null, $arrow['text'] ?? null], '화살표 ▸/▾ (장식)');
    T::true(str_contains((string) ($arrow['props']['className'] ?? ''), 'gbuilder:text-gray-600 gbuilder:dark:text-gray-400'), '화살표도 같은 색');
});

T::case('접기 — 저장 안내 자리: 초안 저장·바로 저장 뒤 그 블록 펼침 → 그 섹션 탭 → 그 칸에 초점(밑줄 칸은 블록 카드)', function (): void {
    $l = g7b_ts_layout();
    $p = "((result.data?.note_places ?? []).find((p) => p !== null && p !== undefined) ?? null)";
    $saves = array_values(array_filter(g7b_ts_find($l, 'handler', 'apiCall'), static fn (array $c): bool => str_ends_with((string) ($c['target'] ?? ''), '/draft') && ($c['params']['method'] ?? '') === 'PUT'));
    T::same(1, count($saves), '초안 저장 하나');
    $acts = $saves[0]['onSuccess'][0]['actions'] ?? [];
    $tail = array_slice($acts, -3);
    T::same(['setState', 'navigate', 'g7-builder.reveal'], array_column($tail, 'handler'), '초안 저장 끝: 펼침 → 탭 → 초점');
    foreach ($tail as $a) {
        T::same("{{{$p} !== null}}", $a['if'] ?? null, '안내 자리가 있을 때만 — '.$a['handler']);
    }
    T::same(['target' => 'local', 'gbOpen' => "{{{$p}?.block ?? ''}}", 'gbTabSec' => ''], $tail[0]['params'] ?? null, '그 블록 펼침, 탭은 주소로(연 섹션 id 놓음)');
    T::same("{{String(({$p}?.section ?? 0) + 1)}}", $tail[1]['params']['query']['tab'] ?? null, '그 섹션 탭');
    T::same(AdminLayoutGenerator::NO_REFETCH, $tail[1]['params']['refetch_data_sources'] ?? null, '다시 받기 없음');
    T::same(true, $tail[2]['params']['focus'] ?? null, '그 칸에 초점');
    $target = (string) ($tail[2]['params']['testid'] ?? '');
    foreach (["'gbuilder-admin-f-' + ", "+ '-' + {$p}.field + ", "'-' + {$p}.item_field + '-' + ({$p}.item + 1)", ".includes('_') ? ('gbuilder-admin-blk-' + ({$p}.column + 1)", '.find((b) => b.id === '.$p.'.block)?.type'] as $piece) {
        T::true(str_contains($target, $piece), '칸 testid 식: '.substr($piece, 0, 40));
    }
    // the direct save dialog: the open block goes into the parent state before closing, tab and focus after
    $direct = array_values(array_filter($l['modals'], static fn (array $m): bool => ($m['id'] ?? '') === 'gbuilder_direct_modal'))[0] ?? [];
    $confirm = g7b_ts_node($direct, 'gbuilder_direct_modal-confirm')[0]['actions'][0] ?? [];
    $ok = $confirm['onSuccess'][0]['actions'] ?? [];
    T::same('$parent._local', $ok[0]['params']['target'] ?? null, '바로 저장: 부모 상태 먼저');
    T::same("{{{$p} !== null ? {$p}.block : (\$parent._local?.gbOpen ?? '')}}", $ok[0]['params']['gbOpen'] ?? null, '바로 저장: 안내 자리 블록, 없으면 그대로');
    T::same(['navigate', 'g7-builder.reveal'], array_column(array_slice($ok, -2), 'handler'), '바로 저장: 닫은 뒤 탭 → 초점');
    T::same('direct', $ok[count($ok) - 2]['params']['query']['mode'] ?? null, '바로 저장: 모드는 낱말 direct(대화창은 계산 값을 읽지 않음)');
    // the whole tab move of the dialog, value for value (the tab test leaves moves with a written mode out)
    T::same([
        'path' => '/admin/plugins/g7-builder/pages', 'replace' => true,
        'query' => ['template' => '{{'.AdminLayoutGenerator::KEY.'}}', 'view' => 'edit', 'tab' => "{{String(({$p}?.section ?? 0) + 1)}}", 'mode' => 'direct'],
        'refetch_data_sources' => AdminLayoutGenerator::NO_REFETCH,
    ], $ok[count($ok) - 2]['params'] ?? null, '바로 저장: 탭 이동 전체(다시 받기 없음)');
    T::same("{{{$p} !== null}}", $ok[count($ok) - 2]['if'] ?? null, '바로 저장: 안내 자리가 있을 때만 탭 이동');
    T::same('{{'.AdminLayoutGenerator::MODE.'}}', $tail[1]['params']['query']['mode'] ?? null, '초안 저장: 모드는 화면 계산 값');
    T::same($target, $ok[count($ok) - 1]['params']['testid'] ?? null, '바로 저장도 같은 칸 식');
    T::same(['closeModal'], array_values(array_intersect(array_column($ok, 'handler'), ['closeModal'])), '닫기 하나');
    T::true(array_search('closeModal', array_column($ok, 'handler'), true) < count($ok) - 2, '닫은 뒤에 탭·초점');
});

T::case('접기 — 접힌 카드: 안쪽 여백 없음(머리 띠 아래 빈 띠 없음), 띠는 당기지 않고 아래 선 없이 네 모서리 둥글게, 요약 전체는 툴팁', function (): void {
    $l = g7b_ts_layout();
    $card = g7b_bf_one($l, G7B_BF_CARD);
    $c = (string) ($card['props']['className'] ?? '');
    T::true(str_starts_with($c, '{{'.G7B_BF_OPEN." ? '"), '카드 클래스는 펼침에 따라 둘');
    preg_match("/^\\{\\{.* \\? '([^']*)' : '([^']*)'\\}\\}$/", $c, $m);
    $open = explode(' ', $m[1] ?? '');
    $folded = explode(' ', $m[2] ?? '');
    T::same(['gbuilder:p-0'], array_values(array_diff($folded, $open)), '접힌 카드에만 p-0');
    T::same(['gbuilder:p-3'], array_values(array_diff($open, $folded)), '펼친 카드에만 p-3(예전 그대로)');
    $head = g7b_bf_one($l, 'gbuilder-admin-blk-head-{{ci + 1}}-{{bi + 1}}');
    preg_match("/^\\{\\{.* \\? '([^']*)' : '([^']*)'\\}\\}$/", (string) ($head['props']['className'] ?? ''), $h);
    $hopen = explode(' ', $h[1] ?? '');
    $hfold = explode(' ', $h[2] ?? '');
    T::same(['gbuilder:rounded-md'], array_values(array_diff($hfold, $hopen)), '접힌 띠에만 네 모서리 둥글게');
    T::same(['gbuilder:-mx-3', 'gbuilder:-mt-3', 'gbuilder:rounded-t-md', 'gbuilder:border-b'], array_values(array_diff($hopen, $hfold)), '펼친 띠에만 당김·위 모서리·아래 선(예전 그대로)');
    $sum = g7b_bf_one($l, 'gbuilder-admin-blk-sum-{{ci + 1}}-{{bi + 1}}');
    T::same($sum['text'] ?? null, $sum['props']['title'] ?? 'none', '요약 툴팁 = 요약 전체(접혔을 때만)');
});

T::case('접기 — 생성물 구조: 깊이 9(상한 10 미만), id 중복 0, 허용 밖 핸들러 0, 문제 0', function (): void {
    $root = dirname(__DIR__, 2);
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true);
    $en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true);
    $r = AdminLayoutChecks::run(g7b_ts_layout(), $ko, $en);
    T::same([], $r['problems'], '구조 검사 문제 없음');
    T::same(9, $r['stats']['max_depth'], '최대 깊이 9');
});
