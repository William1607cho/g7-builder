<?php

use Plugins\G7\Builder\Import\HomeWidgetsImporter;
use Plugins\G7\Builder\Import\ImportOutput;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PresetApplier;

/*
 * 1e-2 명령서 4-4 #7·#8(1e 검토 낮음) — 기본 구성 공지 티커 slug 표식은 --apply 때 프리셋 적용 resolveSlugs 로 id 로 풀고(못 풀면 표식 그대로 + 보고),
 * limits.exceeded 는 변환 결과의 실제 수로 판정(실패 경로에도 칸). 시험 자료는 가짜 구성·가짜 게시판 slug 뿐이다.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

/** 티커 칸 게시판 값(기본 구성 2번 섹션) */
function g7b_ticker_boards(array $config): mixed
{
    return $config['sections'][1]['columns'][0]['blocks'][0]['props']['boards'] ?? null;
}

T::case('4-4 #7 기본 구성 티커 slug 표식 — --apply 때 id 로 풀림(프리셋 적용과 같은 함수), 기본 실행은 표식 그대로', function (): void {
    G7bDb::reset();
    [$imp, $store] = g7b_importer();
    $plain = $imp->run(null, 'stored', null, false, null, false, ['notice' => 7]);
    T::same(['mode' => 'only', 'ids' => [], 'slug' => 'notice'], g7b_ticker_boards($plain['result']), '기본 실행: 표식 그대로(쓰기 없음)');
    T::same(false, array_key_exists('slugs', $plain['report']), '기본 실행: slug 보고 칸 없음');
    $out = $imp->run(null, 'stored', null, true, null, true, ['free' => 3, 'notice' => 7]);
    T::same(['mode' => 'only', 'ids' => [7]], g7b_ticker_boards($out['result']), '--apply: notice → id 7');
    T::same(['mode' => 'only', 'ids' => [7]], g7b_ticker_boards($store->find('home', PageStore::STATUS_DRAFT)['config']), '초안에도 id 7');
    T::same(['resolved' => 1, 'unresolved' => []], $out['report']['slugs'], '보고: 푼 표식 1·못 푼 것 0');
    T::same(PresetApplier::resolveSlugs($plain['result'], ['notice' => 7]), $out['result'], '프리셋 적용 resolveSlugs 결과와 같음');
});

T::case('4-4 #7 풀 수 없으면 표식 그대로 두고 보고(초안에는 표식) — 다시 --apply 해도 「변화 없음」', function (): void {
    G7bDb::reset();
    [$imp, $store] = g7b_importer();
    $out = $imp->run(null, 'stored', null, true, null, true, ['free' => 3]);
    T::same(['mode' => 'only', 'ids' => [], 'slug' => 'notice'], g7b_ticker_boards($store->find('home', PageStore::STATUS_DRAFT)['config']), '초안에 표식 그대로');
    T::same(['resolved' => 0, 'unresolved' => ['notice']], $out['report']['slugs'], '보고: 못 푼 slug notice');
    $again = $imp->run(null, 'stored', null, true, null, true, ['free' => 3]);
    T::same('변화 없음', $again['report']['apply'], '같은 입력 다시 → 변화 없음');
    $resolved = $imp->run(null, 'stored', null, true, null, true, ['notice' => 4]);
    T::same(['초안에 씀', ['mode' => 'only', 'ids' => [4]]], [$resolved['report']['apply'], g7b_ticker_boards($store->find('home', PageStore::STATUS_DRAFT)['config'])], '게시판이 생기면 다음 --apply 에서 id 로 풀어 씀');
});

T::case('4-4 #7 slug 표 만들기 — 처음 것·빈 slug·0 이하 id 뺌, 저장 구성(id 지정)은 표식이 없어 그대로', function (): void {
    T::same(['a' => 1, 'b' => 2], ImportOutput::idBySlug([['id' => 1, 'slug' => 'a'], ['id' => 9, 'slug' => 'a'], ['id' => 2, 'slug' => 'b'], ['id' => 0, 'slug' => 'c'], ['id' => 5, 'slug' => '']]), 'slug => id');
    G7bDb::reset();
    [$imp] = g7b_importer();
    $out = $imp->run(g7b_hw_fake(), 'stored', null, true, null, false, ['notice' => 7]);
    T::same(['resolved' => 0, 'unresolved' => []], $out['report']['slugs'], '저장 구성 티커는 id 지정 → 표식 0');
    T::same([], HomeWidgetsImporter::slugMarkers($out['result']), '결과에 표식 0');
});

T::case('4-4 #8 limits.exceeded 는 실제 판정 — 성공 경로 거짓, 상한을 넘는 변환 결과면 참(실패 경로에도 칸)', function (): void {
    G7bDb::reset();
    [$imp] = g7b_importer();
    $ok = $imp->run(g7b_hw_fake(), 'file', null, false, null);
    T::same(['sections' => 50, 'blocks' => 200, 'input_sections' => 4, 'input_blocks' => 6, 'exceeded' => false], $ok['report']['limits'], '성공 경로: 실제 수·거짓');
    $doc = ['sections' => array_fill(0, 51, ['columns' => [['blocks' => [['type' => 'spacer']]]]])];
    T::same(true, HomeWidgetsImporter::limits($doc)['exceeded'], '섹션 51 → 참');
    $doc = ['sections' => array_fill(0, 50, ['columns' => array_fill(0, 4, ['blocks' => [[], []]])])];
    T::same([400, true], [HomeWidgetsImporter::limits($doc)['input_blocks'], HomeWidgetsImporter::limits($doc)['exceeded']], '블록 400 → 참');
    $doc = ['sections' => array_fill(0, 50, ['columns' => array_fill(0, 4, ['blocks' => [[]]])])];
    T::same(false, HomeWidgetsImporter::limits($doc)['exceeded'], '섹션 50·블록 200 → 거짓(상한과 같음)');
    T::same(['sections' => 50, 'blocks' => 200, 'input_sections' => 0, 'input_blocks' => 0, 'exceeded' => false], HomeWidgetsImporter::limits(['sections' => 'x']), '형식 틀림 → 0');
    $fail = $imp->run(['sections' => [['enabled' => true, 'columns' => 1, 'cols' => [['type' => 'recent']]]]], 'file', null, false, null);
    T::true(array_key_exists('limits', $fail['report']), '모든 경로에 limits 칸(성공 경로 대조)');
});

T::case('4-4 #8 정제 실패 경로 보고서에도 limits 칸(실제 판정)', function (): void {
    G7bDb::reset();
    $store = new PageStore;
    $inv = new G7bImportInvalidator;
    // 판 0 까지만 아는 변환기 — 변환 결과(판 1)를 「새 판」이라 거부해 정제가 실패한다(정제기는 final 이라 이렇게 실패를 만든다)
    $sanitizer = new \Plugins\G7\Builder\Schema\PageSanitizer(\Plugins\G7\Builder\Schema\BlockRegistry::defaults(), new \Plugins\G7\Builder\Schema\SchemaMigrator([], 0));
    $imp = new HomeWidgetsImporter($sanitizer, $store, $inv);
    $out = $imp->run(g7b_hw_fake(), 'file', null, true, null);
    T::same(false, $out['ok'], '실패');
    T::same(['sections' => 50, 'blocks' => 200, 'input_sections' => 4, 'input_blocks' => 6, 'exceeded' => false], $out['report']['limits'] ?? null, '실패 경로에도 limits(실제 수)');
    T::same(false, $out['report']['written'], '쓰지 않음');
});
