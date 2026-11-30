<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * 0.8.0 step 3 (part C): edit mode "direct edit / draft edit" in the edit header, carried in the address (`&mode=`).
 * The address value is checked with string comparisons only (like the key and tab); anything else is the default —
 * draft edit when a saved draft exists, direct edit otherwise. The edit data source asks the server for that mode.
 * Direct edit: the published layout, bottom bar "More · Preview · Save", a dialog naming the template, the home
 * widgets notice. Draft edit: "copy the template layout to the draft" (overwrite dialog when a draft exists),
 * "publish the draft" (warning when the published layout moved since the draft was based on it), "Save draft".
 * Switching mode is blocked while there are unsaved edits (same rule as "Builder home").
 */

/** @return array<string, mixed> one node by test id (own helper: this file loads before UiConsistencyTest) */
function g7b_em_one(mixed $tree, string $testId): array
{
    $nodes = g7b_ts_node($tree, $testId);
    T::same(1, count($nodes), '노드 하나: '.$testId);

    return $nodes[0] ?? [];
}

/** @return array<string, mixed> */
function g7b_em_modal(string $id): array
{
    foreach (g7b_ts_layout()['modals'] ?? [] as $m) {
        if (($m['id'] ?? null) === $id) {
            return $m;
        }
    }

    return [];
}

const G7B_EM_MODE = "(_computed?.gbMode ?? 'draft')";

T::case('080c 주소 mode — 계산 값 gbMode 하나(문자열 비교만), 데이터 소스는 모양이 맞을 때만 그 값', function (): void {
    $l = g7b_ts_layout();
    $shape = "(typeof query?.mode === 'string' && (query.mode === 'direct' || query.mode === 'draft'))";
    T::same($shape, AdminLayoutGenerator::MODE_SHAPE, '모양 식');
    T::same('{{('.$shape." ? query.mode : (pageDraft?.data?.has_draft === true ? 'draft' : 'direct'))}}", $l['computed']['gbMode'] ?? null, '계산 값: 맞으면 그 값, 아니면 초안 유무로 기본');
    $ds = $l['data_sources'][0] ?? [];
    T::same('pageDraft', $ds['id'] ?? null, '편집 데이터 소스');
    T::same(['mode' => '{{('.$shape." ? query.mode : '')}}"], $ds['params'] ?? null, '서버에는 맞는 값만(아니면 빈 값 → 서버 기본)');
    $json = g7b_ts_json();
    $rest = str_replace([AdminLayoutGenerator::MODE_COMPUTED, AdminLayoutGenerator::MODE_PARAM], '', $json);
    T::same(0, substr_count($rest, 'query.mode') + substr_count($rest, 'query?.mode'), '주소 mode 를 읽는 곳 = 계산 값·데이터 소스 둘뿐');
    T::same(1, substr_count($json, AdminLayoutGenerator::MODE_PARAM), '데이터 소스 매개변수 하나');
});

T::case('080c 방식 고르기 — 머리에 두 단추(눌림 표시), 편집 중이면 흐림·안내, 누르면 지역 편집 비우고 주소 mode 로 다시 받기', function (): void {
    $l = g7b_ts_layout();
    $group = g7b_em_one($l, 'gbuilder-admin-mode');
    T::same('group', $group['props']['role'] ?? null, '묶음 역할');
    foreach (['direct', 'draft'] as $m) {
        $b = g7b_em_one($l, 'gbuilder-admin-mode-'.$m);
        T::same('$t:g7-builder.admin.mode_'.$m, $b['text'] ?? null, $m.' 글자');
        T::same('{{'.G7B_EM_MODE." === '{$m}'}}", $b['props']['aria-pressed'] ?? null, $m.' 눌림');
        T::same('{{_local.dirty === true}}', $b['props']['disabled'] ?? null, $m.' 편집 중 흐림(빌더 홈과 같은 규칙)');
        $a = $b['actions'][0]['actions'] ?? [];
        T::same(['setState', 'navigate'], array_column($a, 'handler'), $m.' 지역 비우기 → 주소');
        T::same([true, null, false], [array_key_exists('sections', $a[0]['params'] ?? []), $a[0]['params']['sections'] ?? null, $a[0]['params']['dirty'] ?? null], $m.' 지역 편집 비움');
        $q = $a[1]['params']['query'] ?? [];
        T::same([AdminLayoutGenerator::PAGE, 'edit', $m], [$q['template'] ?? null, $q['view'] ?? null, $q['mode'] ?? null], $m.' 주소 template·view·mode');
        T::same(AdminLayoutGenerator::TAB_VALUE, $q['tab'] ?? null, $m.' 탭 유지(확인된 계산 값에서 — 주소 원문 아님)');
        T::same('', $a[0]['params']['gbTabSec'] ?? null, $m.' 연 섹션 id 비움(다른 방식은 다른 구성)');
        T::same('pageDraft', $a[1]['params']['refetch_data_sources'] ?? null, $m.' 편집 데이터 다시 받기');
    }
    T::same('$t:g7-builder.admin.mode_locked', g7b_em_one($l, 'gbuilder-admin-mode-locked')['text'] ?? null, '「저장하지 않은 내용이 있습니다」');
    T::same('{{_local.dirty === true}}', g7b_em_one($l, 'gbuilder-admin-mode-locked')['if'] ?? null, '편집 중일 때만');
});

