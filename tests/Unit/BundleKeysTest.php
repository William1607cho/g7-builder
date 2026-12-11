<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\View\PageCache;

/*
 * Page keys `embed-<name>`, template records (the `meta` row of `builder_pages`), limits, access checks and per-key
 * history. The real store classes run on a fake in-memory DB (tests/stubs/DbStubs.php), with fake layouts only.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

T::case('2a 5-1 키 검사기 — 받는 키(경계값 포함)', function (): void {
    foreach (['home', 'embed-a', 'embed-0', 'embed-a-b', 'embed-a1-b2-c3', 'embed-'.str_repeat('a', 32), 'embed-'.str_repeat('9', 32)] as $k) {
        T::same(true, PageKeys::isValid($k), '받음: '.$k);
    }
    T::same(38, strlen('embed-'.str_repeat('a', 32)), '가장 긴 키 38자(표 칸 40자 안)');
});

T::case('2a 5-1 키 검사기 — 거부(대문자·빈 값·embed- 만·33자·한글·% 인코딩·하이픈 규칙·공백·다른 타입)', function (): void {
    $bad = ['', 'embed-', 'embed-'.str_repeat('a', 33), 'Embed-a', 'embed-A', 'EMBED-a', 'HOME', 'Home', 'home ', ' home',
        'embed-a_b', 'embed-한글', 'embed-ab한', 'embed-%2D', 'embed-a%2Db', 'embed%2Da', 'embed--a', 'embed-a-', 'embed--', 'embed-a--b', '-embed-a',
        ' embed-a', 'embed-a ', "embed-a\n", "embed-a\0", 'embed-a/b', 'embed-a.b', 'embed-a:b', 'embedded-a', 'embed', 'em-a', 'page-a'];
    foreach ($bad as $k) {
        T::same(false, PageKeys::isValid($k), '거부: '.json_encode($k));
    }
    foreach ([null, 1, 0, true, ['embed-a'], 1.5] as $k) {
        T::same(false, PageKeys::isValid($k), '거부(타입): '.json_encode($k));
    }
    T::same(false, PageKeys::isEmbed('home'), '홈은 묶음 키가 아님');
    T::same(false, PageKeys::isHome('embed-home'), 'embed-home 은 홈이 아님');
    T::same(true, PageKeys::isValid('embed-home'), 'embed-home 은 묶음 키로서 형식이 맞음(홈과 섞이지 않음)');
});

T::case('2a 5-1 키 검사기 — 이름 ↔ 키', function (): void {
    T::same('embed-probe', PageKeys::embedKey('probe'), '이름 → 키');
    T::same(null, PageKeys::embedKey('Probe'), '틀린 이름 → null');
    T::same('probe', PageKeys::name('embed-probe'), '키 → 이름');
    T::same(null, PageKeys::name('home'), '홈 → 이름 없음');
});

T::case('2a 5-1 라우트 제약 — 페이지 라우트 10곳(공개 1·관리자 9)은 PageKeys::ROUTE_PATTERN, 템플릿만 받는 4곳은 PageKeys::EMBED_ROUTE_PATTERN, 모양만 거른다', function (): void {
    $routes = (string) file_get_contents(dirname(__DIR__, 2).'/src/routes/api.php');
    // the constraints come from the constants, the strings are written nowhere else
    T::same(10, substr_count($routes, "->where('page', PageKeys::ROUTE_PATTERN)"), '페이지 라우트 10곳');
    T::same(3, substr_count($routes, "->where('page', PageKeys::EMBED_ROUTE_PATTERN)"), '템플릿만 받는 라우트 3곳(+ 연결 해제 1곳은 배열 제약)');
    T::same(1, substr_count($routes, "'page' => PageKeys::EMBED_ROUTE_PATTERN"), '연결 해제 라우트 배열 제약');
    T::same(0, substr_count($routes, "embed-[a-z0-9-]"), '제약 글자를 따로 적은 곳 0');
    T::same('home|embed-[a-z0-9-]{1,32}', PageKeys::ROUTE_PATTERN, '페이지 키 제약 글자 그대로(0.11.0 과 같음)');
    T::same(0, substr_count($routes, "->where('page', 'home')"), '홈만 받는 제약 없음');
    $re = '#^(?:'.PageKeys::ROUTE_PATTERN.')$#';
    foreach (['home', 'embed-a', 'embed-'.str_repeat('z', 32), 'embed--a'] as $k) {
        T::same(1, preg_match($re, $k), '라우트 통과: '.$k);
    }
    foreach (['Home', 'embed-A', 'embed-'.str_repeat('z', 33), 'embed-', 'embed-한', 'other', 'embed-a_b'] as $k) {
        T::same(0, preg_match($re, $k), '라우트 불일치: '.$k);
    }
    T::same(false, PageKeys::isValid('embed--a'), '라우트를 지난 연속 하이픈은 검사기가 거부');
});

/** Empties the in-memory DB and returns a store */
function g7b_bundles(): BundleStore
{
    G7bDb::reset();

    return new BundleStore;
}

