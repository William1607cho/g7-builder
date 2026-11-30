<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * 0.8.0 step 2 (part A): pressing or selecting never moves things inside a box; one status pill style in the list and
 * the edit view; preset card buttons at the card bottom; bottom bar right-aligned with fixed padding; a failed template
 * list keeps the home box (with a notice) without changing what the address, edit and write rules accept.
 */

/** @return array<string, mixed> */
function g7b_uc_one(string $testId): array
{
    $nodes = g7b_ts_node(g7b_ts_layout(), $testId);
    T::same(1, count($nodes), '노드 하나: '.$testId);

    return $nodes[0] ?? [];
}

/** @return list<string> test ids of the direct children (or of their first child when the child has none) */
function g7b_uc_ids(array $node): array
{
    return array_map(static fn (array $c): string => (string) ($c['props']['data-testid'] ?? ''), $node['children'] ?? []);
}

T::case('080b 박스 — 단추 셋(미리보기·편집·삭제)이 늘 같은 자리, 못 쓰는 단추는 흐리게 + 이유', function (): void {
    $row = g7b_uc_one('gbuilder-admin-box-actions-{{b.key}}');
    T::same(false, array_key_exists('if', $row), '동작 줄은 고르지 않아도 보임');
    T::same([
        'gbuilder-admin-box-preview-{{b.key}}', 'gbuilder-admin-box-preview-off-{{b.key}}',
        'gbuilder-admin-box-edit-{{b.key}}',
        'gbuilder-admin-box-delete-{{b.key}}', 'gbuilder-admin-box-delete-off-{{b.key}}',
    ], g7b_uc_ids($row), '차례(같은 자리에 둘 중 하나)');
    $c = $row['children'];
    T::same('{{b.home === true}}', $c[0]['if'] ?? null, '홈 미리보기 링크');
    T::same('{{b.home !== true}}', $c[1]['if'] ?? null, '홈 아닌 미리보기는 흐림');
    T::same('{{b.home !== true}}', $c[3]['if'] ?? null, '홈 아닌 삭제');
    T::same('{{b.home === true}}', $c[4]['if'] ?? null, '홈 삭제는 흐림');
    foreach ([[$c[1], 'preview_later'], [$c[4], 'home_no_delete']] as [$off, $why]) {
        T::same('Button', $off['name'] ?? null, $why.' 단추');
        T::same('true', $off['props']['aria-disabled'] ?? null, $why.' 비활성 표시');
        T::same('$t:g7-builder.admin.bundles.'.$why, $off['props']['title'] ?? null, $why.' 마우스 올리면 이유');
        T::same(false, array_key_exists('actions', $off), $why.' 누름 동작 없음');
        T::true(str_contains((string) ($off['props']['className'] ?? ''), 'gbuilder:opacity-40'), $why.' 흐림');
    }
    T::same(false, array_key_exists('if', $c[2]), '편집은 늘');
});

