<?php

use Plugins\G7\Builder\Import\HomeWidgetsImporter;

/*
 * 1e-2 검토 F1 처리(2차, 1e-4) 시험.
 * 시험 자료는 이 파일의 가짜 구성과 ImportHomeWidgetsTest 의 도우미뿐이다.
 */

/** @return array<string, array{0: array<string, mixed>, 1: array<string, int>}> 입력 => [원값, slug 대응표] */
function g7b_f1b_inputs(): array
{
    $slug = ['notice' => 7];

    return [
        '가' => [['sections' => [null, null, ['enabled' => false, 'columns' => 2, 'cols' => [['type' => 'recent'], ['type' => 'popular']]], null, null]], []],
        '나' => [['sections' => [['enabled' => true, 'columns' => 2, 'cols' => [['type' => 'recent', 'icon' => 'no-such-icon'], ['type' => 'popular']]], null, null, null, null]], []],
        '다' => [['sections' => [['enabled' => true, 'columns' => 2, 'cols' => [['type' => 'recent', 'icon' => 'clock'], ['type' => 'popular', 'icon' => 'fire']]], null, null, null, null]], []],
        '라' => [['sections' => [null, null, ['enabled' => true, 'columns' => 1, 'cols' => [['type' => 'no-such-type']]], null, null]], []],
        '마' => [['sections' => [null, ['enabled' => true, 'columns' => 1, 'cols' => [['type' => 'ticker', 'boards' => ['mode' => 'only', 'ids' => [7]]]]], null, null, null]], $slug],
        '바' => [['sections' => [null, null, null, ['enabled' => false, 'columns' => 1, 'cols' => [['type' => 'gallery', 'title' => '사진']]], null]], []],
    ];
}

/** @return array<string, array{0: array<string, mixed>, 1: array<string, int>}> */
function g7b_f1b_other_inputs(): array
{
    return [
        '사' => [['sections' => [null, ['enabled' => true, 'columns' => 1, 'cols' => [['type' => 'ticker', 'boards' => ['mode' => 'only', 'ids' => [7]]]]], null, null, null]], []],
        '아' => [['sections' => [['enabled' => true, 'columns' => 2, 'cols' => [['type' => 'recent', 'icon' => 'star'], ['type' => 'popular']]], null, null, null, null]], []],
        '자' => [['sections' => [null, null, ['enabled' => true, 'columns' => 1, 'cols' => [['type' => 'recent']]], null, null]], []],
    ];
}

T::case('F1 처리(2차) — 사례 1', function (): void {
    G7bDb::reset();
    [$imp] = g7b_importer();
    foreach (g7b_f1b_inputs() as $why => [$raw, $slug]) {
        T::same('defaults', $imp->run($raw, 'stored', null, false, null, false, $slug)['report']['state'], "{$why}: 저장 구성 → defaults");
        T::same('defaults', $imp->run($raw, 'file', null, false, null, false, $slug)['report']['state'], "{$why}: 파일 → defaults");
    }
});

T::case('F1 처리(2차) — 사례 2', function (): void {
    foreach (g7b_f1b_inputs() as $why => [$raw, $slug]) {
        G7bDb::reset();
        [$imp, $store, $inv] = g7b_importer();
        $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
        $before = G7bDb::$tables;
        $out = $imp->run($raw, 'stored', null, true, null, false, $slug);
        T::same([false, false, '거부(기본 구성)'], [$out['ok'], $out['report']['written'], $out['report']['apply'] ?? null], "{$why}: 실패·쓰지 않음·거부");
        T::same($before, G7bDb::$tables, "{$why}: 초안·이력 변화 0");
        T::same([], $inv->calls, "{$why}: 무효화 0");

        G7bDb::reset();
        [$imp2] = g7b_importer();
        $ok = $imp2->run($raw, 'stored', null, true, null, true, $slug);
        T::same([true, true], [$ok['ok'], $ok['report']['written']], "{$why}: --allow-defaults 면 씀");
    }
});

T::case('F1 처리(2차) — 사례 3', function (): void {
    foreach (g7b_f1b_other_inputs() as $why => [$raw, $slug]) {
        G7bDb::reset();
        [$imp] = g7b_importer();
        T::same('stored', $imp->run($raw, 'stored', null, false, null, false, $slug)['report']['state'], "{$why}: stored");
        $out = $imp->run($raw, 'stored', null, true, null, false, $slug);
        T::same([true, true], [$out['ok'], $out['report']['written']], "{$why}: --apply 씀");
    }
    G7bDb::reset();
    [$imp] = g7b_importer();
    T::same('stored', $imp->run(g7b_hw_fake(), 'stored', null, false, null, false, ['notice' => 7])['report']['state'], '가짜 구성 → stored');
});

T::case('F1 처리(2차) — 사례 4', function (): void {
    foreach (g7b_f1b_inputs() + g7b_f1b_other_inputs() as $why => [$raw, $slug]) {
        G7bDb::reset();
        [$imp] = g7b_importer();
        $dry = $imp->run($raw, 'stored', null, false, null, false, $slug)['report']['state'];
        $app = $imp->run($raw, 'stored', null, true, null, false, $slug)['report']['state'];
        T::same($dry, $app, "{$why}: 상태 같음");
    }
});

T::case('F1 처리(2차) — 사례 6', function (): void {
    $tickerEmpty = ['sections' => [null, ['enabled' => true, 'columns' => 1, 'cols' => [['type' => 'ticker', 'boards' => ['mode' => 'only', 'ids' => []]]]], null, null, null]];
    foreach (['차' => [$tickerEmpty, [], 'defaults'], '카' => [$tickerEmpty, ['notice' => 7], 'stored']] as $why => [$raw, $slug, $want]) {
        G7bDb::reset();
        [$imp] = g7b_importer();
        T::same($want, $imp->run($raw, 'stored', null, false, null, false, $slug)['report']['state'], "{$why}: 기본 실행");
        $out = $imp->run($raw, 'stored', null, true, null, false, $slug);
        T::same($want, $out['report']['state'], "{$why}: --apply 상태");
        T::same($want === 'stored', $out['report']['written'], "{$why}: --apply 씀 여부");
    }
});

T::case('F1 처리(2차) — 사례 5', function (): void {
    [$imp] = g7b_importer();
    $base = $imp->run(null, 'stored', null, false, null)['result'];
    T::true(is_array($base), '기본 구성 결과(전제)');
    T::same(true, HomeWidgetsImporter::sameConfig($base, $base), '자기 자신 = 같음');
    T::same(false, HomeWidgetsImporter::sameConfig(['sections' => []], $base), '섹션 0 ≠ 기본');
    T::same(false, HomeWidgetsImporter::sameConfig(['sections' => null], ['sections' => []]), 'null ≠ 빈 목록');
    T::same(false, HomeWidgetsImporter::sameConfig(['sections' => ''], ['sections' => []]), '빈 문자열 ≠ 빈 목록');
    T::same(false, HomeWidgetsImporter::sameConfig([], ['sections' => []]), '칸 없음 ≠ 빈 목록');
});
