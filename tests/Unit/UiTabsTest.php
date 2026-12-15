<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * 0.8.0: edit view tabs. "Section layout" + one tab per section, the open tab in the address
 * (`&tab=layout` / `&tab=<n>`). The address value is user input: read only in the layout computed value (shape, range,
 * same section), tab moves replace the address without refetching, a tab that opens nothing goes back to the layout tab.
 * Expression behaviour (accepted / dropped values, mutations) is checked against the 7.2.0 evaluator outside this runner.
 */

T::case('탭 — 주소 값은 계산 값 한 곳에서만(모양·범위·같은 섹션), 그 밖에는 확인 식과 되돌림 노드뿐', function (): void {
    $layout = g7b_ts_layout();
    // 0.8.0: + gbMode (UiEditModeTest)
    T::same(['gbTab' => '{{'.AdminLayoutGenerator::TAB_COMPUTED.'}}', 'gbMode' => '{{'.AdminLayoutGenerator::MODE_COMPUTED.'}}'], $layout['computed'] ?? null, '레이아웃 계산 값 gbTab·gbMode');
    $shape = AdminLayoutGenerator::TAB_SHAPE;
    T::true(str_contains($shape, "typeof query?.tab === 'string'"), '문자열만');
    T::true(str_contains($shape, 'query.tab.length >= 1 && query.tab.length <= 2'), '1~2자');
    T::true(str_contains($shape, "'0123456789'.includes(c)"), '숫자만');
    T::true(str_contains($shape, "query.tab.slice(0, 1) !== '0'"), '앞자리 0 없음');
    $comp = AdminLayoutGenerator::TAB_COMPUTED;
    T::true(str_contains($comp, 'Number(query.tab) <= (_local.sections ?? pageDraft?.data?.config?.sections ?? []).length'), '섹션 수 넘으면 아님');
    T::true(str_contains($comp, '?.id === _local.gbTabSec'), '연 섹션이 바뀌면 아님');
    T::true(str_contains($comp, ': -1)'), '아니면 -1(섹션 레이아웃)');
    $json = g7b_ts_json();
    $rest = str_replace([$comp, $shape], '', $json);
    $fix = g7b_ts_find($layout, 'id', 'gbuilder_tab_fix')[0] ?? [];
    $rest = str_replace((string) ($fix['if'] ?? '#'), '', $rest);
    T::same(0, substr_count($rest, 'query.tab') + substr_count($rest, 'query?.tab'), '주소 탭 값은 확인 식·되돌림 조건 안에서만');
    T::same(0, substr_count($json, '_local.sel'), '옛 고른 섹션 자리(_local.sel) 없음');
    T::same('', $layout['state']['gbTabSec'] ?? null, '연 섹션 id 기본값');
});

T::case('탭 — 탭 줄(섹션 레이아웃 + 섹션마다), 넘치면 가로 스크롤, 이름은 「섹션 N」을 남기고 뒤를 말줄임', function (): void {
    $tabs = g7b_uc_one('gbuilder-admin-tabs');
    T::true(str_contains((string) ($tabs['if'] ?? ''), AdminLayoutGenerator::EDITING), '편집 화면에만');
    T::same('tablist', $tabs['props']['role'] ?? null, '탭 목록');
    $cls = (string) ($tabs['props']['className'] ?? '');
    T::true(str_contains($cls, 'gbuilder:overflow-x-auto') && str_contains($cls, 'gbuilder:flex-nowrap'), '가로 스크롤');
    // 1.1.0: one place per section (the tab, or its name box while renamed) — the iteration moved to the place
    // 1.2.0: the places are the items of the section tab sortable (the sortable repeats them — UiTabDragTest)
    T::same(['gbuilder-admin-tab-layout', 'gbuilder-admin-tab-sort'], g7b_uc_ids($tabs), '섹션 레이아웃이 처음');
    $first = $tabs['children'][0];
    T::same('$t:g7-builder.admin.tab_layout', $first['text'] ?? null, '섹션 레이아웃 문구');
    T::same('{{'.AdminLayoutGenerator::TAB.' === -1}}', $first['props']['aria-selected'] ?? null, '섹션 레이아웃 고름 표시');
    $place = $tabs['children'][1]['itemTemplate'] ?? [];
    T::same('{{(_local.sections ?? pageDraft?.data?.config?.sections ?? [])}}', $tabs['children'][1]['sortable']['source'] ?? null, '섹션마다');
    T::same('presentation', $place['props']['role'] ?? null, '자리는 탭 목록의 뜻 없는 감싸개');
    T::same(['gbuilder-admin-tab-{{si + 1}}', 'gbuilder-admin-tab-edit-{{si + 1}}'], g7b_uc_ids($place), '자리 = 탭 + 이름 바꾸는 탭');
    $sec = $place['children'][0];
    T::same('Button', $sec['name'] ?? null, '탭은 단추');
    T::same('tab', $sec['props']['role'] ?? null, '탭');
    T::same('{{'.AdminLayoutGenerator::TAB.' === si}}', $sec['props']['aria-selected'] ?? null, '고름 표시');
    $parts = $sec['children'] ?? [];
    T::same(['$t:g7-builder.admin.section', '{{si + 1}}'], [$parts[0]['text'] ?? null, $parts[1]['text'] ?? null], '「섹션 N」');
    T::true(str_contains((string) ($parts[0]['props']['className'] ?? ''), 'gbuilder:shrink-0') && str_contains((string) ($parts[1]['props']['className'] ?? ''), 'gbuilder:shrink-0'), '「섹션 N」은 줄지 않음');
    T::true(str_contains((string) ($parts[2]['props']['className'] ?? ''), 'gbuilder:truncate'), '뒤(첫 블록 제목)만 말줄임');
    T::true(str_contains((string) ($sec['props']['className'] ?? ''), 'gbuilder:max-w-'), '탭 폭 상한');
});

