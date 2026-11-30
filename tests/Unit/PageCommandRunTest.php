<?php

use Plugins\G7\Builder\Console\Commands\ImportHomeWidgetsCommand;
use Plugins\G7\Builder\Console\Commands\PageClearCommand;
use Plugins\G7\Builder\Console\Commands\PagePublishCommand;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageWriter;

/*
 * 1e-3 명령서 4-6(1e-2 검토 F9) — artisan 명령 점검을 소스 글자 세기에서 `handle()` 실제 실행으로 넓힌다.
 * 대상: import-home-widgets(기본·--apply·--allow-defaults·같은 구성 건너뜀), page-publish, page-clear --published-only.
 * 명령 흉내는 tests/stubs/ConsoleStubs.php, 도우미는 ImportHomeWidgetsTest·ImportOutputTest·ImportSafeWriteTest 와 같다. 가짜 구성만 쓴다.
 */

/** @return array{0: int, 1: Illuminate\Console\Command} */
function g7b_cmd_exec(Illuminate\Console\Command $cmd, array $opts, object ...$deps): array
{
    $cmd->g7bOptions = $opts;

    return [$cmd->handle(...$deps), $cmd];
}

/** 2a: 명령의 페이지 키 판정기(메모리 DB 의 묶음 기록을 본다) */
function g7b_cmd_access(): Plugins\G7\Builder\Support\PageAccess
{
    return new Plugins\G7\Builder\Support\PageAccess(new Plugins\G7\Builder\Store\BundleStore);
}

/** 파일 권한 4자리 */
function g7b_perm(string $path): string
{
    clearstatcache();

    return substr(sprintf('%o', fileperms($path)), -4);
}

T::case('4-6 import-home-widgets 기본 — 쓰기 0, 보고서만(파일 0600·표준출력), 구성 원문 없음', function (): void {
    $dir = g7b_out_dir();
    [$imp] = g7b_cmd_setup();
    $before = G7bDb::$tables;
    [$rc, $cmd] = g7b_cmd_exec(new ImportHomeWidgetsCommand, ['report' => $dir.'/r.json'], $imp);
    T::same(ImportHomeWidgetsCommand::SUCCESS, $rc, '종료 코드 0');
    T::same($before, G7bDb::$tables, '초안·이력 그대로(쓰기 0)');
    T::same('0600', g7b_perm($dir.'/r.json'), '보고서 파일 0600');
    $doc = json_decode((string) file_get_contents($dir.'/r.json'), true);
    T::same(['report'], array_keys($doc), '보고서 파일 = 보고서 문서');
    T::same(['stored', false, 'not_requested'], [$doc['report']['state'], $doc['report']['written'], $doc['report']['result_file']], '상태 stored·쓰지 않음·결과 파일 없음');
    T::same([], $cmd->output->out->lines, '--report 를 주면 표준출력 0');
    T::true(str_starts_with($cmd->output->err->lines[0] ?? '', '입력: stored / 섹션: 4 / 블록: 6 / 결과: 쓰지 않음'), '요약 줄(표준오류)');
    unlink($dir.'/r.json');

    [$rc, $cmd] = g7b_cmd_exec(new ImportHomeWidgetsCommand, [], $imp);
    T::same(0, $rc, '--report 없음: 종료 코드 0');
    T::same(1, count($cmd->output->out->lines), '표준출력은 보고서 문서 하나');
    $text = $cmd->output->out->lines[0] ?? '';
    T::same(['report'], array_keys(json_decode($text, true) ?? []), '표준출력 = 보고서 문서');
    foreach (g7b_out_secrets() as $s) {
        T::same(false, str_contains($text, $s), '표준출력에 구성 원문 없음: '.$s);
    }
    T::same([], array_values(array_diff(scandir($dir), ['.', '..'])), '남은 파일 0');
    rmdir($dir);
    $GLOBALS['g7b_plugin_settings'] = [];
});

T::case('4-6 import-home-widgets --apply — 초안에 씀(백업 1, --result = 초안), 다시 주면 「변화 없음」(DB 그대로)', function (): void {
    $dir = g7b_out_dir();
    [$imp, $store] = g7b_cmd_setup();
    [$rc, $cmd] = g7b_cmd_exec(new ImportHomeWidgetsCommand, ['report' => $dir.'/r.json', 'result' => $dir.'/x.json', 'apply' => true], $imp);
    T::same(0, $rc, '종료 코드 0');
    $report = json_decode((string) file_get_contents($dir.'/r.json'), true)['report'];
    T::same(['초안에 씀', true, 'written'], [$report['apply'], $report['written'], $report['result_file']], '보고서: 씀·결과 파일 씀');
    T::same(1, g7b_import_backups(), '가져오기 전 백업 1');
    T::same(json_decode((string) file_get_contents($dir.'/x.json'), true), $store->find('home', PageStore::STATUS_DRAFT)['config'], '--result 파일 = 초안');
    T::same(['0600', '0600'], [g7b_perm($dir.'/r.json'), g7b_perm($dir.'/x.json')], '두 파일 0600');
    unlink($dir.'/r.json');
    unlink($dir.'/x.json');

    $tables = G7bDb::$tables;
    [$rc, $cmd] = g7b_cmd_exec(new ImportHomeWidgetsCommand, ['report' => $dir.'/r.json', 'apply' => true], $imp);
    T::same(0, $rc, '같은 구성 다시: 종료 코드 0');
    T::same('변화 없음', json_decode((string) file_get_contents($dir.'/r.json'), true)['report']['apply'] ?? null, '같은 구성 다시: 변화 없음');
    T::same($tables, G7bDb::$tables, '같은 구성 다시: DB 그대로(백업 0)');
    T::true(str_contains($cmd->output->err->lines[0] ?? '', '변화 없음 — 쓰지 않음'), '요약 줄 변화 없음');
    unlink($dir.'/r.json');
    rmdir($dir);
    $GLOBALS['g7b_plugin_settings'] = [];
});

