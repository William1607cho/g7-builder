<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\PageSanitizer;

/*
 * 1.1.0 section name on the edit screen: pressing the open section tab (or Enter / Space on it — a real button) turns
 * it into a name box; Enter or leaving the box keeps the name, Esc puts the box text back. Closing has one path —
 * leaving the box (blur) — which writes the cleaned name and the unsaved mark only when the name changed; Enter and Esc
 * only move focus. The label is "섹션 N" and then the name, else the first block's title. Only the edit screen shows
 * the name (tab bar and section list). Expression behaviour against the 7.2.0 evaluator is checked outside this runner.
 */

const G7B_SN_OPEN = '{{'.AdminLayoutGenerator::TAB.' === si}}';
const G7B_SN_CLOSED = '{{'.AdminLayoutGenerator::TAB.' !== si}}';

function g7b_sn_box(): array
{
    return g7b_uc_one('gbuilder-admin-tab-name-{{si + 1}}');
}

/** @return array<string, list<array<string, mixed>>> the name box's actions by event (keydown by key) */
function g7b_sn_box_actions(): array
{
    $out = [];
    foreach (g7b_sn_box()['actions'] ?? [] as $a) {
        $out[($a['type'] ?? '?').(isset($a['key']) ? ':'.$a['key'] : '')][] = $a;
    }

    return $out;
}

T::case('섹션 이름 — 고르지 않은 탭은 고르기만, 고른 탭을 다시 누르면 이름 칸(미저장 표시·구성 쓰기 없음)', function (): void {
    $tab = g7b_uc_one('gbuilder-admin-tab-{{si + 1}}');
    T::same('Button', $tab['name'] ?? null, '탭은 진짜 단추(Enter·Space 가 누름)');
    T::same('{{!('.AdminLayoutGenerator::RENAMING_THIS.')}}', $tab['if'] ?? null, '이름을 바꾸는 동안 탭 대신 칸');
    $press = $tab['actions'][0] ?? [];
    T::same(['click', 'sequence'], [$press['type'] ?? null, $press['handler'] ?? null], '누름 = 차례 실행');
    $steps = $press['actions'] ?? [];
    T::same(['setState', 'g7-builder.reveal', 'setState', 'navigate'], array_column($steps, 'handler'), '열기 둘 + 옮겨 가기 둘');
    T::same([G7B_SN_OPEN, G7B_SN_OPEN, G7B_SN_CLOSED, G7B_SN_CLOSED], array_column($steps, 'if'), '고른 탭이면 이름 칸, 아니면 옮겨 가기(전과 같음)');
    T::same(['target' => 'local', 'gbRen' => '{{sec.id}}', 'gbRenText' => '{{'.AdminLayoutGenerator::SECTION_LABEL.'}}'], $steps[0]['params'] ?? null, '이름 칸 열기 — 탭이 보이던 글(이름, 없으면 자동 이름 — 폭 그대로), 쓰는 것은 화면 상태 둘뿐');
    T::same(['testid' => 'gbuilder-admin-tab-name-{{si + 1}}', 'focus' => true, 'scroll' => false, 'select' => true], $steps[1]['params'] ?? null, '열린 칸에 초점·전체 선택(바로 치면 갈아끼움), 스크롤 없음');
    T::same(['target' => 'local', 'gbTabSec' => '{{sec.id}}'], $steps[2]['params'] ?? null, '옮겨 가기 — 연 섹션 id');
    T::same('{{String(si + 1)}}', $steps[3]['params']['query']['tab'] ?? null, '옮겨 가기 — 그 탭');
    $json = (string) json_encode($press, JSON_UNESCAPED_UNICODE);
    T::same([0, 0], [substr_count($json, 'dirty'), substr_count($json, '"sections"')], '누름은 미저장 표시·구성을 쓰지 않음');
});

