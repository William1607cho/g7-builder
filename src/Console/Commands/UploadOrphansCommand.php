<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Store\RefUsage;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\Support\UploadOrphans;
use Throwable;

/**
 * Leftover uploaded files in the plugin's own storage area ({@see UploadOrphans}).
 *
 *   php artisan g7-builder:upload-orphans            (report only — nothing is written)
 *   php artisan g7-builder:upload-orphans --apply    (takes away kinds 1–3; kind 4 stays a report)
 *
 * Prints file names of images and icons and counts only; index entries are counted, never named (their names start
 * with a content hash). Layout contents and exception messages are not printed.
 */
class UploadOrphansCommand extends Command
{
    protected $signature = 'g7-builder:upload-orphans
        {--apply : ①~③을 지운다(없으면 보고만)}';

    protected $description = '빌더가 올린 파일 중 남은 파일을 찾습니다(기본은 보고만, --apply 일 때 ①~③을 지움).';

    /** Words for where a file is still named ({@see RefUsage}) */
    private const USAGE = [RefUsage::CURRENT => '발행본·초안·프리셋', RefUsage::HISTORY => '이력'];

    public function handle(UploadOrphans $orphans): int
    {
        try {
            $scan = $orphans->scan();
        } catch (Throwable $e) {
            SafeLog::error('upload orphans scan failed', $e);
            $this->error('찾지 못했습니다(예외 '.SafeLog::shortName($e).').');

            return self::FAILURE;
        }

        foreach ([[UploadOrphans::NO_BASE, '① 1280 사본 없이 남은 사본'],[UploadOrphans::OLD_NAME, '② 옛 이름 꼴 이미지']] as [$kind, $label]) {
            $files = array_sum(array_map(static fn (array $g): int => count($g['files']), $scan[$kind]));
            $this->line($label.': 이미지 '.count($scan[$kind]).' / 파일 '.$files);
            foreach ($scan[$kind] as $g) {
                $this->line('  '.$g['base'].' — 파일 '.count($g['files']).($g['usage'] === RefUsage::UNUSED ? '' : ' ('.(self::USAGE[$g['usage']] ?? '구성').'에서 씀 — 지우지 않음)'));
            }
        }
        $this->line('③ 옛 꼴 색인 줄: '.count($scan[UploadOrphans::OLD_INDEX]).'(이름은 내용 해시로 시작해 적지 않음)');
        $this->line('④ 어느 구성에서도 쓰지 않는 올린 이미지: '.count($scan['unused_images']).' / 아이콘: '.count($scan['unused_icons']).' — 보고만, 지우려면 관리자 「올린 파일」 화면에서');
        foreach ($scan['unused_images'] as $base) {
            $this->line('  이미지 '.$base);
        }
        foreach ($scan['unused_icons'] as $name) {
            $this->line('  아이콘 '.$name);
        }
        if ($scan['unknown'] > 0) {
            $this->line('알 수 없는 꼴의 파일(그대로 둠): '.$scan['unknown']);
        }

        if (! (bool) $this->option('apply')) {
            $this->line('결과: 쓰지 않음(--apply 를 주면 ①~③을 지웁니다)');

            return self::SUCCESS;
        }

        $done = $orphans->apply($scan);
        $this->line('결과: 지운 파일 '.$done['deleted'].' / 지우지 못한 파일 '.$done['failed'].' / 건너뛴 이미지·파일 '.$done['skipped']);

        return $done['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
