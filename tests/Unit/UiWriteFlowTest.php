<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * Write flows in the edit view:
 * - Preset apply and history restore switch to draft edit only when opened in direct edit (the place is remembered
 *   at the click: list / direct / draft); from the list the screen stays, in draft edit the open tab stays.
 * - No saved draft: "Publish draft to template" stays in place, dimmed with the reason.
 * - Direct save: server check failures go to the same error list as "Save draft"; success notes too.
 * - Draft save sends the published revision the editor showed; publish sends it too, and a 409 (published layout moved)
 *   keeps the dialog open and reloads the edit data so the warning line shows.
 * - Direct edit: "Preview" stays in place, dimmed with the reason.
 */

function g7b_wf_modal(string $id): array
{
    foreach (g7b_ts_layout()['modals'] ?? [] as $m) {
        if (($m['id'] ?? null) === $id) {
            return $m;
        }
    }

    return [];
}

function g7b_wf_confirm(string $id): array
{
    return g7b_ts_node(g7b_wf_modal($id), $id.'-confirm')[0]['actions'][0] ?? [];
}

T::case('프리셋·되돌리기 뒤 이동 — 연 자리(목록·바로·초안)를 기억, 바로 편집일 때만 초안 편집으로', function (): void {
    $where = '{{'.AdminLayoutGenerator::EDITING.' ? '.AdminLayoutGenerator::MODE." : 'list'}}";
    T::same($where, AdminLayoutGenerator::WHERE, '자리 식');
    $json = g7b_ts_json();
    T::same(1, substr_count($json, '"gbuilderPreset":{"id":"{{String(pc.slot)}}","name":"{{(pc.name ?? \'\') !== \'\' ? pc.name : \'#\' + pc.slot}}","where":'.json_encode($where, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'}'), '프리셋 적용이 자리 기억');
    T::same(1, substr_count($json, '"gbuilderRestore":{"id":"{{h.id}}","revision":"{{h.revision}}","where":'.json_encode($where, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'}'), '되돌리기가 자리 기억');
    foreach (['gbuilder_preset_modal' => 'gbuilderPreset', 'gbuilder_restore_modal' => 'gbuilderRestore'] as $id => $global) {
        $succ = g7b_wf_confirm($id)['onSuccess'][0]['actions'] ?? [];
        $nav = array_values(array_filter($succ, static fn (array $a): bool => ($a['handler'] ?? '') === 'navigate'));
        T::same(1, count($nav), $id.' 이동 하나');
        T::same("{{_global.{$global}?.where === 'direct'}}", $nav[0]['if'] ?? null, $id.' 바로 편집일 때만');
        T::same('draft', $nav[0]['params']['query']['mode'] ?? null, $id.' 초안 편집으로');
    }
});

T::case('초안 없는 템플릿의 초안 편집 — 「초안을 템플릿으로 발행」 같은 자리 흐림 + 이유', function (): void {
    $l = g7b_ts_layout();
    $on = g7b_ts_node($l, 'gbuilder-admin-publish')[0] ?? [];
    $off = g7b_ts_node($l, 'gbuilder-admin-publish-off')[0] ?? [];
    T::same('{{'.AdminLayoutGenerator::MODE." === 'draft' && pageDraft?.data?.has_draft === true}}", $on['if'] ?? null, '초안 있음 → 누르는 단추');
    T::same('{{'.AdminLayoutGenerator::MODE." === 'draft' && pageDraft?.data?.has_draft !== true}}", $off['if'] ?? null, '초안 없음 → 흐린 단추');
    T::same(['true', '$t:g7-builder.admin.no_draft_reason', '$t:g7-builder.admin.publish_template'], [$off['props']['aria-disabled'] ?? null, $off['props']['title'] ?? null, $off['text'] ?? null], '흐림·이유·같은 글자');
    T::same(false, array_key_exists('actions', $off), '누름 동작 없음');
    T::true(str_contains((string) ($off['props']['className'] ?? ''), 'gbuilder:opacity-40'), '흐림');
    $header = g7b_ts_node($l, 'gbuilder-admin-edit-header')[0]['children'][1]['children'] ?? [];
    $ids = array_map(static fn (array $c): string => (string) ($c['props']['data-testid'] ?? ''), $header);
    T::same(['gbuilder-admin-copy-draft-new', 'gbuilder-admin-copy-draft', 'gbuilder-admin-publish', 'gbuilder-admin-publish-off'], $ids, '같은 자리(둘 중 하나)');
});

T::case('바로 저장 — 서버 검사 실패는 초안 저장과 같은 오류 위치 목록, 성공 안내도', function (): void {
    $call = g7b_wf_confirm('gbuilder_direct_modal');
    $err = $call['onError'][0]['actions'] ?? [];
    T::same(['setState', 'closeModal', 'toast'], array_column($err, 'handler'), '오류: 위치 → 닫기 → 알림');
    T::same(['$parent._local', '{{error.errors?.config ?? [error.message]}}'], [$err[0]['params']['target'] ?? null, $err[0]['params']['saveErrors'] ?? null], '초안 저장과 같은 식');
    $succ = $call['onSuccess'][0]['actions'] ?? [];
    T::same('{{result.data?.notes ?? []}}', $succ[0]['params']['saveNotes'] ?? null, '성공 안내(notes)');
});

T::case('판 대조 — 초안 저장·발행이 화면이 받은 발행 판을 보냄, 발행 409 는 창을 두고 다시 받음', function (): void {
    $save = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-save')[0]['actions'][0] ?? [];
    T::same('{{'.AdminLayoutGenerator::BASE_SHOWN.'}}', $save['params']['body']['base_revision'] ?? null, '초안 저장 본문(본 초안의 기댄 판, 없으면 발행 판, 모르면 null)');
    $pub = g7b_wf_confirm('gbuilder_publish_modal');
    T::same(['expected_revision' => '{{pageDraft?.data?.published_revision ?? 0}}'], $pub['params']['body'] ?? null, '발행 본문');
    $err = $pub['onError'][0]['actions'] ?? [];
    T::same(['refetchDataSource', 'closeModal', 'toast'], array_column($err, 'handler'), '오류 동작');
    T::same(['{{error.status === 409}}', 'pageDraft'], [$err[0]['if'] ?? null, $err[0]['params']['dataSourceId'] ?? null], '409 → 편집 데이터 다시(경고 줄)');
    T::same('{{error.status !== 409}}', $err[1]['if'] ?? null, '409 아니면 닫기');
    $stale = g7b_ts_node(g7b_wf_modal('gbuilder_publish_modal'), 'gbuilder-admin-publish-stale')[0] ?? [];
    T::same('{{pageDraft?.data?.stale === true}}', $stale['if'] ?? null, '경고 줄은 다시 받은 값으로');
});

T::case('dialogs refetch what they changed: page writes the draft and history, file and preset slot dialogs their own list only', function (): void {
    $want = array_fill_keys(['gbuilder_publish_modal', 'gbuilder_discard_modal', 'gbuilder_restore_modal', 'gbuilder_preset_modal', 'gbuilder_direct_modal', 'gbuilder_copy_modal'], ['pageDraft', 'pageHistory', 'bundles'])
        + [AdminLayoutGenerator::ICON_DELETE_MODAL => ['gbuilderIcons'], AdminLayoutGenerator::IMAGE_DELETE_MODAL => ['gbuilderImages'], AdminLayoutGenerator::SLOT_MODAL => ['presetSlots'], AdminLayoutGenerator::SLOT_RESET_MODAL => ['presetSlots']];
    foreach ($want as $id => $sources) {
        $steps = g7b_wf_confirm($id)['onSuccess'][0]['actions'] ?? [];
        $got = array_values(array_map(static fn (array $a): string => $a['params']['dataSourceId'], array_filter($steps, static fn (array $a): bool => $a['handler'] === 'refetchDataSource')));
        T::same($sources, $got, $id);
    }
});

T::case('바로 편집 「미리보기」 — 같은 자리 흐림 + 이유', function (): void {
    $off = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-preview-direct-off')[0] ?? [];
    T::same('{{'.AdminLayoutGenerator::MODE." === 'direct'}}", $off['if'] ?? null, '바로 편집일 때');
    T::same(['true', '$t:g7-builder.admin.preview_direct_reason', '$t:g7-builder.admin.preview'], [$off['props']['aria-disabled'] ?? null, $off['props']['title'] ?? null, $off['text'] ?? null], '흐림·이유·같은 글자');
    T::same(false, array_key_exists('actions', $off), '누름 동작 없음');
});
