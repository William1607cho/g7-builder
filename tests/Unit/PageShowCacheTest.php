<?php

use Illuminate\Support\Facades\DB;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Listeners\BlockDataGenerationListener;
use Plugins\G7\Builder\Listeners\PageShowCacheListener;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\BundleDeleter;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\Support\PageShowCache;
use Plugins\G7\Builder\Support\PageWriter;
use Plugins\G7\Builder\View\PageCache;

/*
 * 2b 5-4(C4) — 일반 페이지(page/show) 봇 캐시 비우기: 이벤트마다 1회, 커밋 전 0회, 실패해도 저장 유지.
 * 기록 대역은 EmbedPublicTest 의 G7bSeoRecorder(파일 이름 순서상 먼저 읽힌다).
 */

/** 실패하는 무효화 대역 */
final class G7bSeoThrower
{
    public int $tries = 0;

    public function invalidateByLayout(string $layout): int
    {
        $this->tries++;

        throw new RuntimeException('가짜 캐시 실패');
    }
}

function g7b_seo_rec(object $rec): void
{
    $GLOBALS['g7b_app']['App\\Seo\\Contracts\\SeoCacheManagerInterface'] = $rec;
}

function g7b_seo_done(): void
{
    unset($GLOBALS['g7b_app']['App\\Seo\\Contracts\\SeoCacheManagerInterface']);
    DB::$afterCommit = [];
}

T::case('2b 5-4 비우기는 커밋 뒤 — 트랜잭션 안에서는 0회, 커밋 뒤 1회, 되돌리면 0회', function (): void {
    $rec = new G7bSeoRecorder;
    g7b_seo_rec($rec);
    DB::transaction(function () use ($rec): void {
        PageShowCache::invalidate();
        T::same([], $rec->calls, '커밋 전 0회');
    });
    T::same(['page/show'], $rec->calls, '커밋 뒤 1회');
    $rec->calls = [];
    try {
        DB::transaction(function (): void {
            PageShowCache::invalidate();

            throw new RuntimeException('되돌림');
        });
    } catch (RuntimeException) {
    }
    T::same([], $rec->calls, '되돌린 트랜잭션 — 0회');
    PageShowCache::invalidate();
    T::same(['page/show'], $rec->calls, '트랜잭션 밖 — 바로 1회');
    g7b_seo_done();
});

T::case('2b 5-4 묶음 게시·게시본 지우기·묶음 지우기 — page/show 1회씩, 홈 게시는 홈만', function (): void {
    [, $editor, $bundles] = g7b_embed_env();
    $rec = new G7bSeoRecorder;
    g7b_seo_rec($rec);
    $bundles->create('embed-a', 'A', 1);
    $editor->saveDraft('embed-a', g7b_embed_doc('a'), 1);
    T::same([], $rec->calls, '초안 저장 — 0회');
    $editor->publish('embed-a', 1);
    T::same(['page/show'], $rec->calls, '게시(관리자·page-publish 같은 서비스) — 1회');
    $rec->calls = [];
    $writer = new PageWriter(new PageStore, new PageInvalidator(new PageCache));
    $writer->import('embed-a', g7b_embed_doc('b'), true, 1);
    T::same(['page/show'], $rec->calls, 'page-import --publish — 1회(커밋 뒤)');
    $rec->calls = [];
    $writer->clear('embed-a', PageStore::STATUS_PUBLISHED);
    T::same(['page/show'], $rec->calls, 'page-clear --published-only — 1회');
    $rec->calls = [];
    $writer->clear('embed-a', PageStore::STATUS_DRAFT);
    T::same([], $rec->calls, '초안 지우기 — 0회');
    (new BundleDeleter($bundles, new PageCache, new BlockDataCache))->delete('embed-a');
    T::same(['page/show'], $rec->calls, '묶음 지우기(관리자·page-delete --apply) — 1회');
    $rec->calls = [];
    $editor->saveDraft('home', g7b_embed_doc('h'), 1);
    $editor->publish('home', 1);
    T::same(['home'], $rec->calls, '홈 게시 — 홈만(2a 그대로)');
    g7b_seo_done();
});