T::case('탭 — 화면 나눔: 섹션 레이아웃 탭 = 섹션 목록, 섹션 탭 = 그 섹션 설정·열·블록', function (): void {
    $json = g7b_ts_json();
    T::same(0, substr_count($json, '"data-testid":"gbuilder-admin-main"'), '옛 두 칸 감싸개 없음');
    $list = g7b_uc_one('gbuilder-admin-section-list');
    T::true(str_contains((string) ($list['if'] ?? ''), AdminLayoutGenerator::TAB.' === -1'), '섹션 목록은 섹션 레이아웃 탭');
    T::true(str_contains((string) ($list['if'] ?? ''), AdminLayoutGenerator::EDITING), '편집 화면');
    $editor = g7b_uc_one('gbuilder-admin-section-editor');
    T::true(str_contains((string) ($editor['if'] ?? ''), AdminLayoutGenerator::TAB.' >= 0'), '섹션 설정은 섹션 탭');
    T::same(1, count(g7b_ts_node($editor, 'gbuilder-admin-section-form')), '설정 칸(배경색·여백·폭·모바일 숨김)');
    T::same(1, count(g7b_ts_node($editor, 'gbuilder-admin-columns')), '열 수');
    T::same(1, count(g7b_ts_node($editor, 'gbuilder-admin-col-{{ci + 1}}')), '열과 블록');
    T::same(0, substr_count($json, 'admin.select_section'), '「왼쪽에서 섹션을 고르세요」 없음');
});

T::case('탭 — 옮겨 가기: 탭·목록 줄 누르기, 섹션 추가는 새 탭으로, 모두 replace·다시 받기 없음', function (): void {
    $layout = g7b_ts_layout();
    $navs = [];
    foreach (g7b_ts_find($layout, 'handler', 'navigate') as $n) {
        // 0.8.0: a mode change (mode written as a word) loads the other layout on purpose — not a tab move
        $q = (array) ($n['params']['query'] ?? []);
        if (array_key_exists('tab', $q) && ! in_array($q['mode'] ?? null, ['direct', 'draft'], true)) {
            $navs[] = $n;
        }
    }
    T::true(count($navs) >= 4, '탭 이동 4곳 이상(섹션 레이아웃·섹션 탭·목록 줄·추가·되돌림)');
    foreach ($navs as $n) {
        T::same(true, $n['params']['replace'] ?? null, 'replace');
        T::same(AdminLayoutGenerator::NO_REFETCH, $n['params']['refetch_data_sources'] ?? null, '다시 받기 없음(저장 안 한 편집 유지)');
        T::same('{{'.AdminLayoutGenerator::KEY.'}}', $n['params']['query']['template'] ?? null, '템플릿 = 확인된 키');
        T::same('edit', $n['params']['query']['view'] ?? null, '편집 화면');
        // + the section of the first save note with a place, after a save (AdminBlockOpen)
        // 1.2.0: + the new number of the section moved last (found by its id among the sections)
        T::true(in_array($n['params']['query']['tab'], ['layout', '{{String(si + 1)}}', '{{String((_local.sections ?? pageDraft?.data?.config?.sections ?? []).length)}}',
            '{{String((((result.data?.note_places ?? []).find((p) => p !== null && p !== undefined) ?? null)?.section ?? 0) + 1)}}',
            '{{String((_local.sections ?? pageDraft?.data?.config?.sections ?? []).findIndex((x) => x.id === _local.gbMoved) + 1)}}'], true), '탭 값 출처: '.$n['params']['query']['tab']);
    }
    $row = g7b_uc_one('gbuilder-admin-sec-{{si + 1}}');
    // browser: the core button centres its content — the row name starts at the left (the front is never cut)
    T::true(str_contains((string) ($row['props']['className'] ?? ''), 'gbuilder:justify-start'), '목록 줄 이름은 왼쪽부터');
    $act = $row['actions'][0] ?? [];
    T::same(['setState', 'navigate'], array_column($act['actions'] ?? [], 'handler'), '목록 줄 → 그 섹션 탭');
    T::same('{{sec.id}}', $act['actions'][0]['params']['gbTabSec'] ?? null, '연 섹션 id 기억');
    $add = g7b_uc_one('gbuilder-admin-add-section');
    $seq = $add['actions'][0] ?? [];
    T::same('sequence', $seq['handler'] ?? null, '추가 = 차례 실행');
    // 0.8.0: + scroll the new tab into view (UiAddBlockModalTest)
    T::same(['setState', 'navigate', 'g7-builder.reveal'], array_column($seq['actions'] ?? [], 'handler'), '섹션 더함 → 새 탭 → 보이게');
    T::same(true, $seq['actions'][0]['params']['dirty'] ?? null, '편집 표시');
    T::same('', $seq['actions'][0]['params']['gbTabSec'] ?? null, '새 섹션은 번호로');
    T::same('{{String((_local.sections ?? pageDraft?.data?.config?.sections ?? []).length)}}', $seq['actions'][1]['params']['query']['tab'] ?? null, '새 탭 = 늘어난 섹션 수(차례 실행은 바뀐 상태를 읽음)');
});

