<?php

/*
 * The draft's base revision and "the direct edits in between are lost" (helpers from EditModeStoreTest).
 *   First draft save: the editor sends the published revision it showed (`base_revision`); the server records it as
 *   the draft's base — not the published revision at the moment of saving. A value above the published revision is
 *   capped; no value (old clients, artisan) keeps the old rule. A saved draft keeps its base.
 *   Publishing: the editor sends the published revision it showed (`expected_revision`). When the draft is based on
 *   another revision than the current published one (direct edits would be lost) and the editor had not seen the
 *   current published revision, the publish is refused (`stale_changed`, nothing written) — the editor reloads and
 *   shows the warning. No value (artisan) publishes as before.
 */

T::case('첫 초안 저장 — 화면이 받은 발행 판을 기댄 판으로(그 사이 바로 저장이 있었으면 경고가 남음)', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('판1'), 1, 1);
    // the editor showed revision 1; another tab direct-saves → published 2
    $store->publishDirect('embed-a', g7b_mode_cfg('다른 탭'), 1, 1);
    $editor->saveDraft('embed-a', g7b_mode_cfg('내 초안'), 1, 1);
    T::same(1, g7b_mode_rev($store, 'draft'), '기댄 판 = 화면이 받은 판 1(저장 순간의 2 아님)');
    T::same(true, $editor->editing('embed-a', 'draft')['stale'], '발행하면 그 사이 바로 고친 내용이 사라짐 → 경고');
});

T::case('첫 초안 저장 — 발행 판보다 큰 값은 지금 판으로, 값 없음은 옛 규칙, 이어 저장은 그대로', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('판1'), 1, 1);
    $store->publish('embed-a', g7b_mode_cfg('판2'), 1, 1);
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안'), 1, 9);
    T::same(2, g7b_mode_rev($store, 'draft'), '9 → 2(지금 판보다 클 수 없음)');
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안2'), 1, 1);
    T::same(2, g7b_mode_rev($store, 'draft'), '초안이 있으면 보낸 값과 관계없이 그대로');
    $store->clear('embed-a', 'draft');
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안3'), 1);
    T::same(2, g7b_mode_rev($store, 'draft'), '값 없음 → 지금 발행 판(옛 규칙)');
    $store->clear('embed-a', 'draft');
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안4'), 1, 0);
    T::same(0, g7b_mode_rev($store, 'draft'), '0 = 발행본을 못 본 화면 → 0(옛 초안처럼 경고)');
});

T::case('발행 — 초안이 옛 판에 기대고 화면이 지금 판을 못 봤으면 거부(아무것도 안 씀), 봤으면 발행', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('판1'), 1, 1);
    $editor->copyToDraft('embed-a', 1);
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안'), 1);
    $store->publishDirect('embed-a', g7b_mode_cfg('다른 탭'), 1, 1);
    T::same(['ok' => false, 'error' => 'stale_changed', 'revision' => 0], $editor->publish('embed-a', 1, 1), '화면이 본 판 1 ≠ 지금 2 → 거부');
    T::same(2, $store->find('embed-a', 'published')['revision'] ?? null, '발행본 그대로(판 2)');
    T::same(1, g7b_mode_rev($store, 'draft'), '초안 그대로');
    $ok = $editor->publish('embed-a', 1, 2);
    T::same([true, 3], [$ok['ok'], $ok['revision']], '다시 받아 판 2를 본 뒤(경고를 봄) → 발행');
});

T::case('발행 — 초안이 지금 판에 기대면 화면 값과 관계없이 발행, 값 없음(artisan)은 그대로 발행', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('판1'), 1, 1);
    $editor->copyToDraft('embed-a', 1);
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안'), 1);
    T::true($editor->publish('embed-a', 1, 0)['ok'], '잃는 것 없음 → 발행');
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안2'), 1);
    $store->publishDirect('embed-a', g7b_mode_cfg('바로'), 1, 1);
    T::true($editor->publish('embed-a', 1)['ok'], '값 없음 → 옛 규칙(발행)');
});

T::case('발행 거부 응답 — 409(화면이 창을 닫지 않고 다시 받음), 저장 본문에 화면 판', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Controllers/Admin/PageAdminController.php');
    T::true(str_contains($src, "'stale_changed' ? 409"), '거부는 409');
    T::true(str_contains($src, "\$this->revisionInput(\$request, 'base_revision')"), '초안 저장이 화면 판을 읽음');
    T::true(str_contains($src, "\$this->revisionInput(\$request, 'expected_revision')"), '발행이 화면 판을 읽음');
});