T::case('080c 주소 값을 서로 잃지 않음 — 탭 이동·섹션 추가·탭 되돌림이 mode 를 싣고 간다', function (): void {
    $json = g7b_ts_json();
    $l = g7b_ts_layout();
    $navs = g7b_ts_find($l, 'handler', 'navigate');
    // moves inside the edit view (template = the checked address key); entering from the list opens the defaults
    $edit = array_filter($navs, static fn (array $n): bool => (((array) ($n['params']['query'] ?? []))['view'] ?? null) === 'edit'
        && (((array) $n['params']['query'])['template'] ?? null) === '{{'.AdminLayoutGenerator::KEY.'}}');
    T::true(count($edit) >= 5, '편집 화면 안 이동 5곳 이상');
    foreach ($edit as $n) {
        T::true(isset($n['params']['query']['template'], $n['params']['query']['tab'], $n['params']['query']['mode']), '편집 이동은 template·tab·mode 모두: '.json_encode($n['params']['query'], JSON_UNESCAPED_UNICODE));
    }
    T::same(0, substr_count($json, '"view":"edit","tab":"layout"}'), 'mode 없는 탭 되돌림 없음');
});

T::case('080c 아래 줄 — 방식에 따라 주 단추 「저장」/「초안 저장」, 줄 모양·차례 그대로', function (): void {
    $bar = g7b_em_one(g7b_ts_layout(), 'gbuilder-admin-bottom-bar');
    $ids = array_map(static fn (array $c): string => (string) ($c['props']['data-testid'] ?? ''), $bar['children'] ?? []);
    T::same(['gbuilder-admin-more-wrap', 'gbuilder-admin-preview', 'gbuilder-admin-preview-off', 'gbuilder-admin-preview-direct-off', 'gbuilder-admin-save', 'gbuilder-admin-save-direct'], $ids, '차례(주 단추 둘 중 하나)');
    [$draft, $direct] = array_slice($bar['children'], 4);
    T::same(['{{'.G7B_EM_MODE." === 'draft'}}", '$t:g7-builder.admin.save'], [$draft['if'] ?? null, $draft['text'] ?? null], '초안 편집 → 초안 저장');
    T::same(['{{'.G7B_EM_MODE." === 'direct'}}", '$t:g7-builder.admin.save_direct'], [$direct['if'] ?? null, $direct['text'] ?? null], '바로 편집 → 저장');
    T::same(['openModal', 'gbuilder_direct_modal'], [$direct['actions'][0]['handler'] ?? null, $direct['actions'][0]['target'] ?? null], '저장은 확인 창 먼저');
    T::same($draft['props']['className'] ?? null, $direct['props']['className'] ?? null, '같은 꼴');
    T::true(str_contains((string) ($bar['props']['className'] ?? ''), 'gbuilder:pr-20'), '여백 그대로(080b)');
});

