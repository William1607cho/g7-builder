<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\ClearTarget;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageWriter;

/**
 * Deletes the layout of one state only; the history stays.
 *
 *   php artisan g7-builder:page-clear --page=home --status=published|draft
 *   php artisan g7-builder:page-clear --page=home --published-only        (the published layout; draft and history stay)
 */
class PageClearCommand extends Command
{
    protected $signature = 'g7-builder:page-clear
        {--page=home : 페이지 키(home 또는 embed-<이름>)}
        {--status= : published 또는 draft (--published-only 가 없으면 반드시 지정)}
        {--published-only : 발행본만 지운다(초안·이력은 그대로, --status=published 와 같음)}';

    protected $description = '빌더 구성의 그 상태 한 줄을 지웁니다(이력은 남김).';

    public function handle(PageWriter $writer, PageStore $store, PageAccess $access): int
    {
        $page = (string) $this->option('page');
        $status = ClearTarget::status($this->option('status'), (bool) $this->option('published-only'));

        // home, or a template that exists (embed-<name>) — the template itself is deleted by page-delete
        if (! $access->known($page)) {
            $this->error('허용되지 않은 페이지 키이거나 없는 빌더 템플릿입니다: '.$page);

            return self::INVALID;
        }

        if ($status === null) {
            $this->error('--status 는 published 또는 draft 입니다(--published-only 와 draft 는 함께 쓸 수 없습니다).');

            return self::INVALID;
        }

        $deleted = $writer->clear($page, $status);

        $this->line('지운 줄: '.$deleted.' / 남은 이력: '.$store->historyCount($page));

        return self::SUCCESS;
    }
}
