<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * 1.2.0 section tabs reordered by dragging (engine sortable, horizontal). "Section layout" stays first and outside the
 * sortable, so nothing can be dropped before it and it cannot be dragged. The handle is the text inside a section tab
 * (the tab button keeps Enter and Space for choosing and renaming). A move keeps the moved section chosen: its id is
 * kept, the address gets its new number, then the open section id is filled again. The engine calls nothing when an item
 * is dropped where it was, so that never marks the layout unsaved. Expression behaviour against the 7.2.0 evaluator is
 * checked outside this runner.
 */

const G7B_TD_S = '(_local.sections ?? pageDraft?.data?.config?.sections ?? [])';

/** @return array<string, mixed> the sortable node of the tab bar */
function g7b_td_sort(): array
{
    return g7b_uc_one('gbuilder-admin-tab-sort');
}

/** @return list<array<string, mixed>> the steps run when a dragged tab is dropped */
function g7b_td_steps(): array
{
    $end = array_values(array_filter(g7b_td_sort()['actions'] ?? [], static fn (array $a): bool => ($a['event'] ?? '') === 'onSortEnd'));
    T::same(1, count($end), '놓을 때 동작 하나');
    T::same('sequence', $end[0]['handler'] ?? null, '놓을 때 = 차례 실행');

    return $end[0]['actions'] ?? [];
}

/** @return int how many nodes below carry the drag handle mark */
function g7b_td_handles(mixed $tree): int
{
    $n = 0;
    if (is_array($tree)) {
        if (is_array($tree['props'] ?? null) && array_key_exists('data-drag-handle', $tree['props'])) {
            $n++;
        }
        foreach ($tree as $k => $v) {
            if ($k !== 'props') {
                $n += g7b_td_handles($v);
            }
        }
    }

    return $n;
}

T::case('탭 끌기 — 「섹션 레이아웃」은 맨 앞 고정(정렬 밖), 섹션 탭만 가로 정렬', function (): void {
    $tabs = g7b_uc_one('gbuilder-admin-tabs');
    T::same(['gbuilder-admin-tab-layout', 'gbuilder-admin-tab-sort'], g7b_uc_ids($tabs), '탭 줄 자식 = 섹션 레이아웃 탭 + 정렬 그릇');
    $first = $tabs['children'][0] ?? [];
    T::same(false, array_key_exists('sortable', $first) || array_key_exists('iteration', $first), '섹션 레이아웃 탭은 정렬·반복 밖(끌 수 없고 그 앞에 놓을 자리 없음)');
    T::same(0, g7b_td_handles($first), '섹션 레이아웃 탭에 손잡이 없음');
    $sort = g7b_td_sort();
    T::same([
        'source' => '{{'.G7B_TD_S.'}}',
        'itemKey' => 'id',
        'strategy' => 'horizontalList',
        'handle' => '[data-drag-handle]',
        'itemVar' => 'sec',
        'indexVar' => 'si',
    ], $sort['sortable'] ?? null, '정렬 = 섹션 배열(목록과 같은 자료), 섹션 id, 가로, 손잡이 표지, sec·si');
    T::same(false, array_key_exists('iteration', $sort), '반복은 정렬이 맡음');
    $place = $sort['itemTemplate'] ?? [];
    T::same('gbuilder-admin-tab-place-{{si + 1}}', $place['props']['data-testid'] ?? null, '항목 = 탭 자리');
    T::same(false, array_key_exists('iteration', $place), '자리에 반복 없음(정렬 항목)');
    T::same('presentation', $place['props']['role'] ?? null, '자리는 뜻 없는 감싸개 그대로');
    T::same(['gbuilder-admin-tab-{{si + 1}}', 'gbuilder-admin-tab-edit-{{si + 1}}'], g7b_uc_ids($place), '자리 = 탭 + 이름 바꾸는 탭(1.1.0 그대로)');
});