T::case('080c 바로 편집 저장 창 — 템플릿 이름·「방문자 화면이 바로 바뀝니다」, PUT 발행본(부모 편집 섹션), 홈 위젯 안내', function (): void {
    $m = g7b_em_modal('gbuilder_direct_modal');
    T::same('Modal', $m['name'] ?? null, '엔진 모달');
    $json = (string) json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::true(str_contains($json, '$t:g7-builder.admin.modal.direct_named|name={{'.AdminLayoutGenerator::NAME.'}}'), '이름 넣은 문구');
    $btn = g7b_em_one($m, 'gbuilder_direct_modal-confirm');
    $call = $btn['actions'][0] ?? [];
    T::same(['apiCall', AdminLayoutGenerator::API.'/published', 'PUT'], [$call['handler'] ?? null, $call['target'] ?? null, $call['params']['method'] ?? null], 'PUT 발행본');
    T::same('{{($parent._local?.sections ?? pageDraft?.data?.config?.sections ?? [])}}', $call['params']['body']['config']['sections'] ?? null, '본문 = 부모 편집 섹션(없으면 받아 온 발행본)');
    $succ = $call['onSuccess'][0]['actions'] ?? [];
    T::same('$parent._local', $succ[0]['params']['target'] ?? null, '성공 → 부모 상태');
    // browser: filled from the save result (not emptied) so the open tab stays — see the next case
    T::same(['{{result.data?.config?.sections ?? null}}', false], [$succ[0]['params']['sections'] ?? null, $succ[0]['params']['dirty'] ?? null], '저장 결과로 채움·편집 표시 끔');
    $refetch = array_column(array_column(array_filter($succ, static fn (array $a): bool => $a['handler'] === 'refetchDataSource'), 'params'), 'dataSourceId');
    T::same(['pageDraft', 'pageHistory', 'bundles'], $refetch, '편집 데이터·이력·목록(알약) 다시');
    $hw = g7b_em_one($m, 'gbuilder-admin-direct-hw-notice');
    T::true(str_contains((string) ($hw['if'] ?? ''), "includes('g7-home-widgets')"), '홈 위젯 안내(5-1 4)');
});

T::case('080c 초안 편집 머리 — 복사(초안 있으면 덮어쓰기 확인, 없으면 바로)·발행, 바로 편집 머리에는 없음', function (): void {
    $l = g7b_ts_layout();
    $over = g7b_em_one($l, 'gbuilder-admin-copy-draft');
    $plain = g7b_em_one($l, 'gbuilder-admin-copy-draft-new');
    T::same('{{'.G7B_EM_MODE." === 'draft' && pageDraft?.data?.has_draft === true}}", $over['if'] ?? null, '초안 있음 → 확인 창 단추');
    T::same(['openModal', 'gbuilder_copy_modal'], [$over['actions'][0]['handler'] ?? null, $over['actions'][0]['target'] ?? null], '덮어쓰기 확인');
    T::same('{{'.G7B_EM_MODE." === 'draft' && pageDraft?.data?.has_draft !== true}}", $plain['if'] ?? null, '초안 없음 → 바로 복사 단추');
    $call = $plain['actions'][0] ?? [];
    T::same(['apiCall', AdminLayoutGenerator::API.'/draft/copy', 'POST'], [$call['handler'] ?? null, $call['target'] ?? null, $call['params']['method'] ?? null], 'POST 복사');
    T::same('{{pageDraft?.data?.has_published !== true || _local.dirty === true}}', $plain['props']['disabled'] ?? null, '발행본 없거나 편집 중이면 흐림');
    T::same('{{pageDraft?.data?.has_published !== true || _local.dirty === true}}', $over['props']['disabled'] ?? null, '같은 규칙');
    T::same('{{'.G7B_EM_MODE." === 'draft' && pageDraft?.data?.has_draft === true}}", g7b_em_one($l, 'gbuilder-admin-publish')['if'] ?? null, '발행 단추는 초안 편집·초안 있음에만');
    $cm = g7b_em_modal('gbuilder_copy_modal');
    $cc = g7b_em_one($cm, 'gbuilder_copy_modal-confirm')['actions'][0] ?? [];
    T::same([AdminLayoutGenerator::API.'/draft/copy', 'POST'], [$cc['target'] ?? null, $cc['params']['method'] ?? null], '확인 창도 POST 복사');
    T::true(str_contains((string) json_encode($cm, JSON_UNESCAPED_UNICODE), '$t:g7-builder.admin.modal.copy_confirm'), '덮어쓰기 문구');
});

T::case('080c 초안 발행 경고 — 초안이 기댄 판 ≠ 지금 판이면 「그 사이 바로 고친 내용이 사라집니다」', function (): void {
    $p = g7b_em_one(g7b_em_modal('gbuilder_publish_modal'), 'gbuilder-admin-publish-stale');
    T::same('{{pageDraft?.data?.stale === true}}', $p['if'] ?? null, '서버 판정(stale)');
    T::same('$t:g7-builder.admin.modal.publish_stale', $p['text'] ?? null, '문구');
    g7b_em_one(g7b_em_modal('gbuilder_publish_modal'), 'gbuilder-admin-publish-hw-notice');
});

T::case('080c 바로 편집 안내 — 초안이 있으면 「바로 고친 내용은 초안에 들어가지 않습니다」, 출처 문구는 초안 편집에만', function (): void {
    $l = g7b_ts_layout();
    $n = g7b_em_one($l, 'gbuilder-admin-direct-has-draft');
    T::same('$t:g7-builder.admin.direct_has_draft', $n['text'] ?? null, '문구');
    T::true(str_contains((string) ($n['if'] ?? ''), G7B_EM_MODE." === 'direct' && pageDraft?.data?.has_draft === true"), '바로 편집 + 초안 있음');
    foreach (['draft', 'published'] as $s) {
        $t = g7b_ts_find($l, 'text', '$t:g7-builder.admin.source.'.$s)[0] ?? [];
        T::true(str_contains((string) ($t['if'] ?? ''), G7B_EM_MODE." === 'draft'"), $s.' 출처 문구는 초안 편집에만');
    }
});

