<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageEditor;

/**
 * Publishes the saved draft with the same service as the admin "publish" button ({@see PageEditor::publish()}): the
 * draft is cleaned again (nothing is published if that fails), the previous published layout goes to history and the
 * caches are cleared. No web route.
 *
 *   php artisan g7-builder:page-publish --page=home
 *   php artisan g7-builder:page-publish --page=embed-<name>     (existing templates only)
 */
class PagePublishCommand extends Command
{
    protected $signature = 'g7-builder:page-publish
        {--page=home : 페이지 키(home 또는 embed-<이름>)}';

    protected $description = '빌더 초안을 발행합니다(관리자 발행과 같은 서비스).';

    public function handle(PageEditor $editor, PageAccess $access): int
    {
        $page = (string) $this->option('page');

        if (! $access->known($page)) {
            $this->error('허용되지 않은 페이지 키이거나 없는 빌더 템플릿입니다: '.$page);

            return self::INVALID;
        }

        $result = $editor->publish($page, null);

        if (! $result['ok']) {
            $this->error('발행하지 않았습니다: '.(string) $result['error']);

            return self::FAILURE;
        }

        $this->line('발행함: 판 '.$result['revision']);

        return self::SUCCESS;
    }
}
