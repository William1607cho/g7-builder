<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;

/*
 * 0.8.0: every block card starts with a tinted head band — drag handle, the block icon (same as the
 * add-block grid), the block name in bold, and "up · down · delete" on the right. The card border is darker and the
 * gap between cards wider, so one block's extent is visible. The head is drawn in one place for all block types.
 */

const G7B_BH_CARD = 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}';
const G7B_BH_HEAD = 'gbuilder-admin-blk-head-{{ci + 1}}-{{bi + 1}}';

/** one node by test id (this file loads before UiConsistencyTest, so it keeps its own helper) */
function g7b_bh_one(string $testId): array
{
    $nodes = g7b_ts_node(g7b_ts_layout(), $testId);
    T::same(1, count($nodes), '노드 하나: '.$testId);

    return $nodes[0] ?? [];
}

T::case('블록 카드 — 테두리 진하게(밝음 gray-400·어두움 gray-500), 첫 자식이 머리 띠', function (): void {
    $card = g7b_bh_one(G7B_BH_CARD);
    $cls = (string) ($card['props']['className'] ?? '');
    T::true(str_contains($cls, 'gbuilder:border-gray-400'), '밝음 테두리 gray-400(전 gray-200)');
    T::true(str_contains($cls, 'gbuilder:dark:border-gray-500'), '어두움 테두리 gray-500(전 gray-600)');
    T::same(false, str_contains($cls, 'gbuilder:border-gray-200'), '옛 옅은 테두리 없음');
    T::same(G7B_BH_HEAD, $card['children'][0]['props']['data-testid'] ?? null, '첫 자식 = 머리 띠');
});

T::case('블록 머리 띠 — 카드 가장자리까지 옅은 바탕, 어두움은 카드보다 한 단계 밝게', function (): void {
    $head = g7b_bh_one(G7B_BH_HEAD);
    $cls = (string) ($head['props']['className'] ?? '');
    foreach (['gbuilder:-mx-3', 'gbuilder:-mt-3', 'gbuilder:px-3', 'gbuilder:py-2', 'gbuilder:bg-gray-100', 'gbuilder:dark:bg-gray-800', 'gbuilder:border-b', 'gbuilder:items-center', 'gbuilder:flex-wrap'] as $c) {
        T::true(str_contains($cls, $c), '띠 클래스 '.$c);
    }
    $card = (string) (g7b_bh_one(G7B_BH_CARD)['props']['className'] ?? '');
    T::true(str_contains($card, 'gbuilder:dark:bg-gray-900'), '어두움 카드 gray-900 → 띠 gray-800(한 단계 밝음)');
});

T::case('블록 머리 차례 — 손잡이 · 아이콘 · 굵은 이름(종류마다 하나) · 위로 · 아래로 · 삭제', function (): void {
    $head = g7b_bh_one(G7B_BH_HEAD)['children'] ?? [];
    $types = BlockRegistry::defaults()->names();
    // the icon and the names now sit in the fold button (from the icon to the buttons), followed by the summary and ▸/▾
    T::same(1 + 1 + 3, count($head), '띠 자식 수(손잡이 + 펼침 단추 + 단추 셋)');
    T::same(true, $head[0]['props']['data-drag-handle'] ?? null, '끌기 손잡이');
    T::same('Button', $head[1]['name'] ?? null, '펼침 단추');
    $c = $head[1]['children'] ?? [];
    T::same(1 + count($types) + 2, count($c), '펼침 단추 자식 수(아이콘 + 이름 + 요약·화살표)');
    T::same('g7-builder.Icon', $c[0]['name'] ?? null, '블록 아이콘');
    T::same('true', $c[0]['props']['aria-hidden'] ?? null, '아이콘은 장식');
    $icon = (string) ($c[0]['props']['name'] ?? '');
    foreach (AdminLayoutGenerator::BLOCK_ICONS as $type => $name) {
        T::true(str_contains($icon, "{$type}: '{$name}'"), $type.' 아이콘 = 블록 추가 격자 아이콘 '.$name);
    }
    T::true(str_contains($icon, '[blk.type]'), '아이콘은 블록 종류로 고름');
    // the fold button takes the width left, so the buttons stay on the right
    T::true(str_contains((string) ($head[1]['props']['className'] ?? ''), 'gbuilder:flex-1'), '펼침 단추가 남는 폭을 차지(단추는 오른쪽)');
    foreach ($types as $i => $type) {
        $n = $c[1 + $i] ?? [];
        T::same('$t:g7-builder.admin.block_type.'.$type, $n['text'] ?? null, $type.' 이름');
        T::same("{{blk.type === '{$type}'}}", $n['if'] ?? null, $type.' 조건');
        T::true(str_contains((string) ($n['props']['className'] ?? ''), 'gbuilder:font-semibold'), $type.' 굵게');
        T::true(str_contains((string) ($n['props']['className'] ?? ''), 'gbuilder:shrink-0'), $type.' 이름은 줄지 않음(요약이 남는 폭을 차지)');
        // browser: in a 4-column section the name was cut to one letter — the name keeps its width, the buttons wrap
        T::true(str_contains((string) ($n['props']['className'] ?? ''), 'gbuilder:whitespace-nowrap'), $type.' 이름은 줄이지 않음');
        T::same(false, str_contains((string) ($n['props']['className'] ?? ''), 'gbuilder:truncate'), $type.' 이름 자르기 없음');
    }
    $tail = array_slice($head, -3);
    T::same(['$t:g7-builder.admin.move_up', '$t:g7-builder.admin.move_down', '$t:g7-builder.admin.remove'], array_column($tail, 'text'), '오른쪽 단추 차례');
    T::same(['Button', 'Button', 'Button'], array_column($tail, 'name'), '단추');
});

T::case('블록 머리는 한 곳에서 — 생성물에 머리 틀 하나, 블록 사이 간격 넓게', function (): void {
    $json = g7b_ts_json();
    T::same(1, substr_count($json, '"gbuilder-admin-blk-head-'), '머리 노드 하나(모든 종류가 같은 틀)');
    T::true(method_exists(AdminLayoutGenerator::class, 'blockHead'), '공통 함수 blockHead');
    $list = g7b_ts_find(g7b_ts_layout(), 'itemVar', 'blk');
    T::same(1, count($list), '블록 목록 정렬 틀 하나');
    $owner = g7b_ts_find(g7b_ts_layout(), 'itemTemplate', g7b_bh_one(G7B_BH_CARD));
    T::true(str_contains((string) ($owner[0]['props']['className'] ?? ''), 'gbuilder:gap-5'), '블록 사이 간격 gap-5(전 gap-2)');
});