T::case('4-6 import-home-widgets --allow-defaults — 저장 구성 없음: 없으면 거부(실패·DB 그대로), 주면 씀', function (): void {
    [$imp] = g7b_cmd_setup();
    $GLOBALS['g7b_plugin_settings'] = ['g7-home-widgets' => []];
    $before = G7bDb::$tables;
    [$rc, $cmd] = g7b_cmd_exec(new ImportHomeWidgetsCommand, ['apply' => true], $imp);
    T::same(ImportHomeWidgetsCommand::FAILURE, $rc, '거부 → 실패 종료');
    T::same($before, G7bDb::$tables, '거부 → DB 그대로');
    T::same('거부(기본 구성)', json_decode($cmd->output->out->lines[0] ?? '{}', true)['report']['apply'] ?? null, '보고서 거부');
    [$rc] = g7b_cmd_exec(new ImportHomeWidgetsCommand, ['apply' => true, 'allow-defaults' => true], $imp);
    T::same(0, $rc, '--allow-defaults → 종료 코드 0');
    T::same(1, g7b_import_backups(), '--allow-defaults → 백업 1·씀');
    $GLOBALS['g7b_plugin_settings'] = [];
});

T::case('4-6 page-publish — 초안 게시(판 1, 이력 0), 허용 밖 키 INVALID, 초안 없으면 실패·게시본 없음', function (): void {
    G7bDb::reset();
    [, $store, $inv] = g7b_importer();
    $editor = new PageEditor($store, new PageSanitizer(BlockRegistry::defaults()), $inv);
    [$rc, $cmd] = g7b_cmd_exec(new PagePublishCommand, ['page' => 'home'], $editor, g7b_cmd_access());
    T::same(PagePublishCommand::FAILURE, $rc, '초안 없음 → 실패');
    T::same(null, $store->find('home', PageStore::STATUS_PUBLISHED), '초안 없음 → 게시본 없음');
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    [$rc, $cmd] = g7b_cmd_exec(new PagePublishCommand, ['page' => 'home'], $editor, g7b_cmd_access());
    T::same(0, $rc, '게시 → 종료 코드 0');
    T::same(1, $store->find('home', PageStore::STATUS_PUBLISHED)['revision'] ?? null, '게시본 판 1');
    T::true(in_array('line: 발행함: 판 1', $cmd->g7bMessages, true), '안내 「발행함: 판 1」');
    T::true(in_array('published', $inv->calls, true), '게시 무효화');
    [$rc] = g7b_cmd_exec(new PagePublishCommand, ['page' => 'nope'], $editor, g7b_cmd_access());
    T::same(PagePublishCommand::INVALID, $rc, '허용 밖 페이지 키 → INVALID');
});

T::case('4-6 page-clear --published-only — 게시본만 지움(초안·이력 그대로), draft 와 함께·지정 없음은 INVALID(지움 0)', function (): void {
    G7bDb::reset();
    [, $store, $inv] = g7b_importer();
    $editor = new PageEditor($store, new PageSanitizer(BlockRegistry::defaults()), $inv);
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    g7b_cmd_exec(new PagePublishCommand, ['page' => 'home'], $editor, g7b_cmd_access());
    $store->publish('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $writer = new PageWriter($store, $inv);
    $tables = G7bDb::$tables;
    foreach (['draft 와 함께' => ['page' => 'home', 'published-only' => true, 'status' => 'draft'], '지정 없음' => ['page' => 'home']] as $why => $opts) {
        [$rc] = g7b_cmd_exec(new PageClearCommand, $opts, $writer, $store, g7b_cmd_access());
        T::same(PageClearCommand::INVALID, $rc, "{$why} → INVALID");
        T::same($tables, G7bDb::$tables, "{$why} → 지움 0");
    }
    $draft = $store->find('home', PageStore::STATUS_DRAFT);
    $history = $store->historyCount('home');
    [$rc, $cmd] = g7b_cmd_exec(new PageClearCommand, ['page' => 'home', 'published-only' => true], $writer, $store, g7b_cmd_access());
    T::same(0, $rc, '--published-only → 종료 코드 0');
    T::same(null, $store->find('home', PageStore::STATUS_PUBLISHED), '게시본 지움');
    T::same($draft, $store->find('home', PageStore::STATUS_DRAFT), '초안 그대로');
    T::same($history, $store->historyCount('home'), '이력 그대로');
    T::true(in_array('line: 지운 줄: 1 / 남은 이력: '.$history, $cmd->g7bMessages, true), '안내 「지운 줄: 1」');
});
