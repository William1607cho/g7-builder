<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\Invalidator;
use Plugins\G7\Builder\Support\PageEditor;

/*
 * 0.8.0: edit modes. "Direct edit" saves straight into the published layout (the published layout before the
 * save goes to the history as `direct_backup`); "draft edit" keeps the draft. The draft row's `revision` records the
 * published revision it was based on (no migration):
 *   copy published → draft        = published revision
 *   first draft save (no draft)   = published revision (the editor showed the published copy), 0 when none
 *   later draft saves             = kept
 *   preset · restore · import     = published revision at that moment (the draft is replaced)
 *   publish the draft             = the new revision
 *   direct save                   = draft untouched (so publishing it later warns: the direct edits would be lost)
 * Real PageStore on the in-memory DB stub (tests/stubs/DbStubs.php).
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

final class G7bModeInvalidator implements Invalidator
{
    public array $calls = [];

    public function published(string $pageKey): void
    {
        $this->calls[] = 'published';
    }

    public function draftChanged(string $pageKey): void
    {
        $this->calls[] = 'draftChanged';
    }
}

function g7b_mode_cfg(string $title): array
{
    return (new PageSanitizer(BlockRegistry::defaults()))->sanitize(['_meta' => ['version' => 1], 'sections' => [
        ['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => $title]]]]]],
    ]])->config;
}

/** @return array{0: PageStore, 1: PageEditor, 2: G7bModeInvalidator} */
function g7b_mode_kit(): array
{
    G7bDb::reset();
    $store = new PageStore;
    $inv = new G7bModeInvalidator;

    return [$store, new PageEditor($store, new PageSanitizer(BlockRegistry::defaults()), $inv), $inv];
}

function g7b_mode_rev(PageStore $s, string $status): ?int
{
    return $s->find('embed-a', $status)['revision'] ?? null;
}

T::case('revision — 복사는 발행 판, 첫 초안 저장도 발행 판(없으면 0), 이어 저장은 그대로', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안만'), 1);
    T::same(0, g7b_mode_rev($store, 'draft'), '발행본 없을 때 첫 초안 0');
    $store->clear('embed-a', 'draft');
    $store->publish('embed-a', g7b_mode_cfg('판1'), 1, 1);
    $store->publish('embed-a', g7b_mode_cfg('판2'), 1, 1);
    T::same(['ok' => true, 'error' => null, 'revision' => 2], $editor->copyToDraft('embed-a', 1), '복사 결과');
    T::same(2, g7b_mode_rev($store, 'draft'), '복사 → 발행 판 2');
    T::same($store->find('embed-a', 'published')['config'], $store->find('embed-a', 'draft')['config'], '복사 = 발행본 구성');
    $store->clear('embed-a', 'draft');
    $editor->saveDraft('embed-a', g7b_mode_cfg('새 초안'), 1);
    T::same(2, g7b_mode_rev($store, 'draft'), '첫 초안 저장 → 발행 판 2');
    // the published revision moves without the draft only through a direct save
    $store->publishDirect('embed-a', g7b_mode_cfg('바로 저장 판3'), 1, 1);
    $editor->saveDraft('embed-a', g7b_mode_cfg('이어 저장'), 1);
    T::same(2, g7b_mode_rev($store, 'draft'), '이어 저장 → 그대로 2(그 사이 판 3)');
});

T::case('복사 — 발행본이 없으면 쓰지 않음', function (): void {
    [$store, $editor, $inv] = g7b_mode_kit();
    T::same(['ok' => false, 'error' => 'no_published', 'revision' => 0], $editor->copyToDraft('embed-a', 1), '없음');
    T::same(null, $store->find('embed-a', 'draft'), '초안 없음');
    T::same([], $inv->calls, '무효화 없음');
});

T::case('바로 편집 저장 — 발행본 즉시, 저장 직전 발행본은 이력(direct_backup), 초안 그대로', function (): void {
    [$store, $editor, $inv] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('판1'), 1, 1);
    $editor->copyToDraft('embed-a', 1);
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안 고침'), 1);
    $draftBefore = $store->find('embed-a', 'draft');
    $r = $editor->saveDirect('embed-a', ['_meta' => ['version' => 1], 'sections' => g7b_mode_cfg('바로 고침')['sections']], 7);
    T::same(true, $r['ok'], '저장됨');
    T::same(2, $r['revision'], '새 판 2');
    T::same(g7b_mode_cfg('바로 고침'), $store->find('embed-a', 'published')['config'], '발행본 = 바로 고친 구성');
    $h = G7bDb::$tables['builder_page_history'];
    $last = end($h);
    T::same(['direct_backup', 1], [$last['kind'], $last['revision']], '이력 마지막 = 바로 편집 저장 전(판 1)');
    T::same(g7b_mode_cfg('판1'), json_decode($last['config'], true), '이력 구성 = 저장 직전 발행본');
    T::same($draftBefore, $store->find('embed-a', 'draft'), '초안 그대로(판 1 기준)');
    T::true(in_array('published', $inv->calls, true), '발행 무효화');
    T::same(true, $editor->editing('embed-a', 'draft')['stale'], '초안 발행 때 「그 사이 바로 고친 내용」 경고 대상');
});