T::case('탭 — 열 수 없는 탭 주소는 섹션 레이아웃으로(초안을 받은 뒤, 쓰기 없음)', function (): void {
    $fix = g7b_ts_find(g7b_ts_layout(), 'id', 'gbuilder_tab_fix')[0] ?? [];
    $if = (string) ($fix['if'] ?? '');
    foreach ([AdminLayoutGenerator::EDITING, 'pageDraft?.data !== undefined', "query.tab !== 'layout'", AdminLayoutGenerator::TAB.' === -1'] as $part) {
        T::true(str_contains($if, $part), '조건: '.substr($part, 0, 30));
    }
    T::same(false, array_key_exists('lifecycle', $fix), '조건 노드에는 수명 주기 없음');
    $mount = $fix['children'][0]['lifecycle']['onMount'] ?? [];
    T::same(['setState', 'navigate'], array_column($mount, 'handler'), '연 섹션 지움 → 주소 고침');
    T::same('layout', $mount[1]['params']['query']['tab'] ?? null, 'tab=layout');
    T::same(0, substr_count((string) json_encode($fix), 'apiCall'), '쓰기 없음');
});

T::case('탭 — 템플릿 바꾸기·확인 창 뒤 상태: 연 섹션 id 지움 / 그대로(다른 섹션이면 레이아웃으로)', function (): void {
    $layout = g7b_ts_layout();
    $reset = g7b_ts_find($layout, 'gbMissing', false);
    $found = false;
    foreach ($reset as $r) {
        if (array_key_exists('gbTabSec', $r)) {
            $found = true;
            T::same('', $r['gbTabSec'], '템플릿 바꿀 때 연 섹션 지움');
        }
    }
    T::true($found, '초기화 액션에 gbTabSec');
    foreach (['gbuilder_discard_modal', 'gbuilder_restore_modal', 'gbuilder_preset_modal'] as $id) {
        $m = (string) json_encode(g7b_ts_find($layout['modals'], 'id', $id)[0] ?? []);
        T::same(0, substr_count($m, '"sel"'), $id.' 옛 sel 없음');
        T::same(0, substr_count($m, 'gbTabSec'), $id.' 연 섹션 id 는 남김(섹션이 바뀌면 계산 값이 레이아웃 탭으로)');
    }
});

T::case('배경색 「색 없음」 — 흰 막대 대신 점선 빈 칸(색 고르기는 그대로 열림)', function (): void {
    $input = g7b_uc_one('gbuilder-admin-f-section-background');
    $cls = (string) ($input['props']['className'] ?? '');
    T::true(str_contains($cls, 'gbuilder:data-[empty=true]:opacity-0'), '색이 없으면 입력 상자를 투명하게');
    T::same("{{(((_local.sections ?? pageDraft?.data?.config?.sections ?? [])[".AdminLayoutGenerator::TAB."] ?? {}).settings?.background ?? '') === ''}}", $input['props']['data-empty'] ?? null, '빈 값 표시');
    $swatch = g7b_uc_one('gbuilder-admin-f-section-background-swatch');
    $sc = (string) ($swatch['props']['className'] ?? '');
    T::true(str_contains($sc, 'gbuilder:border-dashed') && str_contains($sc, 'gbuilder:absolute') && str_contains($sc, 'gbuilder:inset-0'), '점선 빈 칸이 뒤에');
    T::same('true', $swatch['props']['aria-hidden'] ?? null, '빈 칸은 읽지 않음(칸 이름·「없음」 글자가 있음)');
});

T::case('탭 문구 — ko·en', function (): void {
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin'];
    $en = g7b_ub_json_file('resources/lang/en.json')['admin'];
    T::same('섹션 레이아웃', $ko['tab_layout'] ?? null, 'ko 탭');
    T::same('Section layout', $en['tab_layout'] ?? null, 'en 탭');
    T::true(($ko['tabs_label'] ?? '') !== '' && ($en['tabs_label'] ?? '') !== '', '탭 목록 이름');
    T::same(false, array_key_exists('select_section', $ko) || array_key_exists('select_section', $en), '옛 안내 없앰');
});