T::case('섹션 이름 — 바꾸는 동안에도 고른 탭 그대로(같은 클래스·「섹션 N」 고정), 이름 자리만 편집', function (): void {
    $tab = g7b_uc_one('gbuilder-admin-tab-{{si + 1}}');
    $edit = g7b_uc_one('gbuilder-admin-tab-edit-{{si + 1}}');
    T::same('{{'.AdminLayoutGenerator::RENAMING_THIS.'}}', $edit['if'] ?? null, '그 섹션을 바꾸는 동안만');
    T::same("(_local.gbRen ?? '') !== '' && _local.gbRen === sec.id", AdminLayoutGenerator::RENAMING_THIS, '바꾸는 섹션 = 섹션 id(빈 값은 아무것도 아님)');
    T::same($tab['props']['className'] ?? null, $edit['props']['className'] ?? null, '탭과 같은 클래스(모양·크기·여백·글자)');
    T::same(['tab', 'true', 'true'], [$edit['props']['role'] ?? null, $edit['props']['aria-selected'] ?? null, $edit['props']['data-selected'] ?? null], '고른 탭 그대로(역할·고름 표시)');
    $kids = $edit['children'] ?? [];
    // 1.2.0: the tab's text is the drag handle; the tab being renamed is not dragged — the same nodes without that mark
    $noHandle = static function (array $n): array {
        unset($n['props']['data-drag-handle']);

        return $n;
    };
    T::same([$noHandle($tab['children'][0]), $noHandle($tab['children'][1])], [$kids[0] ?? null, $kids[1] ?? null], '「섹션 N」 은 탭과 같은 노드(손잡이 표지만 빼고)');
    T::same([false, false], [array_key_exists('data-drag-handle', $kids[0]['props'] ?? []), array_key_exists('data-drag-handle', $kids[1]['props'] ?? [])], '이름 바꾸는 탭의 「섹션 N」 은 손잡이 아님');
    $place = $kids[2] ?? [];
    T::same('gbuilder-admin-tab-name-place-{{si + 1}}', $place['props']['data-testid'] ?? null, '이름 자리');
    T::same(['gbuilder-admin-tab-name-copy-{{si + 1}}', 'gbuilder-admin-tab-name-{{si + 1}}'], g7b_uc_ids($place), '보이지 않는 글 사본 + 입력칸');
    $copy = $place['children'][0] ?? [];
    T::true(str_contains((string) ($copy['props']['className'] ?? ''), 'gbuilder:invisible'), '사본은 보이지 않고 폭만 정함');
    T::same('true', $copy['props']['aria-hidden'] ?? null, '사본은 읽지 않음');
    T::true(str_contains((string) ($copy['text'] ?? ''), "split(' ').join('\u{00A0}')") && str_contains((string) ($copy['text'] ?? ''), "=== '' ? '\u{00A0}'"), '사본 글 — 공백은 접히지 않게, 빈 이름은 커서 자리 한 칸');
    T::true(str_contains((string) ($place['props']['className'] ?? ''), 'gbuilder:relative'), '입력칸은 사본 위에 겹침');
    T::true(str_contains((string) ($place['props']['className'] ?? ''), 'gbuilder:overflow-hidden'), '이름 자리 밖(관리자 입력칸 초점 링)은 잘림');
    $box = g7b_sn_box();
    T::same('Input', $box['name'] ?? null, '입력칸');
    T::same('$t:g7-builder.admin.section_name_label|n={{si + 1}}', $box['props']['aria-label'] ?? null, '이름표 「섹션 N 이름」');
    T::same("{{_local.gbRenText ?? ''}}", $box['props']['value'] ?? null, '칸 글');
    T::same('text', $box['props']['type'] ?? null, '한 줄 칸');
    T::same(false, array_key_exists('placeholder', $box['props']) || array_key_exists('size', $box['props']), '안내 글씨·글자 수 폭 없음');
    $cls = (string) ($box['props']['className'] ?? '');
    foreach (['gbuilder:absolute', 'gbuilder:inset-0', 'gbuilder:w-full', 'gbuilder:bg-transparent', 'gbuilder:border-0', 'gbuilder:p-0', 'gbuilder:m-0', 'gbuilder:rounded-none', 'gbuilder:focus-visible:outline-none', 'gbuilder:text-sm', 'gbuilder:font-semibold', 'gbuilder:text-gray-500', 'gbuilder:dark:text-gray-400'] as $c) {
        T::true(str_contains($cls, $c), '상자 없음·이름 글자 색: '.$c);
    }
    foreach (['gbuilder:rounded-t', 'gbuilder:rounded-md', 'gbuilder:rounded-lg', 'gbuilder:px-','gbuilder:py-', 'gbuilder:bg-white', 'gbuilder:border-gray'] as $c) {
        T::same(false, str_contains($cls, $c), '상자 모양 없음: '.$c);
    }
    $acts = g7b_sn_box_actions();
    T::same(['change', 'keydown:Enter', 'keydown:Escape', 'blur'], array_keys($acts), '글 바꾸기·Enter·Esc·떠남');
    T::same([['type' => 'change', 'handler' => 'setState', 'params' => ['target' => 'local', 'gbRenText' => '{{$event.target.value}}']]], $acts['change'], '글 바꾸기 = 칸 글만');
});