T::case('바로 편집 저장 — 정제 실패는 쓰지 않음, 홈 아닌 전체 폭은 씀(0.9.0)', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('판1'), 1, 1);
    $before = G7bDb::$tables;
    T::same(false, $editor->saveDirect('embed-a', 'not-a-config', 1)['ok'], '형식 오류');
    T::same($before, G7bDb::$tables, 'DB 변화 0');
    $full = g7b_mode_cfg('전체');
    $full['sections'][0]['settings']['width'] = 'full';
    T::same(true, $editor->saveDirect('embed-a', $full, 1)['ok'], '전체 폭 저장');
    T::same('full', $store->find('embed-a', 'published')['config']['sections'][0]['settings']['width'] ?? null, '발행본 전체 폭');
});

T::case('초안 발행 — 초안 revision 이 새 판으로, 경고 대상 아님', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('판1'), 1, 1);
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안'), 1);
    $editor->publish('embed-a', 1);
    T::same(2, g7b_mode_rev($store, 'draft'), '초안 판 = 2');
    $e = $editor->editing('embed-a', 'draft');
    T::same([false, true], [$e['stale'], $e['same_as_published']], '경고 없음·발행본과 같음');
    $h = G7bDb::$tables['builder_page_history'];
    T::same('publish', end($h)['kind'], '이력 종류 = 발행');
});

T::case('프리셋·되돌리기·가져오기(artisan) — 초안을 그때 발행 판 기준으로 바꿈', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('판1'), 1, 1);
    $editor->copyToDraft('embed-a', 1);
    $editor->saveDirect('embed-a', g7b_mode_cfg('바로 판2'), 1);
    T::same(1, g7b_mode_rev($store, 'draft'), '바로 저장 뒤 초안은 판 1 기준');
    $hid = (int) end(G7bDb::$tables['builder_page_history'])['id'];
    $editor->restoreToDraft('embed-a', $hid, 1);
    T::same(2, g7b_mode_rev($store, 'draft'), '되돌리기 → 판 2 기준');
    $store->publish('embed-a', g7b_mode_cfg('판3'), 1, 1);
    $store->applyPreset('embed-a', g7b_mode_cfg('프리셋'), 1, 1, 'landing');
    T::same(3, g7b_mode_rev($store, 'draft'), '프리셋 → 판 3 기준');
    $store->publish('embed-a', g7b_mode_cfg('판4'), 1, 1);
    (new \Plugins\G7\Builder\Support\PageWriter($store, new G7bModeInvalidator))->import('embed-a', g7b_mode_cfg('가져옴'), false, 1);
    T::same(4, g7b_mode_rev($store, 'draft'), '가져오기 → 판 4 기준');
});

T::case('편집 구성 응답 — 방식별 구성·초안 유무·기본 방식', function (): void {
    [$store, $editor] = g7b_mode_kit();
    $store->publish('embed-a', g7b_mode_cfg('발행'), 1, 1);
    $d = $editor->editing('embed-a', '');
    T::same(['direct', 'published', false, true], [$d['mode'], $d['source'], $d['has_draft'], $d['has_published']], '초안 없음 → 기본 바로 편집');
    T::same(g7b_mode_cfg('발행')['sections'], $d['config']['sections'], '바로 편집 = 발행본 구성');
    $editor->saveDraft('embed-a', g7b_mode_cfg('초안'), 1);
    T::same('draft', $editor->editing('embed-a', '')['mode'], '초안 있음 → 기본 초안 편집');
    T::same('draft', $editor->editing('embed-a', 'nope')['mode'], '모르는 값 → 기본');
    $dir = $editor->editing('embed-a', 'direct');
    T::same(['direct', true], [$dir['mode'], $dir['has_draft']], '바로 편집 + 초안 있음(안내 대상)');
    T::same(g7b_mode_cfg('발행')['sections'], $dir['config']['sections'], '초안이 있어도 바로 편집은 발행본');
    T::same(g7b_mode_cfg('초안')['sections'], $editor->editing('embed-a', 'draft')['config']['sections'], '초안 편집 = 초안');
    G7bDb::reset();
    $empty = $editor->editing('embed-a', 'direct');
    T::same(['direct', 'empty', [], false], [$empty['mode'], $empty['source'], $empty['config']['sections'], $empty['has_published']], '둘 다 없음 → 빈 구성');
});