T::case('탭 끌기 — 손잡이는 섹션 탭 안 글자(「섹션」·N·이름)에만, 탭 단추·이름 바꾸는 탭·입력칸에는 없음', function (): void {
    $tab = g7b_uc_one('gbuilder-admin-tab-{{si + 1}}');
    T::same(false, array_key_exists('data-drag-handle', $tab['props'] ?? []), '탭 단추 자체는 손잡이 아님(Enter·Space 는 단추 누름 그대로)');
    $parts = $tab['children'] ?? [];
    T::same(3, count($parts), '글 조각 셋');
    foreach ($parts as $k => $p) {
        T::same(true, $p['props']['data-drag-handle'] ?? null, '글 조각 '.$k.' 손잡이');
        T::same(false, array_key_exists('tabIndex', $p['props'] ?? []) || array_key_exists('tabindex', $p['props'] ?? []), '글 조각 '.$k.' 초점 받지 않음');
    }
    T::same(0, g7b_td_handles(g7b_uc_one('gbuilder-admin-tab-edit-{{si + 1}}')), '이름 바꾸는 탭(그 탭)은 끌리지 않음');
    T::same(3, g7b_td_handles(g7b_uc_one('gbuilder-admin-tabs')), '탭 줄 손잡이 = 섹션 탭 글 조각 셋뿐');
    // the section list keeps its own handle (the ⋮⋮ mark) only — its row name is not a handle
    T::same(0, g7b_td_handles(g7b_uc_one('gbuilder-admin-sec-{{si + 1}}')), '목록 줄 이름 단추에 손잡이 없음(목록은 ⋮⋮ 손잡이 그대로)');
});

T::case('탭 끌기 — 놓으면: 옮긴 섹션 id 기억 → 주소 새 번호 → 연 섹션 id 다시 채움 → 탭 보이게', function (): void {
    $steps = g7b_td_steps();
    T::same(['setState', 'setState', 'navigate', 'setState', 'g7-builder.reveal'], array_column($steps, 'handler'), '차례: 지난 id 지움 · 옮김 · 주소 · 연 섹션 · 보이게');
    T::same("{{(_local.gbMoved ?? '') !== ''}}", $steps[0]['if'] ?? null, '지난 옮김 id 지움(남은 값이 다음 단계를 돌리지 않게)');
    T::same(['target' => 'local', 'gbMoved' => ''], $steps[0]['params'] ?? null, '지움은 화면 상태 하나');
    T::same('{{$sortEvent.newIndex !== $sortEvent.oldIndex}}', $steps[1]['if'] ?? null, '자리가 바뀐 때만');
    T::same([
        'target' => 'local',
        'sections' => '{{$sortedItems}}',
        'dirty' => true,
        'gbTabSec' => '',
        'gbRen' => '',
        'gbRenText' => '',
        'gbMoved' => "{{\$sortedItems[\$sortEvent.newIndex]?.id ?? ''}}",
        'gbMoveFrom' => '{{String($sortEvent.oldIndex + 1)}}',
        'gbMoveTo' => '{{String($sortEvent.newIndex + 1)}}',
    ], $steps[1]['params'] ?? null, '새 차례·미저장 표시, 연 섹션은 잠깐 번호로(레이아웃 탭으로 튕기지 않게), 이름 칸 닫음, 옮긴 id·알림 번호');
    $moved = "(_local.gbMoved ?? '') !== ''";
    $idx = G7B_TD_S.'.findIndex((x) => x.id === _local.gbMoved)';
    foreach ([2, 3, 4] as $k) {
        T::same("{{{$moved} && {$idx} >= 0}}", $steps[$k]['if'] ?? null, '단계 '.$k.' — 이번에 옮긴 섹션이 있을 때만');
    }
    $nav = $steps[2]['params'] ?? [];
    T::same(true, $nav['replace'] ?? null, 'replace');
    T::same(AdminLayoutGenerator::NO_REFETCH, $nav['refetch_data_sources'] ?? null, '다시 받기 없음(저장 안 한 편집 유지)');
    T::same('preserve', $nav['scroll'] ?? null, '화면 스크롤 그대로');
    T::same(['template' => '{{'.AdminLayoutGenerator::KEY.'}}', 'view' => 'edit', 'tab' => "{{String({$idx} + 1)}}", 'mode' => '{{'.AdminLayoutGenerator::MODE.'}}'], $nav['query'] ?? null, '주소 탭 = 옮긴 섹션의 새 번호(id 로 찾음)');
    T::same(['target' => 'local', 'gbTabSec' => '{{_local.gbMoved}}'], $steps[3]['params'] ?? null, '연 섹션 id = 옮긴 섹션(같은 번호의 다른 섹션이 열리지 않음)');
    T::same(['testid' => "gbuilder-admin-tab-{{{$idx} + 1}}", 'focus' => false], $steps[4]['params'] ?? null, '옮긴 탭이 탭 줄에서 보이게(초점은 그대로)');
    $json = (string) json_encode($steps, JSON_UNESCAPED_UNICODE);
    T::same([1, 1], [substr_count($json, '"dirty"'), substr_count($json, '"sections"')], '구성·미저장 표시를 쓰는 곳은 조건 붙은 하나');
    T::same(0, substr_count($json, 'name'), '이름을 쓰지 않음(이름 확정은 이름 칸의 떠남 한 길)');
    T::same(0, substr_count($json, 'apiCall'), '저장 요청 없음(자동 저장 없음)');
});