T::case('2b 5-4 비우기 실패 — 게시는 그대로 성공, 경고 로그(메시지 없음)', function (): void {
    [, $editor, $bundles] = g7b_embed_env();
    $thrower = new G7bSeoThrower;
    g7b_seo_rec($thrower);
    $bundles->create('embed-f', 'F', 1);
    $editor->saveDraft('embed-f', g7b_embed_doc('f'), 1);
    $before = count(\Illuminate\Support\Facades\Log::$records ?? []);
    $result = $editor->publish('embed-f', 1);
    T::same(1, $thrower->tries, '비우기 시도 1회');
    T::same(1, (int) ($result['revision'] ?? 0), '게시 성공(판 1)');
    T::true((new PageStore)->find('embed-f', PageStore::STATUS_PUBLISHED) !== null, '게시본 저장 유지');
    $logs = array_slice(\Illuminate\Support\Facades\Log::$records ?? [], $before);
    T::true(str_contains((string) json_encode($logs, JSON_UNESCAPED_UNICODE), 'page show cache invalidation failed'), '경고 사유 키');
    T::true(! str_contains((string) json_encode($logs, JSON_UNESCAPED_UNICODE), '가짜 캐시 실패'), '예외 메시지는 남기지 않음');
    g7b_seo_done();
});

T::case('2b 5-4 일반 페이지 이벤트 — 만들기·수정·지우기·공개 전환·버전 복원, 동기, 1회씩', function (): void {
    $hooks = PageShowCacheListener::getSubscribedHooks();
    T::same(['sirsoft-page.page.after_create', 'sirsoft-page.page.after_update', 'sirsoft-page.page.after_delete', 'sirsoft-page.page.after_publish', 'sirsoft-page.page.after_restore'], array_keys($hooks), '구독 훅(복원 포함)');
    T::same([true], array_values(array_unique(array_column($hooks, 'sync'))), '모두 동기');
    $rec = new G7bSeoRecorder;
    g7b_seo_rec($rec);
    $listener = new PageShowCacheListener;
    foreach (array_keys($hooks) as $i => $hook) {
        $listener->{$hooks[$hook]['method']}(new stdClass, ['x' => 1]);
        T::same($i + 1, count($rec->calls), $hook.' — 1회');
    }
    $rec->calls = [];
    DB::transaction(static fn () => $listener->onPageChanged(new stdClass));
    T::same(['page/show'], $rec->calls, '페이지 모듈 트랜잭션 안에서 불려도 커밋 뒤 1회');
    T::true(str_contains((string) file_get_contents(dirname(__DIR__, 2).'/plugin.php'), "'Plugins\\\\G7\\\\Builder\\\\Listeners\\\\PageShowCacheListener'"), 'plugin.php 리스너 등록');
    g7b_seo_done();
});

T::case('2b 5-4 글 변경(설계 D-12) — 묶음이 있을 때만 page/show 도, 웹진 켜기·끄기도', function (): void {
    [, , $bundles] = g7b_embed_env();
    $rec = new G7bSeoRecorder;
    g7b_seo_rec($rec);
    $GLOBALS['g7b_app'][BundleStore::class] = $bundles;
    $GLOBALS['g7b_app'][BlockDataCache::class] = new BlockDataCache;
    $listener = new BlockDataGenerationListener;
    $listener->onBoardDataChanged();
    T::same([], $rec->calls, '묶음 없음 — 0회');
    $bundles->create('embed-g', 'G', 1);
    $listener->onBoardDataChanged();
    T::same(['page/show'], $rec->calls, '묶음 있음 — 1회');
    $rec->calls = [];
    $listener->onPluginToggled('g7-webzine-addon');
    T::same(['home', 'page/show'], $rec->calls, '웹진 켜기·끄기 — 홈 + 일반 페이지');
    unset($GLOBALS['g7b_app'][BundleStore::class], $GLOBALS['g7b_app'][BlockDataCache::class]);
    g7b_seo_done();
});

T::case('2b 5-4 빌더 켜기·끄기(설계 D-15 D) — plugin.php 가 커밋 뒤 page/show 를 비움(원문 대조)', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/plugin.php');
    T::same(2, substr_count($src, 'self::forgetPageShowCache();'), 'activate·deactivate 두 곳');
    T::true(str_contains($src, "DB::afterCommit(") && str_contains($src, "->invalidateByLayout('page/show')"), '커밋 뒤 page/show');
    T::true(! str_contains($src, 'PageShowCache::'), '이번 판 새 클래스는 부르지 않음(업데이트 1회차 옛 클래스 주의)');
});