T::case('2a 5-1 묶음 기록 — 만들기·있음·같은 이름·형식 틀림·홈', function (): void {
    $b = g7b_bundles();
    T::same('created', $b->create('embed-a', '가', 1), '만듦');
    T::same(true, $b->exists('embed-a'), '있음');
    T::same('exists', $b->create('embed-a', '나', 1), '같은 이름 거부');
    T::same('가', $b->label('embed-a'), '같은 이름 요청이 표시 이름을 바꾸지 않음');
    T::same('invalid', $b->create('home', '홈', 1), '홈은 묶음으로 만들 수 없음');
    T::same('invalid', $b->create('embed-A', 'x', 1), '대문자 거부');
    T::same('invalid', $b->create('embed--a', 'x', 1), '연속 하이픈 거부');
    T::same(false, $b->exists('embed-b'), '없는 묶음');
    T::same(false, $b->exists('home'), '홈에는 기록 줄이 없음');
    T::same(1, $b->count(), '묶음 1개');
    $meta = G7bDb::$tables['builder_pages'][0];
    T::same(['embed-a', 'meta', 0, '{"label":"가"}'], [$meta['page_key'], $meta['status'], $meta['revision'], $meta['config']], '기록 줄 모양');
    T::same(null, (new PageStore)->find('embed-a', PageStore::STATUS_DRAFT), '기록 줄은 초안으로 읽히지 않음');
    T::same(null, (new PageStore)->find('embed-a', PageStore::STATUS_PUBLISHED), '기록 줄은 게시본으로 읽히지 않음');
});

T::case('2a 5-1 묶음 상한 50(서버 검사)', function (): void {
    $b = g7b_bundles();
    for ($i = 1; $i <= BundleStore::MAX_BUNDLES; $i++) {
        $b->create('embed-n'.$i, 'n'.$i, null);
    }
    T::same(50, $b->count(), '50개');
    T::same('limit', $b->create('embed-n51', 'n51', null), '51번째 거부');
    T::same(false, $b->exists('embed-n51'), '만들어지지 않음');
    T::same('exists', $b->create('embed-n7', 'x', null), '상한에서도 같은 이름은 「있음」');
});

T::case('2a 5-1 접근 판정 — 홈은 늘, 묶음은 있을 때만', function (): void {
    $b = g7b_bundles();
    $b->create('embed-a', 'a', null);
    $access = new PageAccess($b);
    T::same(true, $access->known('home'), '홈');
    T::same(true, $access->known('embed-a'), '있는 묶음');
    T::same(false, $access->known('embed-b'), '없는 묶음');
    T::same(false, $access->known('embed-A'), '형식 틀림');
    T::same(false, $access->known(null), '빈 값');
    G7bDb::$tables['builder_pages'] = [];
    T::same(true, $access->known('home'), '표가 비어도 홈');
});

T::case('history and revisions are counted per key (the limit of 5 entries too)', function (): void {
    g7b_bundles();
    \Illuminate\Support\Facades\Cache::$store = [];
    $store = new PageStore;
    $editor = new PageEditor($store, new PageSanitizer(BlockRegistry::defaults()), new PageInvalidator(new PageCache));
    $doc = static fn (string $t): array => ['_meta' => ['version' => 1], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => [['id' => 'b', 'type' => 'text', 'props' => ['title' => $t]]]]]]]];
    for ($i = 1; $i <= 12; $i++) {
        $editor->saveDraft('embed-a', $doc('a'.$i), 1);
        $editor->publish('embed-a', 1);
    }
    $editor->saveDraft('home', $doc('h'), 1);
    T::same(1, $editor->publish('home', 1)['revision'], '홈 판 번호는 1부터(묶음과 섞이지 않음)');
    // 0.8.0: the cap is 5 rows in total per key (HistoryTotalTest)
    T::same(PageStore::HISTORY_TOTAL, $store->historyCount('embed-a'), '묶음 이력 5(상한, 키마다)');
    T::same(0, $store->historyCount('home'), '홈 이력 0');
    T::same(12, $store->find('embed-a', PageStore::STATUS_PUBLISHED)['revision'], '묶음 판 12');
});

T::case('2a 5-1 관리자 컨트롤러 — 모든 페이지 동작이 접근 판정을 먼저(같은 404)', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Controllers/Admin/PageAdminController.php');
    // 0.8.0: + copy to draft; the two layout writes (draft save, direct save) share refuseWrite(), which checks first
    T::same(8, substr_count($src, 'if (! $this->access->known($page)) {'), '접근 판정 8곳(동작 7 + 쓰기 공통 1)');
    T::same(2, substr_count($src, '$refused = $this->refuseWrite($request, $page);'), '초안 저장·바로 편집 저장은 공통 판정 먼저');
    T::true(strpos($src, 'private function refuseWrite') < strpos($src, 'messages.too_large') && strpos($src, 'messages.too_large') < strpos($src, 'rename_not_allowed'), '공통 판정 차례: 접근 → 크기 → 이름 바꾸기');
    T::same(1, substr_count($src, "'messages.bundle_not_found', 404"), '형식 틀림·없는 묶음 = 같은 404');
});