T::case('섹션 이름 — 닫기는 떠남(blur) 한 길: 이름이 바뀔 때만 구성·미저장 표시, Enter 는 초점만, Esc 는 칸 글을 되돌리고 초점만', function (): void {
    $acts = g7b_sn_box_actions();
    $back = [
        ['handler' => 'g7-builder.leave', 'params' => ['testid' => 'gbuilder-admin-tab-name-{{si + 1}}']],
        ['handler' => 'g7-builder.reveal', 'params' => ['testid' => 'gbuilder-admin-tab-{{si + 1}}', 'focus' => true, 'scroll' => false]],
    ];
    T::same($back, $acts['keydown:Enter'][0]['actions'] ?? null, 'Enter — 칸에서 초점만 빼고(다른 탭을 거치지 않음), 다시 그 탭으로, 스크롤 없음');
    T::same('sequence', $acts['keydown:Escape'][0]['handler'] ?? null, 'Esc = 차례 실행');
    T::same([['handler' => 'setState', 'params' => ['target' => 'local', 'gbRenText' => '{{'.AdminLayoutGenerator::SECTION_LABEL.'}}']], ...$back], $acts['keydown:Escape'][0]['actions'] ?? null, 'Esc — 칸 글을 연 글로 되돌린 뒤 같은 초점 이동');
    T::same(0, substr_count((string) json_encode(g7b_sn_box(), JSON_UNESCAPED_UNICODE), 'gbuilder-admin-tab-layout'), '「섹션 레이아웃」 탭을 거치지 않음(좁은 폭 탭 줄 출렁임 없음)');
    $blur = $acts['blur'][0]['actions'] ?? [];
    T::same(['setState', 'setState'], array_column($blur, 'handler'), '떠남 — 쓰기(조건) + 닫기');
    $typed = AdminLayoutGenerator::cleanNameExpr('_local.gbRenText');
    $label = AdminLayoutGenerator::SECTION_LABEL;
    $auto = AdminLayoutGenerator::AUTO_LABEL;
    T::same("{{String(_local.gbRenText ?? '') !== ({$label}) && ({$typed}) !== (sec.name ?? '') && (".AdminLayoutGenerator::HAS_NAME." || ({$typed}) !== ({$auto}))}}", $blur[0]['if'] ?? null,
        '칸 글이 연 글 그대로가 아니고, 정제한 글이 지금 이름과 다르고, 이름 없는 섹션이면 자동 이름과도 다를 때만(자동 이름은 이름으로 굳지 않음, 서버 정제의 고정점이 아닌 저장 이름도 Esc·같은 값 확정에서 쓰지 않음)');
    T::same("(sec.columns?.[0]?.blocks?.[0]?.props?.title ?? '')", $auto, '자동 이름 = 첫 블록 제목');
    T::same("(typeof sec.name === 'string' && sec.name !== '')", AdminLayoutGenerator::HAS_NAME, '이름 있음 = 빈 값 아닌 글');
    T::same(['target', 'sections', 'dirty'], array_keys($blur[0]['params'] ?? []), '구성과 미저장 표시');
    T::same(true, $blur[0]['params']['dirty'] ?? null, '미저장 표시 켬');
    $sections = (string) ($blur[0]['params']['sections'] ?? '');
    T::true(str_contains($sections, '.map((x, k) => k === si ?'), '그 섹션만 바꿈(차례 그대로)');
    T::true(str_contains($sections, "Object.fromEntries(Object.entries(x).filter((e) => e[0] !== 'name'))"), '빈 이름 — 키를 뺌(자동 이름)');
    T::true(str_contains($sections, '{...x, name: ('.$typed.')}'), '이름 — 정제한 글');
    T::same(['target' => 'local', 'gbRen' => '', 'gbRenText' => ''], $blur[1]['params'] ?? null, '닫기 — 화면 상태만');
    // the only write of sections and the unsaved mark in the whole box is the guarded one
    $json = (string) json_encode(g7b_sn_box(), JSON_UNESCAPED_UNICODE);
    T::same([1, 1], [substr_count($json, '"dirty"'), substr_count($json, '"sections"')], '구성·미저장 표시를 쓰는 곳은 하나');
});

T::case('섹션 이름 — 빌더 스크립트: 스크롤 없는 초점·전체 선택(reveal 옵션), 칸에서 초점만 빼기(leave), 허용 목록', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/main.js');
    $dist = (string) file_get_contents(dirname(__DIR__, 2).'/dist/js/plugin.iife.js');
    foreach (['if (params.scroll !== false) {', "if (params.select === true && typeof target.select === 'function') {", 'function leave(action) {',
        "if (el && document.activeElement === el && typeof el.blur === 'function') {", "dispatcher.registerHandler(ID + '.leave', leave, { category: 'plugin', source: ID });"] as $part) {
        T::true(str_contains($src, $part), '원본: '.$part);
        T::true(g7b_js_has($dist, $part), '빌드: '.$part);
    }
    T::true(str_contains($src, "if (typeof id !== 'string' || !REVEAL_RULE.test(id)) {\n            return Promise.resolve(false);\n        }\n\n        return new Promise(function (resolve) {\n            window.requestAnimationFrame(function () {"), 'leave 도 빌더 관리자 testid 만(reveal 과 같은 규칙)');
    T::true(in_array('g7-builder.leave', AdminLayoutGenerator::ALLOWED_HANDLERS, true), '허용 목록');
    T::true(substr_count((string) json_encode(g7b_ts_layout(), JSON_UNESCAPED_UNICODE), '"handler":"g7-builder.leave"') > 0, '화면에서 쓰임');
});

