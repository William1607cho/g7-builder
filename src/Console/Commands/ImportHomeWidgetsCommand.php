<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Import\HomeWidgetsImporter;
use Plugins\G7\Builder\Import\ImportOutput;

/**
 * home-widgets 홈 섹션 설정을 빌더 구성으로 가져온다(1e, 명령서 4-2). 웹 라우트 없음.
 *
 *   php artisan g7-builder:import-home-widgets [--from-file=<절대경로>] [--report=<절대경로>] [--result=<절대경로>] [--apply]
 *
 * - 입력: 기본은 설치된 home-widgets 의 저장 구성 — 코어 공개 헬퍼 `plugin_settings('g7-home-widgets')` 의 `home_layout`
 *   (home-widgets 클래스·서비스를 부르지 않는다). `--from-file` 이면 그 JSON(1MB·깊이 32 상한).
 * - 기본은 쓰기 0: **보고서만** `--report` 파일 또는 표준출력에 낸다(1e-2 — 구성 원문 없음, {@see ImportOutput}).
 *   변환 결과(정제된 구성)는 `--result` 파일에만 쓴다. 두 파일 모두 있는 폴더 안의 새 파일, 처음부터 0600.
 *   파일은 가져오기 전에 만들어 두고(못 만들면 아무것도 하지 않음), 실패하면 이번에 만든 파일을 지운다.
 * - `--apply`: 페이지 `home` 의 초안에만 쓴다(쓰기 전 「가져오기 전 백업」, 백업 실패면 쓰지 않음). 게시하지 않는다.
 * - 가져오기 중 예외는 종류 이름만 알린다(메시지에 SQL 값 등 구성 원문이 섞일 수 있어 내지 않는다).
 */
class ImportHomeWidgetsCommand extends Command
{
    /** home-widgets 플러그인 식별자(설정 읽기용 문자열 — 그 플러그인 코드는 부르지 않는다) */
    public const HOME_WIDGETS = 'g7-home-widgets';

    protected $signature = 'g7-builder:import-home-widgets
        {--from-file= : home_layout JSON 파일 절대경로(없으면 설치된 home-widgets 저장 구성)}
        {--report= : 보고서를 쓸 새 파일 절대경로(없으면 표준출력). 구성 원문은 싣지 않는다}
        {--result= : 변환 결과(정제된 구성)를 쓸 새 파일 절대경로(주지 않으면 결과를 어디에도 내지 않는다)}
        {--apply : 페이지 home 의 초안에 쓴다(발행하지 않음). 지금 초안과 같으면 건너뛴다}
        {--allow-defaults : 저장 구성이 없거나 형식이 틀려 기본 구성이 되었어도 --apply 를 받는다(일부러 넣을 때만)}';

    protected $description = 'home-widgets 홈 섹션 설정을 빌더 구성으로 가져옵니다(기본은 쓰기 없음, --apply 는 초안만).';

    public function handle(HomeWidgetsImporter $importer): int
    {
        $reportPath = self::pathOption($this->option('report'));
        $resultPath = self::pathOption($this->option('result'));
        if (! $this->pathsAccepted($reportPath, $resultPath)) {
            return self::INVALID;
        }

        // 1e-3(4-3): 초안에 쓰기 전에 실패할 수 있는 일을 먼저 끝낸다 — 빈 파일 만들기(0600) → 설정 읽기 → (쓰기 직전) 보고서·결과 인코딩.
        $reportFh = $reportPath === null ? null : ImportOutput::create($reportPath);
        $resultFh = $resultPath === null ? null : ImportOutput::create($resultPath);
        if ($reportFh === false || $resultFh === false) {
            $this->discardFiles($reportPath, $reportFh, $resultPath, $resultFh);
            $this->error('--report 또는 --result 파일을 만들지 못했습니다. 결과: 쓰지 않음');

            return self::FAILURE;
        }

        try {
            $input = $this->readInput();
            if ($input === null) {
                $this->discardFiles($reportPath, $reportFh, $resultPath, $resultFh);

                return self::FAILURE;
            }
            [$raw, $source] = $input;
            $boards = $this->activeBoards();
            $out = $importer->run($raw, $source, $boards === null ? null : array_column($boards, 'id'), (bool) $this->option('apply'), null,
                (bool) $this->option('allow-defaults'), ImportOutput::idBySlug($boards ?? []), fn (array $report, array $config) => $this->encodeCheck($report, $config));
        } catch (\Throwable $e) {
            $this->discardFiles($reportPath, $reportFh, $resultPath, $resultFh);
            $this->error('가져오기 중 오류(종류: '.get_class($e).'). 내용은 구성 원문이 섞일 수 있어 내지 않습니다. 결과: 쓰지 않음');

            return self::FAILURE;
        }

        return $this->finish($out, $reportPath, $reportFh, $resultPath, $resultFh);
    }

