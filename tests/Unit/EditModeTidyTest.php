<?php

use Plugins\G7\Builder\Store\HistoryPolicy;
use Plugins\G7\Builder\Store\PageHistory;
use Plugins\G7\Builder\Store\PageStore;

/*
 * Edit-mode details (helpers from EditModeStoreTest):
 * - an old draft (base revision 0) warns "direct edits are lost" only when its content differs from the published one;
 * - a published row that cannot be sanitized is reported as `invalid` in direct edit (the editor dims "Save");
 * - copying the published layout into the draft turns an old "Full" width of a template into the content width;
 * - one history cap for all kinds (no per-kind caps left).
 */

function g7b_td_raw(string $status, mixed $config, int $revision): void
{
    G7bDb::insert('builder_pages', ['page_key' => 'embed-a', 'status' => $status, 'schema_version' => 1, 'revision' => $revision,
        'config' => is_string($config) ? $config : json_encode($config, JSON_UNESCAPED_UNICODE), 'updated_by' => 1, 'updated_at' => 'x', 'created_at' => 'x']);
}

T::case('옛 초안(판 0) — 내용이 발행본과 같으면 경고 없음, 다르면 경고', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('같은'), 1, 1);
    g7b_td_raw('draft', json_encode(g7b_mode_cfg('같은'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), 0);
    T::same(false, $editor->editing('embed-a', 'draft')['stale'], '같은 내용 → 경고 없음');
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('같은'), 1, 1);
    g7b_td_raw('draft', g7b_mode_cfg('다른'), 0);
    T::same(true, $editor->editing('embed-a', 'draft')['stale'], '다른 내용 → 경고');
});

T::case('발행본 정제 실패 — 바로 편집 데이터는 invalid(빈 구성을 그대로 저장하지 못하게)', function (): void {
    [$store, $editor] = g7b_mode_kit();
    g7b_td_raw('published', '{"_meta":{"version":1},"sections":"broken"}', 1);
    $d = $editor->editing('embed-a', 'direct');
    T::same(['invalid', []], [$d['source'], $d['config']['sections'] ?? null], '원천 invalid·빈 구성 표시');
    [$store, $editor] = g7b_mode_kit();
    T::same('empty', $editor->editing('embed-a', 'direct')['source'], '발행본 없음은 empty 그대로');
});

T::case('발행본 → 초안 복사 — 저장 문자열 그대로(0.9.0: 템플릿 「전체」 폭도 그대로)', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $cfg = g7b_mode_cfg('폭');
    $cfg['sections'][0]['settings']['width'] = 'full';
    g7b_td_raw('published', $cfg, 3);
    T::same(true, $editor->copyToDraft('embed-a', 1)['ok'], '복사');
    T::same('full', $store->find('embed-a', 'draft')['config']['sections'][0]['settings']['width'] ?? null, '초안도 전체 폭');
    T::same(true, $store->pair('embed-a')['draft']['config'] === $store->pair('embed-a')['published']['config'], '저장 문자열 그대로');
    T::same('full', $store->find('embed-a', 'published')['config']['sections'][0]['settings']['width'] ?? null, '발행본 그대로');
    T::same(3, $store->find('embed-a', 'draft')['revision'] ?? null, '기댄 판 = 발행 판');
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('보통'), 1, 1);
    $editor->copyToDraft('embed-a', 1);
    T::same(true, $store->pair('embed-a')['draft']['config'] === $store->pair('embed-a')['published']['config'], '폭이 맞으면 저장 문자열 그대로(같음 판정)');
});

T::case('이력 상한은 종류 합 하나 — 옛 종류별 상수 없음', function (): void {
    T::same([PageStore::KIND_PRESET_BACKUP, PageStore::KIND_IMPORT_BACKUP, PageStore::KIND_DIRECT_BACKUP], PageHistory::BACKUP_KINDS, '백업 종류 목록');
    foreach (['HISTORY_KEEP', 'BACKUP_KEEP', 'IMPORT_KEEP'] as $name) {
        T::same(false, defined(PageStore::class.'::'.$name), '옛 상수 없음: '.$name);
    }
    T::same(false, method_exists(HistoryPolicy::class, 'staleByKind'), '종류별 자르기 함수 없음');
    T::same('preset_backup', PageHistory::kindOf('preset_backup'), '종류 판정 그대로');
    T::same(PageStore::KIND_PUBLISH, PageHistory::kindOf('preset_backupx'), '모르는 값은 게시 이력');
});