T::case('탭 끌기 — 번호는 표시 때 계산(옮기면 다시 매김), 이름·첫 블록 제목은 섹션을 따라감', function (): void {
    $tab = g7b_uc_one('gbuilder-admin-tab-{{si + 1}}');
    T::same('{{si + 1}}', $tab['children'][1]['text'] ?? null, '「섹션 N」의 N = 지금 자리');
    T::same('{{'.AdminLayoutGenerator::SECTION_LABEL.'}}', $tab['children'][2]['text'] ?? null, '뒤 글 = 섹션의 이름(없으면 첫 블록 제목)');
});

T::case('탭 끌기 — 화면 읽기 알림 한 줄(aria-live), 화면 상태 기본값, 템플릿 바꿀 때 지움', function (): void {
    $live = g7b_uc_one('gbuilder-admin-move-live');
    T::same('polite', $live['props']['aria-live'] ?? null, 'aria-live');
    T::same('true', $live['props']['aria-atomic'] ?? null, '한 줄 통째로 읽음');
    T::true(str_contains((string) ($live['props']['className'] ?? ''), 'gbuilder:sr-only'), '화면에는 보이지 않음(읽기 전용)');
    T::same(false, array_key_exists('if', $live), '알림 자리는 늘 있음(바뀐 글만 읽힘)');
    $say = $live['children'][0] ?? [];
    T::same("{{(_local.gbMoveTo ?? '') !== ''}}", $say['if'] ?? null, '옮긴 뒤에만 글');
    T::same('$t:g7-builder.admin.section_moved|from={{_local.gbMoveFrom}}|obj={{'.AdminLayoutGenerator::MOVE_JOSA.'}}|to={{_local.gbMoveTo}}', $say['text'] ?? null, '「섹션 N을 M번째로 옮겼습니다」');
    $layout = g7b_ts_layout();
    T::same(['', '', ''], [$layout['state']['gbMoved'] ?? null, $layout['state']['gbMoveFrom'] ?? null, $layout['state']['gbMoveTo'] ?? null], '기본값');
    $found = 0;
    foreach (g7b_ts_find($layout, 'gbMissing', false) as $r) {
        if (array_key_exists('gbTabSec', $r)) {
            $found++;
            T::same(['', '', ''], [$r['gbMoved'] ?? null, $r['gbMoveFrom'] ?? null, $r['gbMoveTo'] ?? null], '템플릿 바꿀 때 옮김 상태 지움');
        }
    }
    T::true($found > 0, '초기화 액션');
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin'];
    $en = g7b_ub_json_file('resources/lang/en.json')['admin'];
    T::same('섹션 {{from}}{{obj}} {{to}}번째로 옮겼습니다', $ko['section_moved'] ?? null, 'ko 알림');
    T::same('Moved section {{from}} to position {{to}}', $en['section_moved'] ?? null, 'en 알림');
});

T::case('탭 끌기 — 알림 조사(을·를)는 번호 끝자리로', function (): void {
    T::same("(['을', '을', '를', '을', '를', '를', '을', '을', '을', '를'][Number(_local.gbMoveFrom ?? 0) % 10] ?? '을')", AdminLayoutGenerator::MOVE_JOSA, '0을 1을 2를 3을 4를 5를 6을 7을 8을 9를');
});
