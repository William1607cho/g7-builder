<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageEditor;

/**
 * 저장된 초안을 게시한다(1e 리허설 보조, 명령서 4-2). 관리자 「게시」와 같은 서비스({@see PageEditor::publish()})를 쓴다 —
 * 초안을 다시 정제하고(실패하면 게시하지 않음), 그 전 게시본은 이력으로, 캐시는 무효화한다. 웹 라우트 없음.
 *
 *   php artisan g7-builder:page-publish --page=home
 *   php artisan g7-builder:page-publish --page=embed-<이름>     (2a: 있는 묶음만)
 */
class PagePublishCommand extends Command
{
    protected $signature = 'g7-builder:page-publish
        {--page=home : 페이지 키(home 또는 embed-<이름>)}';

    protected $description = '빌더 초안을 게시합니다(관리자 게시와 같은 서비스).';

    public function handle(PageEditor $editor, PageAccess $access): int
    {
        $page = (string) $this->option('page');

        if (! $access->known($page)) {
            $this->error('허용되지 않은 페이지 키이거나 없는 묶음입니다: '.$page);

            return self::INVALID;
        }

        $result = $editor->publish($page, null);

        if (! $result['ok']) {
            $this->error('게시하지 않았습니다: '.(string) $result['error']);

            return self::FAILURE;
        }

        $this->line('게시함: 판 '.$result['revision']);

        return self::SUCCESS;
    }
}
