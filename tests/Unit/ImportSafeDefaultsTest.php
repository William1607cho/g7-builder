<?php

use Plugins\G7\Builder\Import\HomeWidgetsImporter;
use Plugins\G7\Builder\Import\HomeWidgetsLayout;

/*
 * 1e-2 검토 F1 처리(1e-3) 시험.
 * 시험 자료는 ImportHomeWidgetsTest 의 가짜 구성·도우미와 이 파일의 가짜 입력뿐이다.
 */

/** @return array<string, array<string, mixed>> */
function g7b_defaults_like_inputs(): array
{
    $real = g7b_hw_fake()['sections'][0];

    return [
        'ㄱ' => ['sections' => []],
        'ㄴ' => ['sections' => [null, null, null, null, null]],
        'ㄷ' => ['sections' => [0, 1, 2, 3, 4]],
        'ㄹ' => ['sections' => ['', '', '', '', '']],
        'ㅁ' => ['sections' => [[], [], [], [], []]],
        'ㅂ' => ['sections' => ['a' => $real]],
        'ㅅ' => ['sections' => [null, null, null, null, null, $real]],
        'ㅇ' => ['_meta' => ['version' => 1], 'sections' => []],
    ];
}

T::case('F1 처리 — 사례 1', function (): void {
    G7bDb::reset();
    [$imp] = g7b_importer();
    foreach (g7b_defaults_like_inputs() as $why => $raw) {
        $layout = new HomeWidgetsLayout;
        $n = $layout->normalize($raw);
        T::true(HomeWidgetsImporter::sameConfig(HomeWidgetsLayout::defaults(), $n['sections']), "{$why}: 전제");
        T::same('defaults', $n['state'], "{$why}: 정리 상태");
        T::same('defaults', $imp->run($raw, 'stored', null, false, null)['report']['state'], "{$why}: 저장 구성");
        T::same('defaults', $imp->run($raw, 'file', null, false, null)['report']['state'], "{$why}: 파일");
    }
});

T::case('F1 처리 — 사례 2', function (): void {
    foreach (g7b_defaults_like_inputs() as $why => $raw) {
        G7bDb::reset();
        [$imp, $store, $inv] = g7b_importer();
        $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
        $before = G7bDb::$tables;
        $out = $imp->run($raw, 'stored', null, true, null);
        T::same([false, false, '거부(기본 구성)'], [$out['ok'], $out['report']['written'], $out['report']['apply'] ?? null], "{$why}: 실패·쓰지 않음·거부");
        T::same($before, G7bDb::$tables, "{$why}: 초안·이력 변화 0");
        T::same([], $inv->calls, "{$why}: 무효화 0");
    }
    G7bDb::reset();
    [$imp] = g7b_importer();
    T::same(true, $imp->run(['sections' => []], 'stored', null, true, null, true)['ok'], '--allow-defaults 를 주면 적용(기존과 같음)');
});

T::case('F1 처리 — 사례 3', function (): void {
    G7bDb::reset();
    [$imp] = g7b_importer();
    T::same('stored', $imp->run(g7b_hw_fake(), 'stored', null, false, null)['report']['state'], '가짜 구성 → stored');
    $one = ['sections' => [['enabled' => false, 'columns' => 2, 'cols' => []]]];
    T::same('stored', $imp->run($one, 'stored', null, false, null)['report']['state'], 'ㅈ → stored');
    $limit = ['sections' => [['enabled' => true, 'columns' => 2, 'cols' => [['type' => 'recent', 'limit' => 9], ['type' => 'popular']]]]];
    T::same('file', $imp->run($limit, 'file', null, false, null)['report']['state'], 'ㅊ → file');
});
