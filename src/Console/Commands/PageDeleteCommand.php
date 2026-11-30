<?php

namespace Plugins\G7\Builder\Console\Commands;

use Illuminate\Console\Command;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\BundleDeleter;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\SafeLog;
use Throwable;

/**
 * 블록 묶음을 지운다 — 그 묶음의 기록·초안·게시본·이력. 관리자 「지우기」와 같은 서비스({@see BundleDeleter}).
 *
 *   php artisan g7-builder:page-delete --page=embed-<이름>            (보고만 — 쓰기 0)
 *   php artisan g7-builder:page-delete --page=embed-<이름> --apply    (지움)
 *
 * 묶음 키만 받는다(홈은 거부). 출력에는 건수만 적고 구성 내용·예외 메시지는 적지 않는다.
 */
class PageDeleteCommand extends Command
{
    protected $signature = 'g7-builder:page-delete
        {--page= : 빌더 템플릿 키(embed-<이름>)}
        {--apply : 실제로 지운다(없으면 보고만)}';

    protected $description = '빌더 템플릿을 지웁니다(기본은 보고만, --apply 일 때 지움).';

    public function handle(BundleStore $bundles, PageStore $store, BundleDeleter $deleter): int
    {
        $page = (string) $this->option('page');

        if (! PageKeys::isEmbed($page)) {
            $this->error('지울 수 있는 것은 빌더 템플릿 키(embed-<이름>)뿐입니다. 홈은 지울 수 없습니다: '.$page);

            return self::INVALID;
        }

        if (! $bundles->exists($page)) {
            $this->error('빌더 템플릿이 없습니다: '.$page);

            return self::FAILURE;
        }

        $draft = $store->find($page, PageStore::STATUS_DRAFT) !== null ? 1 : 0;
        $published = $store->find($page, PageStore::STATUS_PUBLISHED) !== null ? 1 : 0;
        $this->line('지울 것: 빌더 템플릿 '.$page.' / 초안 '.$draft.' / 발행본 '.$published.' / 이력 '.$store->historyCount($page));

        if (! (bool) $this->option('apply')) {
            $this->line('결과: 쓰지 않음(--apply 를 주면 지웁니다)');

            return self::SUCCESS;
        }

        try {
            $deleted = $deleter->delete($page);
        } catch (Throwable $e) {
            SafeLog::error('page delete failed', $e);
            $this->error('지우지 못했습니다(예외 '.SafeLog::shortName($e).').');

            return self::FAILURE;
        }

        if ($deleted === null) {
            $this->error('빌더 템플릿이 없습니다: '.$page);

            return self::FAILURE;
        }

        $this->line('결과: 지움 — 줄 '.$deleted['pages'].' / 이력 '.$deleted['history']);

        return self::SUCCESS;
    }
}
