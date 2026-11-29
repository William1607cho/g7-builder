<?php

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\BundleDeleter;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\Support\PageWriter;
use Plugins\G7\Builder\View\PageCache;

/*
 * 게시 판 번호 — 같은 (페이지 키, 판 번호)가 다른 게시 내용을 가리키지 않는다.
 *
 * 판 번호는 블록 데이터 캐시 범위(`<키>:<판>:…`)와 화면 데이터 키(`gbuilder:page:<키>:rev:<판>`)에 들어간다.
 * 게시본을 지운 뒤 다시 게시해도 지운 판의 다음 번호부터 쓴다(홈·묶음 모두). 지우기 없는 일반 게시 흐름은 전과 같다.
 * 묶음을 지우고 같은 이름으로 다시 만드는 경로는 블록 데이터 세대 올리기가 맡는다.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

/** @return array{0: PageStore, 1: PageWriter, 2: BundleStore} */
function g7b_rev_env(): array
{
    [, , $bundles] = g7b_embed_env();
    $store = new PageStore;

    return [$store, new PageWriter($store, new PageInvalidator(new PageCache)), $bundles];
}

T::case('판 번호 — 게시 → 게시본 지우기 → 다시 게시: 앞 판보다 큼(묶음·홈), 캐시 키가 다름', function (): void {
    [$store, $writer, $bundles] = g7b_rev_env();
    $bundles->create('embed-r', 'R', 1);
    foreach (['embed-r', 'home'] as $key) {
        $first = $writer->import($key, g7b_embed_doc('앞'), true, 1);
        T::same(1, $first, $key.': 첫 게시 판 1(전과 같음)');
        T::same(1, $writer->clear($key, PageStore::STATUS_PUBLISHED), $key.': 게시본 지움');
        T::same(null, $store->find($key, PageStore::STATUS_PUBLISHED), $key.': 게시본 없음');
        $second = $writer->import($key, g7b_embed_doc('뒤'), true, 1);
        T::true(is_int($second) && $second > $first, $key.': 다시 게시한 판이 앞 판보다 큼');
        T::same(2, $second, $key.': 지운 판의 다음 번호');
        T::true(BlockDataCache::scopeKey($key, $first, false) !== BlockDataCache::scopeKey($key, $second, false), $key.': 블록 데이터 캐시 범위가 다름');
        T::true((new PageCache)->dataKey($key, $first) !== (new PageCache)->dataKey($key, $second), $key.': 화면 데이터 키가 다름');
    }
});

T::case('판 번호 — 지우기 없는 일반 게시 흐름은 전과 같음(1, 2, 3), 초안 지우기는 판에 영향 없음', function (): void {
    [$store, $writer] = g7b_rev_env();
    $seen = [];
    foreach (['a', 'b'] as $t) {
        $seen[] = $writer->import('home', g7b_embed_doc($t), true, 1);
    }
    T::same(1, $writer->clear('home', PageStore::STATUS_DRAFT), '초안 지움');
    $seen[] = $writer->import('home', g7b_embed_doc('c'), true, 1);
    T::same([1, 2, 3], $seen, '판 번호 차례');
    T::same(3, $store->find('home', PageStore::STATUS_PUBLISHED)['revision'] ?? null, '게시본 판 3');
});

T::case('판 번호 — 지우기를 여러 번 해도 줄지 않음, 게시본 없는 지우기는 아무것도 남기지 않음', function (): void {
    [, $writer, $bundles] = g7b_rev_env();
    $bundles->create('embed-m', 'M', 1);
    $writer->import('embed-m', g7b_embed_doc('1'), true, 1);
    $writer->import('embed-m', g7b_embed_doc('2'), true, 1);
    T::same(1, $writer->clear('embed-m', PageStore::STATUS_PUBLISHED), '판 2 지움');
    T::same(0, $writer->clear('embed-m', PageStore::STATUS_PUBLISHED), '두 번째 지우기 — 지운 줄 0');
    T::same(3, $writer->import('embed-m', g7b_embed_doc('3'), true, 1), '다음 판 3');
    $writer->clear('embed-m', PageStore::STATUS_PUBLISHED);
    T::same(4, $writer->import('embed-m', g7b_embed_doc('4'), true, 1), '다음 판 4');
});

T::case('판 번호 — 기존 저장 자료(표식 줄 없는 게시본 판 1)를 그대로 읽고, 다음 게시는 판 2', function (): void {
    [$store, $writer] = g7b_rev_env();
    // 이번 판 전에 저장된 모양 그대로 — 게시본 한 줄(판 1)과 초안, 이력 없음
    G7bDb::$tables['builder_pages'][] = ['id' => 901, 'page_key' => 'home', 'status' => 'published', 'schema_version' => 1, 'revision' => 1,
        'config' => json_encode(g7b_embed_doc('옛 게시본'), JSON_UNESCAPED_UNICODE), 'updated_by' => null, 'created_at' => null, 'updated_at' => null];
    $row = $store->find('home', PageStore::STATUS_PUBLISHED);
    T::same([1, '옛 게시본'], [$row['revision'] ?? null, $row['config']['sections'][0]['columns'][0]['blocks'][0]['props']['title'] ?? null], '옛 게시본 그대로 읽음');
    T::same(2, $writer->import('home', g7b_embed_doc('새'), true, 1), '다음 게시 판 2');
});

