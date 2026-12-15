<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * 1.2.0 "◀ 앞으로" / "뒤로 ▶" on the section card head (keyboard, phones): swap the open section with its neighbour.
 * At the first or last place the button is marked (aria-disabled, dimmed) and pressing it does nothing — every step has
 * its own condition and the swap itself falls back to the sections as they are. The moved section stays chosen (its id is
 * kept, the address gets its new number, the open section id is filled again), the page does not scroll, and focus stays
 * on the pressed button — or, when that button just became the end one, goes to the other button. The steps are run
 * against the core screen evaluator in tests/js/section-move.mjs (end places change nothing — count, order, ids).
 */

const G7B_SM_S = '(_local.sections ?? pageDraft?.data?.config?.sections ?? [])';
const G7B_SM_T = '(_computed?.gbTab ?? -1)';

/** @return array{0: array<string, mixed>, 1: array<string, mixed>} the two buttons */
function g7b_sm_buttons(): array
{
    return [g7b_uc_one('gbuilder-admin-sec-move-prev'), g7b_uc_one('gbuilder-admin-sec-move-next')];
}

T::case('섹션 옮기기 단추 — 섹션 카드 머리에 「◀ 앞으로」·「뒤로 ▶」(진짜 단추, 이름표)', function (): void {
    $editor = g7b_uc_one('gbuilder-admin-section-editor');
    $head = $editor['children'][0] ?? [];
    $ids = array_map(static fn (array $c): string => (string) ($c['props']['data-testid'] ?? ''), $head['children'] ?? []);
    T::same(['', '', 'gbuilder-admin-sec-move-prev', 'gbuilder-admin-sec-move-next'], $ids, '머리 = 「섹션 설정」·N·◀·▶');
    [$prev, $next] = g7b_sm_buttons();
    foreach ([[$prev, 'prev'], [$next, 'next']] as [$b, $w]) {
        T::same('Button', $b['name'] ?? null, $w.' 단추');
        T::same('button', $b['props']['type'] ?? null, $w.' type=button');
        T::same('$t:g7-builder.admin.section_move_'.$w, $b['text'] ?? null, $w.' 문구');
        T::same('$t:g7-builder.admin.section_move_'.$w.'_label', $b['props']['aria-label'] ?? null, $w.' 이름표');
        T::same(false, array_key_exists('disabled', $b['props']), $w.' disabled 없음(끝에 닿아도 초점이 빠지지 않게 — aria-disabled)');
    }
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin'];
    $en = g7b_ub_json_file('resources/lang/en.json')['admin'];
    T::same(['◀ 앞으로', '뒤로 ▶', '이 섹션을 앞으로 옮기기', '이 섹션을 뒤로 옮기기'], [$ko['section_move_prev'] ?? null, $ko['section_move_next'] ?? null, $ko['section_move_prev_label'] ?? null, $ko['section_move_next_label'] ?? null], 'ko 문구(글자 그대로)');
    T::same(['◀ Move earlier', 'Move later ▶', 'Move this section earlier', 'Move this section later'], [$en['section_move_prev'] ?? null, $en['section_move_next'] ?? null, $en['section_move_prev_label'] ?? null, $en['section_move_next_label'] ?? null], 'en 문구');
});

T::case('섹션 옮기기 단추 — 끝자리 표시: aria-disabled + 같은 노드의 흐림 클래스', function (): void {
    [$prev, $next] = g7b_sm_buttons();
    $okPrev = G7B_SM_T.' > 0 && '.G7B_SM_T.' <= '.G7B_SM_S.'.length - 1';
    $okNext = G7B_SM_T.' >= 0 && '.G7B_SM_T.' < '.G7B_SM_S.'.length - 1';
    T::same($okPrev, AdminLayoutGenerator::moveOk(-1), '앞으로 가능 = 첫 섹션이 아님');
    T::same($okNext, AdminLayoutGenerator::moveOk(1), '뒤로 가능 = 마지막 섹션이 아님');
    foreach ([[$prev, $okPrev], [$next, $okNext]] as [$b, $ok]) {
        T::same("{{!({$ok}) ? 'true' : 'false'}}", $b['props']['aria-disabled'] ?? null, 'aria-disabled = 끝자리');
        $cls = (string) ($b['props']['className'] ?? '');
        T::true(str_starts_with($cls, '{{') && str_contains($cls, "(!({$ok}) ? ' gbuilder:opacity-40' : '')"), '끝자리 흐림(기존 클래스, 노드를 갈아 끼우지 않음)');
    }
});