T::case('080c 프리셋 적용 — 초안으로(그대로) 뒤 초안 편집으로 전환', function (): void {
    $m = g7b_em_modal('gbuilder_preset_modal');
    $succ = g7b_em_one($m, 'gbuilder_preset_modal-confirm')['actions'][0]['onSuccess'][0]['actions'] ?? [];
    $last = end($succ);
    T::same('navigate', $last['handler'] ?? null, '마지막 = 주소 이동');
    T::same('draft', $last['params']['query']['mode'] ?? null, '초안 편집으로');
    T::same(AdminLayoutGenerator::PAGE, $last['params']['query']['template'] ?? null, '같은 템플릿');
});

T::case('080c 브라우저에서 찾은 것 — 편집 중 안내는 방식별, 이력 제목 5개, 바로 저장 뒤 저장 결과로 편집 섹션', function (): void {
    $l = g7b_ts_layout();
    $draft = g7b_ts_find($l, 'text', '$t:g7-builder.admin.dirty')[0] ?? [];
    $direct = g7b_ts_find($l, 'text', '$t:g7-builder.admin.dirty_direct')[0] ?? [];
    T::same('{{_local.dirty === true && '.G7B_EM_MODE." === 'draft'}}", $draft['if'] ?? null, '초안 편집: 「발행하려면 먼저 초안을 저장」');
    T::same('{{_local.dirty === true && '.G7B_EM_MODE." === 'direct'}}", $direct['if'] ?? null, '바로 편집: 저장하면 바로 반영');
    $root = dirname(__DIR__, 2);
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true)['admin'] ?? [];
    T::same('저장하지 않은 변경이 있습니다. 「저장」을 누르면 방문자 화면에 바로 반영됩니다.', $ko['dirty_direct'] ?? null, 'ko 바로 편집 안내');
    // the number moved out of the title (an old template may still list more until its next write) into a hint line
    T::same(['이력', '발행·바로 편집 저장·프리셋 적용·가져오기 때 최근 5개만 남깁니다.'], [$ko['history_title'] ?? null, $ko['history_hint'] ?? null], 'ko 이력 제목·안내');
    $succ = g7b_em_one(g7b_em_modal('gbuilder_direct_modal'), 'gbuilder_direct_modal-confirm')['actions'][0]['onSuccess'][0]['actions'] ?? [];
    T::same('{{result.data?.config?.sections ?? null}}', $succ[0]['params']['sections'] ?? null, '저장 결과 구성으로 바로 채움(탭 유지 — 초안 저장과 같음)');
});

T::case('080c 문구 — ko·en', function (): void {
    $root = dirname(__DIR__, 2);
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true)['admin'] ?? [];
    $en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true)['admin'] ?? [];
    $want = [
        'mode_direct' => '바로 편집', 'mode_draft' => '초안 편집', 'mode_label' => '편집 방식',
        'mode_locked' => '저장하지 않은 내용이 있습니다',
        'direct_has_draft' => '바로 고친 내용은 초안에 들어가지 않습니다.',
        'copy_to_draft' => '템플릿 구성을 초안으로 복사', 'save_direct' => '저장',
    ];
    foreach ($want as $k => $v) {
        T::same($v, $ko[$k] ?? null, 'ko '.$k);
        T::true(is_string($en[$k] ?? null) && $en[$k] !== '', 'en '.$k);
    }
    T::same('‘{{name}}’ 템플릿의 방문자 화면이 바로 바뀝니다.', $ko['modal']['direct_named'] ?? null, 'ko 저장 창');
    T::same('그 사이 바로 고친 내용이 사라집니다.', $ko['modal']['publish_stale'] ?? null, 'ko 발행 경고');
    foreach (['direct_title', 'direct_named', 'copy_title', 'copy_confirm', 'publish_stale'] as $k) {
        T::true(is_string($ko['modal'][$k] ?? null) && is_string($en['modal'][$k] ?? null), '모달 '.$k);
    }
    foreach (['direct_saved', 'copied_to_draft'] as $k) {
        T::true(is_string($ko['messages'][$k] ?? null) && is_string($en['messages'][$k] ?? null), '알림 '.$k);
    }
});
