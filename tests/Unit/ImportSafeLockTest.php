<?php

use Plugins\G7\Builder\Store\PageStore;

/*
 * 1e-3 명령서 4-2(1e-2 검토 F7) — 「변화 없음」 비교는 초안 쓰기와 같은 트랜잭션 안에서 페이지 행을 잠근 뒤 한다
 * (프리셋 적용·가져오기의 기존 방식 — PageStore::backupThenDraft). 비교 대상에 초안의 schema_version 을 넣는다.
 * schema_version 이 없거나(null·칸 없음) 다르면 「변화 있음」. 시험 자료는 ImportHomeWidgetsTest 의 가짜 구성뿐이다.
 */

/** 초안 행 번호(가짜 DB 표 안) */
function g7b_draft_index(): int
{
    foreach (G7bDb::$tables['builder_pages'] as $i => $r) {
        if ($r['page_key'] === 'home' && $r['status'] === PageStore::STATUS_DRAFT) {
            return $i;
        }
    }

    throw new RuntimeException('초안 없음');
}

/** 가짜 구성을 한 번 가져와 초안에 둔다 */
function g7b_import_once(): array
{
    G7bDb::reset();
    [$imp, $store, $inv] = g7b_importer();
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $first = $imp->run(g7b_hw_fake(), 'stored', null, true, null);
    T::same('초안에 씀', $first['report']['apply'], '준비: 첫 가져오기는 씀');
    $inv->calls = [];
    G7bDb::$locks = [];

    return [$imp, $store, $inv];
}

T::case('4-2 같은 구성 → 건너뜀·이력 그대로, 비교는 페이지 행을 잠근 뒤(같은 트랜잭션)', function (): void {
    [$imp, , $inv] = g7b_import_once();
    $tables = G7bDb::$tables;
    $out = $imp->run(g7b_hw_fake(), 'stored', null, true, null);
    T::same([true, false, '변화 없음'], [$out['ok'], $out['report']['written'], $out['report']['apply']], '같은 구성 → 변화 없음');
    T::same($tables, G7bDb::$tables, '이력·초안 그대로');
    T::same([], $inv->calls, '무효화 0');
    T::same(['builder_pages'], G7bDb::$locks, '비교 전에 초안 행을 잠금(한 번)');
});

T::case('4-2 schema_version 만 다름·없음 → 적용, 가져오기 전 백업 1줄 추가', function (): void {
    // 0.9.0: the current schema is 2 — 1 is now an older schema
    foreach (['0(옛 판)' => 0, '1(옛 판)' => 1, '3(다른 판)' => 3, 'null' => null, '칸 없음' => '__unset__', '실수 2.0' => 2.0, '문자열 "x"' => 'x', '빈 문자열' => ''] as $why => $value) {
        [$imp, $store] = g7b_import_once();
        $i = g7b_draft_index();
        if ($value === '__unset__') {
            unset(G7bDb::$tables['builder_pages'][$i]['schema_version']);
        } else {
            G7bDb::$tables['builder_pages'][$i]['schema_version'] = $value;
        }
        $backups = g7b_import_backups();
        $out = $imp->run(g7b_hw_fake(), 'stored', null, true, null);
        T::same([true, true, '초안에 씀'], [$out['ok'], $out['report']['written'], $out['report']['apply']], "schema_version {$why} → 적용");
        T::same($backups + 1, g7b_import_backups(), "schema_version {$why} → 백업 1줄 추가");
        T::same(2, $store->find('home', PageStore::STATUS_DRAFT)['schema_version'], "schema_version {$why} → 초안은 지금 판(2)");
    }
});

T::case('4-2 schema_version 이 숫자 문자열 "2"(DB 드라이버 표기) → 같은 판으로 보고 건너뜀', function (): void {
    [$imp] = g7b_import_once();
    G7bDb::$tables['builder_pages'][g7b_draft_index()]['schema_version'] = '2';
    $tables = G7bDb::$tables;
    $out = $imp->run(g7b_hw_fake(), 'stored', null, true, null);
    T::same('변화 없음', $out['report']['apply'], '"2" → 변화 없음');
    T::same($tables, G7bDb::$tables, 'DB 변화 0');
});

T::case('4-2 잠그기 직전에 다른 쓰기가 끝났으면 그 쓰기를 백업하고 가져오기를 쓴다(비교와 쓰기 사이 틈 없음)', function (): void {
    [$imp, $store] = g7b_import_once();
    $other = ['_meta' => ['version' => 1], 'sections' => [['id' => 'other-write']]];
    G7bDb::$onLock = static function () use ($other): void {
        G7bDb::$tables['builder_pages'][g7b_draft_index()]['config'] = json_encode($other);
    };
    $backups = g7b_import_backups();
    $out = $imp->run(g7b_hw_fake(), 'stored', null, true, null);
    T::same('초안에 씀', $out['report']['apply'] ?? null, '잠근 뒤 본 초안이 달라 → 씀');
    T::same($out['result'], $store->find('home', PageStore::STATUS_DRAFT)['config'], '초안 = 가져온 구성');
    T::same($backups + 1, g7b_import_backups(), '백업 1줄 추가');
    $latest = $store->latestBackupId('home', PageStore::KIND_IMPORT_BACKUP);
    T::same($other, $latest === null ? null : $store->historyFind('home', $latest)['config'], '백업 = 잠그기 직전에 쓰인 구성(잃지 않음)');
});
