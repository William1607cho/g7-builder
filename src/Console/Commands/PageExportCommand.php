<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageAccess;

/**
 * 저장된 구성을 JSON 으로 표준출력에 낸다(개발·이전용).
 *
 *   php artisan g7-builder:page-export --page=home --status=published|draft
 *   php artisan g7-builder:page-export --page=home --history=list|last-backup|<이력 id>     (1d-2, 선택 인자)
 *
 * 저장된 것은 넣을 때 정제한 결과다. 줄이 없으면 오류로 끝난다(표준출력에는 아무것도 내지 않는다).
 * `--history=list` 는 이력 목록(id·종류·판·프리셋·시각 — 구성 본문 없음), `last-backup` 은 가장 최근 「프리셋 적용 전 백업」의 구성,
 * `last-import-backup`(1e) 은 가장 최근 「가져오기 전 백업」의 구성.
 */
class PageExportCommand extends Command
{
    protected $signature = 'g7-builder:page-export
        {--page=home : 페이지 키(home 또는 embed-<이름>)}
        {--status=published : published 또는 draft}
        {--history= : list, last-backup, last-import-backup 또는 이력 id(주면 --status 는 쓰지 않는다)}';

    protected $description = '빌더 구성을 JSON 으로 표준출력에 냅니다.';

    public function handle(PageStore $store, PageAccess $access): int
    {
        $page = (string) $this->option('page');
        $status = (string) $this->option('status');
        $history = $this->option('history');

        // 2a: 홈 또는 있는 묶음(embed-<이름>)
        if (! $access->known($page)) {
            $this->error('허용되지 않은 페이지 키이거나 없는 묶음입니다: '.$page);

            return self::INVALID;
        }

        if (is_string($history) && $history !== '') {
            return $this->history($store, $page, $history);
        }

        if ($status !== PageStore::STATUS_PUBLISHED && $status !== PageStore::STATUS_DRAFT) {
            $this->error('--status 는 published 또는 draft 입니다.');

            return self::INVALID;
        }

        $row = $store->find($page, $status);

        if ($row === null) {
            $this->error('저장된 구성이 없습니다: '.$page.' / '.$status);

            return self::FAILURE;
        }

        $this->emit($row['config']);

        return self::SUCCESS;
    }

    private function history(PageStore $store, string $page, string $which): int
    {
        if ($which === 'list') {
            $this->emit($store->historyList($page));

            return self::SUCCESS;
        }

        $named = ['last-backup' => PageStore::KIND_PRESET_BACKUP, 'last-import-backup' => PageStore::KIND_IMPORT_BACKUP];
        $id = isset($named[$which]) ? $store->latestBackupId($page, $named[$which]) : (preg_match('/^[1-9]\d{0,18}$/', $which) === 1 ? (int) $which : null);

        if ($id === null && ! isset($named[$which])) {
            $this->error('--history 는 list, last-backup, last-import-backup 또는 이력 id 입니다.');

            return self::INVALID;
        }

        $row = $id === null ? null : $store->historyFind($page, $id);

        if ($row === null) {
            $this->error('이력을 찾을 수 없습니다.');

            return self::FAILURE;
        }

        $this->emit($row['config']);

        return self::SUCCESS;
    }

    private function emit(mixed $value): void
    {
        $this->output->writeln(
            json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
            \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW,
        );
    }
}
