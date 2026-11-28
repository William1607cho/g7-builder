<?php

use Plugins\G7\Builder\Import\HomeWidgetsImporter;
use Plugins\G7\Builder\Import\ImportOutput;
use Plugins\G7\Builder\Store\PageStore;

/*
 * 1e-2 명령서 4-3(1e 검토 #4·#3) — 입력 상태(stored·defaults·file), defaults 면 --apply 거부(--allow-defaults 로만),
 * 지금 초안과 같은 구성이면 백업·쓰기 건너뜀. 시험 자료는 ImportHomeWidgetsTest 의 가짜 구성·도우미뿐이다.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

/** 가져오기 백업 줄 수 */
function g7b_import_backups(): int
{
    return count(array_filter(G7bDb::$tables['builder_page_history'] ?? [], static fn (array $r): bool => $r['kind'] === PageStore::KIND_IMPORT_BACKUP));
}

T::case('4-3 입력 상태 — stored·defaults·file 중 하나(보고서·요약 줄)', function (): void {
    G7bDb::reset();
    [$imp] = g7b_importer();
    T::same('stored', $imp->run(g7b_hw_fake(), 'stored', null, false, null)['report']['state'], '저장 구성 읽음 → stored');
    T::same('file', $imp->run(g7b_hw_fake(), 'file', null, false, null)['report']['state'], '--from-file → file');
    foreach (['저장값 없음' => null, '문자열' => 'abc', '형식 틀림' => ['sections' => 'x'], '빈 객체' => []] as $why => $raw) {
        T::same('defaults', $imp->run($raw, 'stored', null, false, null)['report']['state'], "{$why}(저장 구성) → defaults");
        T::same('defaults', $imp->run($raw, 'file', null, false, null)['report']['state'], "{$why}(파일) → defaults(원천과 관계없이)");
    }
    T::same(['stored', 'defaults', 'file'], [HomeWidgetsImporter::STATE_STORED, HomeWidgetsImporter::STATE_DEFAULTS, HomeWidgetsImporter::STATE_FILE], '상태 이름 3개');
    $line = ImportOutput::summary($imp->run(null, 'stored', null, false, null)['report']);
    T::true(str_starts_with($line, '입력: defaults / 섹션: 2 / 블록: 3 / 결과: 쓰지 않음'), '요약 줄에 입력 상태: '.$line);
    T::same('입력: ? / 섹션: 9 / 블록: 0 / 결과: 쓰지 않음', ImportOutput::summary(['state' => '<b>x</b>', 'sections' => '9x']), '요약 줄은 정해진 이름·정수만(모르는 상태는 ?, 수는 정수로)');
});

T::case('4-3 defaults 상태에서 --apply 거부 — 종료 실패, 초안·이력 변화 0(저장값 없음·문자열·형식 틀림 각각)', function (): void {
    foreach (['저장값 없음' => null, '문자열' => 'abc', '형식 틀림' => ['sections' => 'x'], '섹션 칸이 목록 아님' => ['sections' => 5]] as $why => $raw) {
        G7bDb::reset();
        [$imp, $store, $inv] = g7b_importer();
        $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
        $before = G7bDb::$tables;
        $out = $imp->run($raw, 'stored', null, true, null);
        T::same(false, $out['ok'], "{$why}: 실패(종료 코드 0 아님)");
        T::same([false, '거부(기본 구성)'], [$out['report']['written'], $out['report']['apply']], "{$why}: 쓰지 않음·거부");
        T::true(str_contains($out['report']['errors'][0] ?? '', '--allow-defaults'), "{$why}: 오류에 --allow-defaults 안내");
        T::same($before, G7bDb::$tables, "{$why}: 초안·이력 변화 0");
        T::same([], $inv->calls, "{$why}: 무효화 0");
        T::same(true, str_contains(ImportOutput::summary($out['report']), '거부(기본 구성) — 쓰지 않음'), "{$why}: 요약 줄 거부");
    }
});