    /**
     * 가져오기 뒤 — 결과·보고서를 쓰고 요약 줄을 낸다. 초안을 쓴 뒤 파일 쓰기가 실패하면 초안은 되돌리지 않고(1e-3, 4-3)
     * 「초안은 적용됨, 보고서 쓰기 실패」와 적용 전 백업 이력 id 를 내고 실패 종료. 구성 원문은 내지 않는다.
     *
     * @param  array{ok: bool, report: array<string, mixed>, result: array<string, mixed>|null}  $out
     * @param  resource|null  $reportFh
     * @param  resource|null  $resultFh
     */
    private function finish(array $out, ?string $reportPath, $reportFh, ?string $resultPath, $resultFh): int
    {
        $out['report']['result_file'] = $this->emitResult($out, $resultPath, $resultFh);
        try {
            $json = ImportOutput::reportJson($out['report']);
            $reportOk = $reportFh === null || $this->writeFile($reportFh, $json);
        } catch (\Throwable) {
            $json = null;
            $reportOk = false;
        }
        if (! $reportOk || $out['report']['result_file'] === 'write_failed') {
            if (! $reportOk && $reportPath !== null) {
                ImportOutput::discard($reportFh, $reportPath);
            }
            $this->error(self::fileFailure($out['report']));

            return self::FAILURE;
        }
        if ($reportFh === null) {
            $this->output->writeln((string) $json, \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
        }

        // 요약은 표준오류로(표준출력은 JSON 하나만) — 이름·건수만
        $this->output->getErrorStyle()->writeln(ImportOutput::summary($out['report']));

        return $out['ok'] ? self::SUCCESS : self::FAILURE;
    }

    /** 파일 쓰기 실패 안내 — 초안을 썼으면 적용 전 백업 이력 id 까지(이름·숫자만) */
    private static function fileFailure(array $report): string
    {
        if (($report['written'] ?? false) !== true) {
            return '--report 또는 --result 파일에 쓰지 못했습니다. 결과: 쓰지 않음';
        }
        $backup = is_int($report['backup_id'] ?? null)
            ? '이력 id '.$report['backup_id'].'(php artisan g7-builder:page-export --history='.$report['backup_id'].' 로 확인)'
            : '없음(가져오기 전 초안·발행본 없음)';

        return '초안은 적용됨, 보고서 쓰기 실패 — 적용 전 백업: '.$backup.'. 되돌리려면 그 백업을 초안으로 가져온다.';
    }

    /** 쓰기 직전 확인 — 보고서·결과 인코딩(실패하면 JsonException, 초안을 쓰지 않음). 시험에서 바꾼다. */
    protected function encodeCheck(array $report, array $config): void
    {
        ImportOutput::reportJson($report);
        ImportOutput::resultJson($config);
    }

    /**
     * 열린 파일에 쓰고 닫는다. 시험에서 바꾼다(디스크 가득 등 쓰기 실패).
     *
     * @param  resource  $handle
     */
    protected function writeFile($handle, string $text): bool
    {
        return ImportOutput::write($handle, $text);
    }

    /** `--report`·`--result` — 있는 폴더 안의 새 파일 절대경로, 서로 다른 파일 */
    private function pathsAccepted(?string $reportPath, ?string $resultPath): bool
    {
        foreach (['--report' => $reportPath, '--result' => $resultPath] as $name => $path) {
            if ($path !== null && ! ImportOutput::acceptablePath($path)) {
                $this->error($name.' 는 있는 폴더 안의 새 파일 절대경로여야 합니다.');

                return false;
            }
        }
        if ($reportPath !== null && $reportPath === $resultPath) {
            $this->error('--report 와 --result 는 다른 파일이어야 합니다.');

            return false;
        }

        return true;
    }

    /**
     * 입력 원값과 원천 이름 — `--from-file` 이면 그 파일(읽지 못하면 null), 아니면 저장 구성.
     *
     * @return array{0: mixed, 1: string}|null
     */
    private function readInput(): ?array
    {
        $file = $this->option('from-file');
        if (is_string($file) && $file !== '') {
            $read = HomeWidgetsImporter::readFile($file);
            if (! $read['ok']) {
                $this->error((string) $read['error']);
                $this->line('결과: 쓰지 않음');

                return null;
            }

            return [$read['raw'], 'file'];
        }

        $all = function_exists('plugin_settings') ? plugin_settings(self::HOME_WIDGETS) : [];

        return [is_array($all) ? ($all['home_layout'] ?? null) : null, 'stored'];
    }

    /**
     * 변환 결과를 `--result` 파일에만 쓴다. 실패했거나 쓰지 못하면 이번에 만든 그 파일을 지운다.
     *
     * @param  array{ok: bool, result: array<string, mixed>|null}  $out
     * @param  resource|null  $resultFh
     * @return string 보고서 `result_file` 값(1e-3: 쓰기·인코딩이 실패하면 `write_failed`)
     */
    private function emitResult(array $out, ?string $resultPath, $resultFh): string
    {
        if ($resultPath === null || $resultFh === null) {
            return 'not_requested';
        }

        $state = 'not_written';
        if ($out['ok'] && is_array($out['result'])) {
            try {
                $state = $this->writeFile($resultFh, ImportOutput::resultJson($out['result'])) ? 'written' : 'write_failed';
            } catch (\Throwable) {
                $state = 'write_failed';
            }
        }
        if ($state !== 'written') {
            ImportOutput::discard($resultFh, $resultPath);
        }

        return $state;
    }

    /** 경로 선택 칸 — 주지 않았거나 빈 값이면 null */
    private static function pathOption(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * 실패 경로 — 이번 실행이 만든 파일만 지운다.
     *
     * @param  resource|false|null  $reportFh
     * @param  resource|false|null  $resultFh
     */
    private function discardFiles(?string $reportPath, $reportFh, ?string $resultPath, $resultFh): void
    {
        if ($reportPath !== null && is_resource($reportFh)) {
            ImportOutput::discard($reportFh, $reportPath);
        }
        if ($resultPath !== null && is_resource($resultFh)) {
            ImportOutput::discard($resultFh, $resultPath);
        }
    }

    /**
     * 활성 게시판 id·slug(없는 게시판 참조 세기, 1e-2 `--apply` 의 slug 표식 풀기). 게시판 모듈이 없거나 실패하면 null.
     * artisan 에는 호출자가 없어 프리셋 적용(관리자 열람 게시판) 대신 활성 게시판 전체로 푼다(DECISIONS D-13).
     *
     * @return list<array{id: int, slug: string}>|null
     */
    private function activeBoards(): ?array
    {
        try {
            $boards = [];
            foreach (app(\Modules\Sirsoft\Board\Services\BoardService::class)->getActiveBoards('display_order', 'asc') as $board) {
                $boards[] = ['id' => (int) $board->id, 'slug' => (string) $board->slug];
            }

            return $boards;
        } catch (\Throwable) {
            return null;
        }
    }
}
