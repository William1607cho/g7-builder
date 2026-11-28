<?php

use Plugins\G7\Builder\Console\Commands\ImportHomeWidgetsCommand;
use Plugins\G7\Builder\Import\ImportOutput;
use Plugins\G7\Builder\Store\PageStore;

/*
 * 1e-3 명령서 4-3(1e-2 검토 F5) — `import-home-widgets --apply` 는 초안에 쓰기 전에 실패할 수 있는 일(경로 검사·빈 파일 만들기·
 * 설정 읽기·보고서와 결과 인코딩)을 먼저 끝낸다. 그 단계가 실패하면 초안·이력을 바꾸지 않고 0 이 아닌 종료 코드.
 * 초안을 쓴 뒤 파일 쓰기가 실패하면 초안은 되돌리지 않고, 0 이 아닌 종료 코드와 「초안은 적용됨, 보고서 쓰기 실패」·적용 전 백업 이력 id 를 낸다.
 * 시험 자료는 ImportHomeWidgetsTest 의 가짜 구성뿐이다. 파일은 컨테이너 임시 폴더(tmpfs)에만 만든다.
 */

require_once dirname(__DIR__).'/stubs/ConsoleStubs.php';

/** 인코딩 확인 단계에서 실패하는 명령(시험용) */
final class G7bEncodeFailCommand extends ImportHomeWidgetsCommand
{
    protected function encodeCheck(array $report, array $config): void
    {
        throw new JsonException('시험: 인코딩 실패 SELECT `secret` FROM x');
    }
}

/** 파일 쓰기가 실패하는 명령(시험용) — 'report' 면 보고서만, 'result' 면 결과만 */
final class G7bWriteFailCommand extends ImportHomeWidgetsCommand
{
    public string $failOn = 'report';

    protected function writeFile($handle, string $text): bool
    {
        $isReport = str_starts_with($text, "{\n    \"report\"");
        if (($this->failOn === 'report') === $isReport) {
            return false;
        }

        return parent::writeFile($handle, $text);
    }
}

/** 초안(빈 구성)을 두고 home-widgets 저장 구성에 가짜 구성을 둔다 */
function g7b_cmd_setup(): array
{
    G7bDb::reset();
    [$imp, $store] = g7b_importer();
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $GLOBALS['g7b_plugin_settings'] = ['g7-home-widgets' => ['home_layout' => g7b_hw_fake()]];

    return [$imp, $store];
}

/** @return array{0: int, 1: string} 종료 코드, 모든 출력(메시지·표준출력·표준오류)을 한 덩이로 */
function g7b_cmd_run(ImportHomeWidgetsCommand $cmd, $imp, array $opts): array
{
    $cmd->g7bOptions = $opts;
    $rc = $cmd->handle($imp);

    return [$rc, implode("\n", array_merge($cmd->g7bMessages, $cmd->output->out->lines, $cmd->output->err->lines))];
}

T::case('4-3 쓰기 전 실패 ① 경로 — 상대경로·없는 폴더·같은 파일 → INVALID, 초안·이력 그대로, 파일 없음', function (): void {
    $dir = g7b_out_dir();
    foreach (['상대경로 --report' => ['report' => 'r.json', 'apply' => true], '없는 폴더 --result' => ['result' => $dir.'/no/x.json', 'apply' => true],
        '같은 파일' => ['report' => $dir.'/same.json', 'result' => $dir.'/same.json', 'apply' => true]] as $why => $opts) {
        [$imp] = g7b_cmd_setup();
        $before = G7bDb::$tables;
        [$rc] = g7b_cmd_run(new ImportHomeWidgetsCommand, $imp, $opts);
        T::same(ImportHomeWidgetsCommand::INVALID, $rc, "{$why}: INVALID");
        T::same($before, G7bDb::$tables, "{$why}: 초안·이력 그대로");
    }
    T::same([], array_values(array_diff(scandir($dir), ['.', '..'])), '만든 파일 0');
    rmdir($dir);
});

T::case('4-3 쓰기 전 실패 ② 인코딩 — 초안에 쓰기 전에 보고서·결과를 인코딩해 보고, 실패하면 쓰지 않음(종류 이름만)', function (): void {
    $dir = g7b_out_dir();
    [$imp] = g7b_cmd_setup();
    $before = G7bDb::$tables;
    [$rc, $all] = g7b_cmd_run(new G7bEncodeFailCommand, $imp, ['report' => $dir.'/r.json', 'result' => $dir.'/x.json', 'apply' => true]);
    T::same(ImportHomeWidgetsCommand::FAILURE, $rc, '실패 종료');
    T::same($before, G7bDb::$tables, '초안·이력 그대로(백업 0)');
    T::same([false, false], [file_exists($dir.'/r.json'), file_exists($dir.'/x.json')], '이번에 만든 두 파일 지움');
    T::true(str_contains($all, 'JsonException'), '예외 종류 이름은 냄');
    T::same(false, str_contains($all, 'SELECT') || str_contains($all, 'secret'), '예외 메시지는 내지 않음');
    rmdir($dir);
    $thrown = false;
    try {
        ImportOutput::reportJson(['x' => "\xff"]);
    } catch (JsonException) {
        $thrown = true;
    }
    T::true($thrown, '실제 인코딩 — 깨진 UTF-8 은 JsonException(조용히 빈 문서를 만들지 않음)');
});