T::case('섹션 옮기기 단추 — 단계마다 조건: 지난 id 지움 · 맞바꿈(끝자리면 그대로) · 주소 · 연 섹션 · 끝에 닿으면 반대쪽 단추로 초점', function (): void {
    [$prev, $next] = g7b_sm_buttons();
    $s = G7B_SM_S;
    $t = G7B_SM_T;
    $moved = "(_local.gbMoved ?? '') !== '' && {$s}.findIndex((x) => x.id === _local.gbMoved) >= 0";
    $idx = "{$s}.findIndex((x) => x.id === _local.gbMoved)";
    foreach ([[$prev, -1, "{$t} - 1", "{$idx} === 0", 'gbuilder-admin-sec-move-next'], [$next, 1, "{$t} + 1", "{$idx} === {$s}.length - 1", 'gbuilder-admin-sec-move-prev']] as [$b, $d, $nb, $end, $other]) {
        $ok = AdminLayoutGenerator::moveOk($d);
        $act = $b['actions'][0] ?? [];
        T::same(['click', 'sequence'], [$act['type'] ?? null, $act['handler'] ?? null], '누름 = 차례 실행');
        $steps = $act['actions'] ?? [];
        T::same(['setState', 'setState', 'navigate', 'setState', 'g7-builder.reveal'], array_column($steps, 'handler'), '다섯 단계');
        foreach ($steps as $k => $st) {
            T::true(is_string($st['if'] ?? null) && $st['if'] !== '', '단계 '.$k.' 조건 있음');
        }
        T::same("{{(_local.gbMoved ?? '') !== ''}}", $steps[0]['if'] ?? null, '지난 옮김 id 지움');
        T::same(['target' => 'local', 'gbMoved' => ''], $steps[0]['params'] ?? null, '지움은 화면 상태 하나');
        T::same("{{{$ok}}}", $steps[1]['if'] ?? null, '맞바꿈은 끝자리가 아닐 때만');
        T::same([
            'target' => 'local',
            'sections' => "{{({$ok}) ? {$s}.map((x, i) => i === {$nb} ? {$s}[{$t}] : (i === {$t} ? {$s}[{$nb}] : x)) : {$s}}}",
            'dirty' => true,
            'gbTabSec' => '',
            'gbRen' => '',
            'gbRenText' => '',
            'gbMoved' => "{{{$s}[{$t}]?.id ?? ''}}",
            'gbMoveFrom' => "{{String({$t} + 1)}}",
            'gbMoveTo' => "{{String({$nb} + 1)}}",
        ], $steps[1]['params'] ?? null, '맞바꿈 식 안에서도 끝자리면 그대로, 미저장 표시, 연 섹션 잠깐 번호로, 이름 칸 닫음, 옮긴 id·알림 번호');
        T::same("{{{$moved}}}", $steps[2]['if'] ?? null, '주소 — 이번에 옮긴 섹션이 있을 때만');
        T::same('preserve', $steps[2]['params']['scroll'] ?? null, '화면 스크롤 그대로(맨 위로 튀지 않음)');
        T::same("{{String({$idx} + 1)}}", $steps[2]['params']['query']['tab'] ?? null, '주소 탭 = 옮긴 섹션의 새 번호(id 로 찾음)');
        T::same("{{{$moved}}}", $steps[3]['if'] ?? null, '연 섹션 — 이번에 옮긴 섹션이 있을 때만');
        T::same(['target' => 'local', 'gbTabSec' => '{{_local.gbMoved}}'], $steps[3]['params'] ?? null, '연 섹션 = 옮긴 섹션');
        T::same("{{{$moved} && {$end}}}", $steps[4]['if'] ?? null, '끝자리에 닿았을 때만 초점 이동');
        T::same(['testid' => $other, 'focus' => true, 'scroll' => false], $steps[4]['params'] ?? null, '반대쪽 단추로 초점(스크롤 없음)');
        $json = (string) json_encode($steps, JSON_UNESCAPED_UNICODE);
        T::same([1, 1], [substr_count($json, '"dirty"'), substr_count($json, '"sections"')], '구성·미저장 표시를 쓰는 곳은 조건 붙은 하나');
        T::same(0, substr_count($json, 'apiCall') + substr_count($json, 'name'), '저장 요청·이름 쓰기 없음');
    }
});

T::case('섹션 옮기기 단추 — 탭 끌기와 같은 뒤 단계(주소·연 섹션), 다른 핸들러 없음', function (): void {
    [$prev] = g7b_sm_buttons();
    $drop = array_values(array_filter(g7b_uc_one('gbuilder-admin-tab-sort')['actions'] ?? [], static fn (array $a): bool => ($a['event'] ?? '') === 'onSortEnd'))[0]['actions'] ?? [];
    $steps = $prev['actions'][0]['actions'] ?? [];
    T::same([$drop[0], $drop[2], $drop[3]], [$steps[0], $steps[2], $steps[3]], '지움·주소·연 섹션 단계는 끌기와 같은 노드');
    foreach (array_merge(...array_map(static fn (array $b): array => $b['actions'][0]['actions'] ?? [], g7b_sm_buttons())) as $st) {
        T::true(in_array($st['handler'] ?? '', AdminLayoutGenerator::ALLOWED_HANDLERS, true), '허용 핸들러: '.($st['handler'] ?? ''));
    }
});