T::case('섹션 이름 — 화면 정제 식: 서버와 같은 규칙·같은 상한, 정규식 없음', function (): void {
    $e = AdminLayoutGenerator::cleanNameExpr('_local.gbRenText');
    T::same(PageSanitizer::SECTION_NAME_MAX, AdminLayoutGenerator::NAME_MAX, '상한 = 서버 상한');
    T::true(str_ends_with($e, '].slice(0, '.PageSanitizer::SECTION_NAME_MAX.").join('').trim()"), '글자(코드 포인트) 단위로 자르고 앞뒤 공백');
    foreach (["split('\\t')", "split('\\r')", "split('\\n')", "split('<!--')", "split('<')", "split(' ').filter((w) => w !== '')", 'c.charCodeAt(0) > 31'] as $part) {
        T::true(str_contains($e, $part), '규칙 조각: '.$part);
    }
    T::same(0, substr_count($e, 'RegExp') + substr_count($e, '.replace(') + substr_count($e, '.match('), '7.2.0 평가기에 없는 정규식 쓰지 않음');
});

T::case('섹션 이름 — 라벨 「섹션 N」 + 이름(없으면 첫 블록 제목), 긴 이름은 말줄임 + 툴팁, 섹션 목록 줄도 같음', function (): void {
    T::same("((typeof sec.name === 'string' && sec.name !== '') ? sec.name : (sec.columns?.[0]?.blocks?.[0]?.props?.title ?? ''))", AdminLayoutGenerator::SECTION_LABEL, '이름 → 첫 블록 제목');
    foreach (['gbuilder-admin-tab-{{si + 1}}', 'gbuilder-admin-sec-{{si + 1}}'] as $tid) {
        $node = g7b_uc_one($tid);
        $spans = $node['children'] ?? [];
        T::same(['$t:g7-builder.admin.section', '{{si + 1}}'], [$spans[0]['text'] ?? null, $spans[1]['text'] ?? null], $tid.' — 「섹션 N」(번호는 순서대로)');
        $title = array_values(array_filter($spans, static fn (array $s): bool => ($s['text'] ?? '') === '{{'.AdminLayoutGenerator::SECTION_LABEL.'}}'));
        T::same(1, count($title), $tid.' — 이름 자리 하나');
        T::same('{{'.AdminLayoutGenerator::SECTION_LABEL.'}}', $title[0]['props']['title'] ?? null, $tid.' — 툴팁 = 전체');
        T::same('{{('.AdminLayoutGenerator::SECTION_LABEL.") !== ''}}", $title[0]['if'] ?? null, $tid.' — 비면 그리지 않음');
        T::true(str_contains((string) ($title[0]['props']['className'] ?? ''), 'gbuilder:truncate'), $tid.' — 말줄임');
    }
});

T::case('섹션 이름 — 화면 상태 기본값, 다른 구성을 불러오면 이름 칸 닫힘', function (): void {
    $layout = g7b_ts_layout();
    T::same(['', ''], [$layout['state']['gbRen'] ?? null, $layout['state']['gbRenText'] ?? null], '처음엔 이름 칸 없음');
    $reloads = array_filter(g7b_ts_find($layout, 'handler', 'setState'), static fn (array $a): bool => array_key_exists('sections', $a['params'] ?? []) && $a['params']['sections'] === null);
    T::true(count($reloads) >= 5, '다시 불러오는 곳 여럿');
    foreach ($reloads as $a) {
        T::same('', $a['params']['gbRen'] ?? null, '다시 불러오면 이름 칸 닫힘(쓰지 않음)');
    }
});

T::case('섹션 이름 — 보이는 곳은 편집 화면의 탭 줄·섹션 목록뿐(약식 그림·프리셋 카드·이력 0)', function (): void {
    $layout = g7b_ts_layout();
    $all = substr_count((string) json_encode($layout, JSON_UNESCAPED_UNICODE), 'sec.name');
    $inside = 0;
    foreach (['gbuilder-admin-tabs', 'gbuilder-admin-section-list'] as $tid) {
        $inside += substr_count((string) json_encode(g7b_uc_one($tid), JSON_UNESCAPED_UNICODE), 'sec.name');
    }
    T::true($all > 0, '이름을 읽는 곳 있음');
    T::same($all, $inside, '섹션 이름을 읽는 곳은 탭 줄·섹션 목록 안에만');
    T::same(0, substr_count((string) json_encode($layout['modals'] ?? [], JSON_UNESCAPED_UNICODE), 'sec.name'), '대화창(프리셋·이력·블록 추가) 0');
});