T::case('판 번호 — 표식 줄은 다른 조회에 보이지 않음(묶음 목록·수·게시본·초안·이력)', function (): void {
    [$store, $writer, $bundles] = g7b_rev_env();
    $bundles->create('embed-v', 'V', 1);
    $writer->import('embed-v', g7b_embed_doc('v'), true, 1);
    $writer->import('home', g7b_embed_doc('h'), true, 1);
    $beforeAll = $bundles->all();
    $beforeCount = $bundles->count();
    $beforeHistory = [$store->historyList('home'), $store->historyList('embed-v')];
    foreach (['home', 'embed-v'] as $key) {
        $writer->clear($key, PageStore::STATUS_PUBLISHED);
    }
    $after = $bundles->all();
    foreach ($beforeAll as $i => $e) {
        $beforeAll[$i]['published'] = false;
        $beforeAll[$i]['published_at'] = null;
        $beforeAll[$i]['revision'] = 0;
    }
    T::same($beforeAll, $after, '묶음 목록 — 게시본만 빠짐(표식 줄 항목 없음)');
    T::same($beforeCount, $bundles->count(), '묶음 수 그대로');
    T::same($beforeHistory, [$store->historyList('home'), $store->historyList('embed-v')], '이력 그대로(지우기는 이력에 넣지 않음)');
    T::same(null, $store->find('home', PageStore::STATUS_PUBLISHED), '게시본 조회 — 없음');
    T::same(true, $store->find('home', PageStore::STATUS_DRAFT) !== null, '초안 조회 — 그대로');
});

T::case('판 번호 — 묶음을 지우고 같은 이름으로 다시 만들면 판 1부터, 블록 데이터 세대가 올라 캐시 키가 다름', function (): void {
    [, $writer, $bundles] = g7b_rev_env();
    $bundles->create('embed-d', 'D', 1);
    $writer->import('embed-d', g7b_embed_doc('옛'), true, 1);
    $writer->clear('embed-d', PageStore::STATUS_PUBLISHED);
    $gen = static fn (): int => (int) (Cache::$store['gbuilder:data:gen'] ?? 0);
    $before = $gen();
    (new BundleDeleter($bundles, new PageCache, new BlockDataCache))->delete('embed-d');
    T::true($gen() > $before, '지우기 — 블록 데이터 세대 올라감');
    $bundles->create('embed-d', 'D', 1);
    T::same(1, $writer->import('embed-d', g7b_embed_doc('새'), true, 1), '다시 만든 묶음 — 판 1부터(표식 줄도 함께 지워짐)');
});

if (! class_exists(Plugins\G7\Builder\Store\PageRevisions::class)) {
    T::case('판 번호 — 판 번호 계산 한 곳(PageRevisions)', function (): void {
        T::true(false, 'Plugins\\G7\\Builder\\Store\\PageRevisions 가 있음');
    });

    return;
}

/**
 * 판 번호 계산만 떼어 본 흐름 — 게시(다음 판으로 게시본 쓰기) · 지우기(판 남기고 게시본 지움)를 섞어 판 차례를 돌려준다.
 *
 * @return list<int>
 */
function g7b_rev_scenario(object $revisions): array
{
    G7bDb::reset();
    $publish = static function (string $key) use ($revisions): int {
        $next = $revisions->next($key);
        Illuminate\Support\Facades\DB::table('builder_pages')->where('page_key', $key)->where('status', 'published')->delete();
        Illuminate\Support\Facades\DB::table('builder_pages')->insert(['page_key' => $key, 'status' => 'published', 'schema_version' => 1, 'revision' => $next, 'config' => '{}']);

        return $next;
    };
    $clear = static function (string $key) use ($revisions): void {
        $row = Illuminate\Support\Facades\DB::table('builder_pages')->where('page_key', $key)->where('status', 'published')->first(['revision']);
        if ($row !== null) {
            $revisions->remember($key, (int) $row->revision);
        }
        Illuminate\Support\Facades\DB::table('builder_pages')->where('page_key', $key)->where('status', 'published')->delete();
    };
    $out = [$publish('home'), $publish('home')];
    $clear('home');
    $out[] = $publish('home');
    $clear('home');
    $clear('home');
    // 남은 번호보다 작은 판을 남겨도 줄지 않는다
    $revisions->remember('home', 1);
    $out[] = $publish('home');
    $out[] = $publish('embed-z');

    return $out;
}

const G7B_REV_WANT = [1, 2, 3, 4, 1];

T::case('판 번호 계산 — 게시·지우기를 섞은 흐름(판이 줄지 않고 키마다 따로)', function (): void {
    T::same(G7B_REV_WANT, g7b_rev_scenario(new Plugins\G7\Builder\Store\PageRevisions), '판 차례');
});

T::case('판 번호 계산 — 변이 시험: 표식을 안 보거나 안 남기거나 줄이면 잡힌다', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Store/PageRevisions.php');
    $mutants = [
        'G7bRevMutNoRead' => ["\$mark = (int)", "\$mark = 0 * (int)"],
        'G7bRevMutNoWrite' => ['if ($revision <= 0) {', 'if (true) {'],
        'G7bRevMutLower' => ['if ((int) $row->revision < $revision) {', 'if (true) {'],
    ];
    foreach ($mutants as $ns => [$from, $to]) {
        $code = str_replace('namespace Plugins\\G7\\Builder\\Store;', "namespace {$ns};\nuse Plugins\\G7\\Builder\\Store\\PageStore;\nuse Plugins\\G7\\Builder\\Store\\PageHistory;", $src, $nsCount);
        $code = str_replace($from, $to, $code, $count);
        T::same([1, 1], [$nsCount, $count > 0 ? 1 : 0], "{$ns}: 이름공간·변이 자리 있음");
        eval('?>'.$code);
        $class = $ns.'\\PageRevisions';
        T::true(g7b_rev_scenario(new $class) !== G7B_REV_WANT, "변이 {$ns} 잡힘");
    }
});