T::case('080b 박스 — 고르면 테두리만 바뀜(박스 안 조건에 선택 식 없음), 빈 틀은 박스와 같은 바탕 + 점선', function (): void {
    $box = g7b_uc_one('gbuilder-admin-box-{{b.key}}');
    $sel = AdminLayoutGenerator::KEY.' === b.key';
    $json = (string) json_encode($box, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::same(2, substr_count($json, $sel), '선택 식은 data-selected 와 aria-pressed 두 곳뿐');
    T::same('{{'.$sel.'}}', $box['props']['data-selected'] ?? null, '선택 표시 = 속성');
    foreach (g7b_ts_find($box, 'if', '{{'.$sel.'}}') as $n) {
        T::true(false, '선택에 따라 나타나는 노드 없음');
    }
    $thumb = (string) (g7b_uc_one('gbuilder-admin-box-thumb-{{b.key}}')['props']['className'] ?? '');
    foreach (['gbuilder:border-dashed', 'gbuilder:bg-white', 'gbuilder:dark:bg-gray-800'] as $cls) {
        T::true(str_contains($thumb, $cls), '빈 틀: '.$cls);
    }
    foreach (['gbuilder:bg-gray-50', 'gbuilder:dark:bg-gray-900'] as $cls) {
        T::same(false, str_contains($thumb, $cls), '빈 틀이 박스보다 어둡지 않음: '.$cls);
    }
});

T::case('080b 상태 알약 — 목록·편집 같은 꼴, 발행됨 초록·초안 있음 노랑·발행본 없음 회색, 둘이면 「·」', function (): void {
    $json = g7b_ts_json();
    $boxPills = g7b_uc_one('gbuilder-admin-box-status-{{b.key}}');
    $editPills = g7b_uc_one('gbuilder-admin-edit-status');
    T::same(1, count(g7b_ts_node(g7b_uc_one('gbuilder-admin-edit-header'), 'gbuilder-admin-edit-status')), '편집 알약은 편집 머리 안(편집 화면 조건 아래)');
    foreach ([$boxPills, $editPills] as $i => $pills) {
        $kids = $pills['children'] ?? [];
        T::same(['Span', 'Span', 'Span', 'Span'], array_column($kids, 'name'), "알약 자리 {$i}");
        T::same(['$t:g7-builder.admin.bundles.published', '$t:g7-builder.admin.bundles.unpublished', '·', '$t:g7-builder.admin.bundles.draft_pending'], array_column($kids, 'text'), "알약 문구 {$i}");
        $cls = array_map(static fn (array $k): string => (string) ($k['props']['className'] ?? ''), $kids);
        foreach ([[0, 'green'], [1, 'gray'], [3, 'yellow']] as [$k, $color]) {
            T::true(str_contains($cls[$k], 'gbuilder:rounded-full') && str_contains($cls[$k], "gbuilder:bg-{$color}-100") && str_contains($cls[$k], "gbuilder:dark:text-{$color}-"), "알약 {$i}-{$k} {$color}");
            T::true(str_contains($cls[$k], 'gbuilder:dark:bg-gray-900'), "알약 {$i}-{$k} 어두움은 무채색 바탕(탁한 갈색 없음)");
        }
    }
    $row = 'b';
    $b = $boxPills['children'];
    // 0.8.0 step 2: "published · draft pending" together too (step 1 showed only "draft pending" then)
    T::same("{{{$row}.published === true}}", $b[0]['if'] ?? null, '발행됨(초안이 있어도)');
    T::same("{{{$row}.published === false}}", $b[1]['if'] ?? null, '발행본 없음(값을 모르면 안 보임)');
    T::same("{{({$row}.published === true || {$row}.published === false) && {$row}.draft_pending === true}}", $b[2]['if'] ?? null, '둘 다면 「·」(발행됨·발행본 없음 모두)');
    T::same("{{{$row}.draft_pending === true}}", $b[3]['if'] ?? null, '초안 있음');
    T::same(0, substr_count($json, 'admin.source.same'), '「발행본과 같습니다」 글자 없앰(알약으로)');
});

T::case('080b 상태 새로 읽기 — 저장·버리기·되돌리기·발행·프리셋 뒤 목록(알약)도 새로', function (): void {
    $layout = g7b_ts_layout();
    $save = g7b_uc_one('gbuilder-admin-save');
    T::true(str_contains((string) json_encode($save), '"dataSourceId":"bundles"'), '저장 뒤');
    foreach (['gbuilder_discard_modal', 'gbuilder_restore_modal', 'gbuilder_publish_modal', 'gbuilder_preset_modal'] as $id) {
        $modal = g7b_ts_find($layout['modals'], 'id', $id)[0] ?? [];
        T::true(str_contains((string) json_encode($modal), '"dataSourceId":"bundles"'), $id);
    }
});

T::case('080b 프리셋 카드 — 단추 줄은 카드 맨 아래(설명 길이와 관계없이 가로 맞춤)', function (): void {
    $grid = g7b_uc_one('gbuilder-admin-presets-grid');
    $card = $grid['children'][0] ?? [];
    $last = end($card['children']);
    T::same('gbuilder-admin-preset-actions-{{pc.id}}', $last['props']['data-testid'] ?? null, '마지막 = 단추 줄');
    T::true(str_contains((string) ($last['props']['className'] ?? ''), 'gbuilder:mt-auto'), '아래에 붙음');
});

T::case('080b 아래 줄 — 오른쪽 정렬, 더보기·미리보기·초안 저장 차례, 더보기는 위로 펼침, 안쪽 여백(코어 단추 자리 80px)', function (): void {
    $bar = g7b_uc_one('gbuilder-admin-bottom-bar');
    $cls = (string) ($bar['props']['className'] ?? '');
    foreach (['gbuilder:justify-end', 'gbuilder:pl-4', 'gbuilder:pr-20', 'gbuilder:py-3', 'gbuilder:sticky', 'gbuilder:bottom-0'] as $c) {
        T::true(str_contains($cls, $c), '줄: '.$c);
    }
    // 0.8.0 step 3: the primary button is one of two by edit mode (UiEditModeTest)
    // preview: one of three in the same place (home draft link / dimmed non-home draft / dimmed direct edit)
    T::same(['gbuilder-admin-more-wrap', 'gbuilder-admin-preview', 'gbuilder-admin-preview-off', 'gbuilder-admin-preview-direct-off', 'gbuilder-admin-save', 'gbuilder-admin-save-direct'], g7b_uc_ids($bar), '차례(주 단추 맨 오른쪽 — 방식별 둘 중 하나)');
    $wrap = $bar['children'][0];
    T::true(str_contains((string) ($wrap['props']['className'] ?? ''), 'gbuilder:relative'), '더보기 감싸개 relative');
    T::same(['gbuilder-admin-more', 'gbuilder-admin-more-menu'], g7b_uc_ids($wrap), '더보기 단추 + 메뉴');
    $menu = (string) ($wrap['children'][1]['props']['className'] ?? '');
    foreach (['gbuilder:absolute', 'gbuilder:bottom-full', 'gbuilder:right-0', 'gbuilder:mb-2', 'gbuilder:p-2'] as $c) {
        T::true(str_contains($menu, $c), '메뉴는 단추 위로: '.$c);
    }
    T::same(['gbuilder-admin-discard', 'gbuilder-admin-history-toggle', 'gbuilder-admin-slot-overwrite-1', 'gbuilder-admin-slot-overwrite-2', 'gbuilder-admin-slot-overwrite-3', 'gbuilder-admin-slot-overwrite-4'], g7b_uc_ids($wrap['children'][1]), '메뉴 안 차례(프리셋 슬롯 덮어쓰기 4개 끝에)');
    T::same("{{".AdminLayoutGenerator::KEY." === 'home' && ".AdminLayoutGenerator::MODE." === 'draft'}}", $bar['children'][1]['if'] ?? null, '미리보기 링크는 홈(초안 편집)');
    $off = $bar['children'][2];
    T::same("{{".AdminLayoutGenerator::KEY." !== 'home' && ".AdminLayoutGenerator::MODE." === 'draft'}}", $off['if'] ?? null, '홈 아닌 초안 편집은 흐린 미리보기');
    T::same('true', $off['props']['aria-disabled'] ?? null, '흐린 미리보기 비활성 표시');
    T::same('$t:g7-builder.admin.bundles.preview_later', $off['props']['title'] ?? null, '이유');
    T::same(false, array_key_exists('actions', $off), '누름 동작 없음');
});

T::case('080b 목록 실패 — 홈 박스는 남고 안내 한 줄, 주소·편집·쓰기 판정은 실제 목록만', function (): void {
    $layout = g7b_ts_layout();
    $src = g7b_ts_find($layout['data_sources'], 'id', 'bundles')[0] ?? [];
    T::same(['data' => []], $src['fallback'] ?? null, '실패 때 빈 목록(엔진 기본)');
    $h = $src['errorHandling']['default'] ?? [];
    T::same('setState', $h['handler'] ?? null, '실패 표시');
    T::same(['target' => 'local', 'gbListFailed' => true], $h['params'] ?? null, '표시 칸');
    $box = g7b_uc_one('gbuilder-admin-box-{{b.key}}');
    T::same('{{'.AdminLayoutGenerator::BOXES.'}}', $box['iteration']['source'] ?? null, '박스는 실패 때 홈 한 줄을 더한 목록');
    T::true(str_contains(AdminLayoutGenerator::BOXES, "_local.gbListFailed === true ? [{key: 'home', home: true}]"), '홈 한 줄은 실패 때만');
    foreach (['KNOWN', 'EDITING', 'MISSING', 'NAME'] as $c) {
        T::same(false, str_contains((string) constant(AdminLayoutGenerator::class.'::'.$c), 'gbListFailed'), $c.' 는 실제 목록만');
    }
    $notice = g7b_uc_one('gbuilder-admin-list-failed');
    T::same('$t:g7-builder.admin.list_failed', $notice['text'] ?? null, '안내 문구');
    T::same('{{_local.gbListFailed === true && (bundles?.data?.length ?? 0) === 0}}', $notice['if'] ?? null, '다시 받으면 사라짐');
    $label = g7b_uc_one('gbuilder-admin-box-home-label-{{b.key}}');
    T::same('$t:g7-builder.admin.bundles.home_label', $label['text'] ?? null, '이름 없는 홈 줄은 언어 문구');
});

T::case('080b 문구 — 새 키 ko·en 모두', function (): void {
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin'];
    $en = g7b_ub_json_file('resources/lang/en.json')['admin'];
    foreach (['list_failed'] as $k) {
        T::true(($ko[$k] ?? '') !== '' && ($en[$k] ?? '') !== '', $k);
    }
    foreach (['preview_later', 'home_no_delete'] as $k) {
        T::true(($ko['bundles'][$k] ?? '') !== '' && ($en['bundles'][$k] ?? '') !== '', 'bundles.'.$k);
    }
    T::same('홈 템플릿은 지울 수 없습니다', $ko['bundles']['home_no_delete'] ?? null, '삭제 이유');
    // the page screen does not pass `?draft` on to the page API, so a draft preview through a linked page waits
    T::same('연결된 페이지의 초안 미리보기는 아직 준비되지 않았습니다', $ko['bundles']['preview_later'] ?? null, '미리보기 이유');
});