T::case('4-3 쓰기 전 실패 ③ 설정 읽기 — plugin_settings() 예외 → 초안·이력 그대로, 파일 지움, 종류 이름만', function (): void {
    $dir = g7b_out_dir();
    [$imp] = g7b_cmd_setup();
    $GLOBALS['g7b_plugin_settings'] = ['g7-home-widgets' => static function (): never {
        throw new RuntimeException('시험: 설정 읽기 실패 SELECT `secret`');
    }];
    $before = G7bDb::$tables;
    [$rc, $all] = g7b_cmd_run(new ImportHomeWidgetsCommand, $imp, ['report' => $dir.'/r.json', 'apply' => true]);
    T::same(ImportHomeWidgetsCommand::FAILURE, $rc, '실패 종료');
    T::same($before, G7bDb::$tables, '초안·이력 그대로');
    T::same(false, file_exists($dir.'/r.json'), '이번에 만든 파일 지움');
    T::true(str_contains($all, 'RuntimeException'), '예외 종류 이름은 냄');
    T::same(false, str_contains($all, 'SELECT'), '예외 메시지는 내지 않음');
    rmdir($dir);
    $GLOBALS['g7b_plugin_settings'] = [];
});

T::case('4-3 쓴 뒤 실패 — 보고서·결과 파일 쓰기 실패 → 초안은 적용됨, 종료 코드 0 아님, 안내 문구·백업 이력 id, 원문 없음', function (): void {
    foreach (['보고서' => 'report', '결과' => 'result'] as $why => $failOn) {
        $dir = g7b_out_dir();
        [$imp, $store] = g7b_cmd_setup();
        $cmd = new G7bWriteFailCommand;
        $cmd->failOn = $failOn;
        [$rc, $all] = g7b_cmd_run($cmd, $imp, ['report' => $dir.'/r.json', 'result' => $dir.'/x.json', 'apply' => true]);
        $backupId = $store->latestBackupId('home', PageStore::KIND_IMPORT_BACKUP);
        T::same(ImportHomeWidgetsCommand::FAILURE, $rc, "{$why} 쓰기 실패: 종료 코드 0 아님");
        T::true($backupId !== null, "{$why} 쓰기 실패: 적용 전 백업이 있음");
        T::same(false, $store->find('home', PageStore::STATUS_DRAFT)['config']['sections'] === [], "{$why} 쓰기 실패: 초안은 적용됨(되돌리지 않음)");
        T::true(str_contains($all, '초안은 적용됨, 보고서 쓰기 실패'), "{$why} 쓰기 실패: 안내 문구");
        T::true(str_contains($all, '이력 id '.$backupId), "{$why} 쓰기 실패: 적용 전 백업 이력 id");
        foreach (g7b_out_secrets() as $s) {
            T::same(false, str_contains($all, $s), "{$why} 쓰기 실패: 출력에 구성 원문 없음 ".$s);
        }
        foreach (['r.json', 'x.json'] as $f) {
            if (file_exists($dir.'/'.$f)) {
                unlink($dir.'/'.$f);
            }
        }
        rmdir($dir);
    }
    $GLOBALS['g7b_plugin_settings'] = [];
});

T::case('4-3 쓰지 않은 실행(--apply 없음)의 파일 쓰기 실패 → 실패 종료·「결과: 쓰지 않음」·DB 변화 0, 쓰다 만 파일 지움', function (): void {
    $dir = g7b_out_dir();
    [$imp] = g7b_cmd_setup();
    $before = G7bDb::$tables;
    $cmd = new G7bWriteFailCommand;
    [$rc, $all] = g7b_cmd_run($cmd, $imp, ['report' => $dir.'/r.json']);
    T::same(ImportHomeWidgetsCommand::FAILURE, $rc, '실패 종료');
    T::same($before, G7bDb::$tables, 'DB 변화 0');
    T::true(str_contains($all, '결과: 쓰지 않음'), '안내 문구');
    T::same(false, file_exists($dir.'/r.json'), '쓰다 만 보고서 지움');
    rmdir($dir);
    $GLOBALS['g7b_plugin_settings'] = [];
});