T::case('4-3 --allow-defaults 를 함께 주면 기본 구성을 초안에 쓴다(백업 1)', function (): void {
    G7bDb::reset();
    [$imp, $store] = g7b_importer();
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $out = $imp->run(null, 'stored', null, true, null, true);
    T::same([true, true, '초안에 씀'], [$out['ok'], $out['report']['written'], $out['report']['apply']], '썼음');
    T::same($out['result'], $store->find('home', PageStore::STATUS_DRAFT)['config'], '초안 = 기본 구성 변환 결과');
    T::same(1, g7b_import_backups(), '가져오기 전 백업 1');
    G7bDb::reset();
    [$imp] = g7b_importer();
    T::same(true, $imp->run(g7b_hw_fake(), 'stored', null, true, null, true)['ok'], 'stored 상태에서 --allow-defaults 는 영향 없음(그냥 적용)');
});

T::case('4-3 같은 구성이면 「변화 없음」 — 백업 0·초안 그대로·무효화 0, 다른 구성이면 1e 와 같이 백업 1', function (): void {
    G7bDb::reset();
    [$imp, $store, $inv] = g7b_importer();
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $first = $imp->run(g7b_hw_fake(), 'stored', null, true, null);
    T::same([true, '초안에 씀'], [$first['report']['written'], $first['report']['apply']], '다른 구성 → 씀');
    T::same(1, g7b_import_backups(), '다른 구성 → 백업 1(1e 와 같음)');
    $tables = G7bDb::$tables;
    $inv->calls = [];
    $same = $imp->run(g7b_hw_fake(), 'stored', null, true, null);
    T::same([true, false, '변화 없음'], [$same['ok'], $same['report']['written'], $same['report']['apply']], '같은 구성 → 변화 없음');
    T::same(false, array_key_exists('backup_id', $same['report']), '백업 id 없음');
    T::same($tables, G7bDb::$tables, '같은 구성 → DB 변화 0(백업 0·초안 그대로)');
    T::same([], $inv->calls, '같은 구성 → 무효화 0');
    T::same(true, str_contains(ImportOutput::summary($same['report']), '변화 없음 — 쓰지 않음'), '요약 줄 변화 없음');

    // 칸 순서만 다른 초안도 같은 구성으로 본다(정규화 비교) — 값·목록 순서가 다르면 다른 구성
    $draft = $store->find('home', PageStore::STATUS_DRAFT)['config'];
    $reordered = array_reverse($draft, true);
    $reordered['sections'][0] = array_reverse($reordered['sections'][0], true);
    T::true(HomeWidgetsImporter::sameConfig($draft, $reordered), '객체 칸 순서만 다름 → 같음');
    $listSwapped = $draft;
    $listSwapped['sections'] = array_reverse($draft['sections']);
    T::same(false, HomeWidgetsImporter::sameConfig($draft, $listSwapped), '섹션 목록 순서 다름 → 다름');
    $typeChanged = $draft;
    $typeChanged['sections'][0]['columns'][0]['blocks'][0]['props']['limit'] = '7';
    T::same(false, HomeWidgetsImporter::sameConfig($draft, $typeChanged), '값 타입 다름(7 ↔ "7") → 다름');

    $raw = g7b_hw_fake();
    $raw['sections'][0]['cols'][0]['title'] = '바뀐 제목';
    $changed = $imp->run($raw, 'stored', null, true, null);
    T::same([true, '초안에 씀'], [$changed['report']['written'], $changed['report']['apply']], '한 칸 바뀜 → 씀');
    T::same(2, g7b_import_backups(), '한 칸 바뀜 → 백업 하나 더');
});

T::case('4-3 초안이 없으면 같은 구성 비교 없이 쓴다(1e 와 같이 백업 0)', function (): void {
    G7bDb::reset();
    [$imp, $store] = g7b_importer();
    $out = $imp->run(g7b_hw_fake(), 'file', null, true, null);
    T::same([true, '초안에 씀'], [$out['report']['written'], $out['report']['apply']], '썼음');
    T::same(0, g7b_import_backups(), '초안이 없어 백업 0');
    T::same($out['result'], $store->find('home', PageStore::STATUS_DRAFT)['config'], '초안 = 결과');
});
