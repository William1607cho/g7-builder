<?php

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Http\Middleware\NoStoreResponse;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\EmbedPageService;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PublishedPageService;

/*
 * The public block data API for any page key: templates get the published layout only; unknown name = nothing
 * published = malformed key (the same empty answer); separate cache keys (never mixed with home); the no-cache header
 * path; the bot home cache is cleared only when home is published.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

/** @return array{0: EmbedPageService, 1: PageEditor, 2: BundleStore, 3: PublishedPageService} */
function g7b_embed_env(): array
{
    G7bDb::reset();
    Cache::$store = [];
    $reg = BlockRegistry::defaults();
    $san = new PageSanitizer($reg);
    $cache = new PageCache;
    $pub = new PublishedPageService(new PageStore, $cache, $san, new PageViewBuilder($reg));
    $bundles = new BundleStore;

    return [new EmbedPageService($pub, new PageAccess($bundles)), new PageEditor(new PageStore, $san, new PageInvalidator($cache)), $bundles, $pub];
}

function g7b_embed_doc(string $t): array
{
    return ['_meta' => ['version' => 1], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => [['id' => 'b', 'type' => 'text', 'props' => ['title' => $t]]]]]]]];
}

/** The shape the controller puts in the answer (after filling) — for an empty screen filling only removes `_data` */
function g7b_embed_body(array $view): string
{
    return json_encode(BlockDataService::strip($view), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

T::case('2a 5-3 없는 이름 = 게시본 없음 = 형식 틀림 — 같은 빈 응답(홈 빈 응답과도 같음)', function (): void {
    [$embeds, $editor, $bundles] = g7b_embed_env();
    $bundles->create('embed-empty', '빈 묶음', 1);
    $bundles->create('embed-drafty', '초안만', 1);
    $editor->saveDraft('embed-drafty', g7b_embed_doc('초안 글'), 1);
    $want = g7b_embed_body(PageViewBuilder::empty());
    foreach (['embed-nope', 'embed-empty', 'embed-drafty', 'embed--a', 'embed-a-', 'embed-A', 'home', 'x'] as $k) {
        T::same($want, g7b_embed_body($embeds->view($k)), '같은 빈 응답: '.$k);
    }
    T::same('{"has_sections":false,"revision":0,"sections":[]}', $want, '빈 응답 모양');
});

T::case('2a 5-3 게시본만 — 초안은 새지 않고, 게시하면 게시본, 초안을 바꿔도 게시본 그대로', function (): void {
    [$embeds, $editor, $bundles, $pub] = g7b_embed_env();
    $bundles->create('embed-a', 'A', 1);
    $editor->saveDraft('embed-a', g7b_embed_doc('게시할 글'), 1);
    $editor->publish('embed-a', 1);
    $editor->saveDraft('embed-a', g7b_embed_doc('새 초안 글'), 1);
    $v = $embeds->view('embed-a');
    T::same(true, $v['has_sections'], '게시본이 나옴');
    T::same('게시할 글', $v['sections'][0]['cols'][0]['blocks'][0]['title'] ?? null, '게시본 내용');
    T::same(false, str_contains(json_encode($v, JSON_UNESCAPED_UNICODE), '새 초안 글'), '초안 내용 없음');
    T::same(false, array_key_exists('is_draft', $v) || array_key_exists('is_preset', $v), '초안·프리셋 표식 없음');
    T::same($pub->view('embed-a'), $v, '홈과 같은 게시본 서비스');
});

T::case('2a 5-3 없는 이름은 캐시에 쓰지 않음, 있는 묶음은 키별 캐시(홈과 섞이지 않음)', function (): void {
    [$embeds, $editor, $bundles] = g7b_embed_env();
    $embeds->view('embed-nope');
    $embeds->view('embed-'.str_repeat('q', 32));
    T::same([], Cache::$store, '없는 이름 — 캐시 쓰기 0');
    $bundles->create('embed-x', 'X', 1);
    $editor->saveDraft('home', g7b_embed_doc('홈 글'), 1);
    $editor->publish('home', 1);
    $editor->saveDraft('embed-x', g7b_embed_doc('묶음 글'), 1);
    $editor->publish('embed-x', 1);
    $home = (new PublishedPageService(new PageStore, new PageCache, new PageSanitizer(BlockRegistry::defaults()), new PageViewBuilder(BlockRegistry::defaults())))->view('home');
    $x = $embeds->view('embed-x');
    T::same(['홈 글', '묶음 글'], [$home['sections'][0]['cols'][0]['blocks'][0]['title'], $x['sections'][0]['cols'][0]['blocks'][0]['title']], '같은 판 번호 1 이어도 섞이지 않음');
    $keys = array_keys(Cache::$store);
    sort($keys);
    // a publish forgets the pointer and moves that page's epoch on
    T::same(['gbuilder:page:embed-x:current', 'gbuilder:page:embed-x:epoch', 'gbuilder:page:embed-x:w8:rev:1', 'gbuilder:page:home:current', 'gbuilder:page:home:epoch', 'gbuilder:page:home:w8:rev:1'], $keys, '화면 캐시 키가 페이지 키로 갈림');
    T::same('embed-x:1:-:p', BlockDataCache::scopeKey('embed-x', 1, false), '블록 데이터 캐시 범위 — 묶음');
    T::same('home:1:-:p', BlockDataCache::scopeKey('home', 1, false), '블록 데이터 캐시 범위 — 홈 그대로');
    T::same(false, str_contains('embed-x', ':'), '키에 구분자 없음(범위 문자열이 섞일 수 없음)');
});

/** Fake bot cache manager that records clears */
final class G7bSeoRecorder
{
    public array $calls = [];

    public function invalidateByLayout(string $layout): int
    {
        $this->calls[] = $layout;

        return 0;
    }
}

T::case('2a 5-3 봇 홈 캐시 무효화는 홈 게시 때만(묶음 게시는 화면 데이터 포인터만)', function (): void {
    [, $editor, $bundles] = g7b_embed_env();
    $rec = new G7bSeoRecorder;
    $GLOBALS['g7b_app']['App\\Seo\\Contracts\\SeoCacheManagerInterface'] = $rec;
    $bundles->create('embed-a', 'A', 1);
    $editor->saveDraft('embed-a', g7b_embed_doc('a'), 1);
    $editor->publish('embed-a', 1);
    // publishing a template clears only the ordinary page bot cache (page/show) — the bot home cache stays
    T::same(['page/show'], $rec->calls, '묶음 게시 — 봇 홈 캐시 그대로(일반 페이지만)');
    $rec->calls = [];
    $editor->saveDraft('home', g7b_embed_doc('h'), 1);
    $editor->publish('home', 1);
    T::same(['home'], $rec->calls, '홈 게시 — 봇 홈 캐시 비움(전과 같음)');
    unset($GLOBALS['g7b_app']['App\\Seo\\Contracts\\SeoCacheManagerInterface']);
});

T::case('2a 5-3 컨트롤러 — 묶음 갈래가 초안·프리셋 판정보다 먼저, 게시본만 채움', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Controllers/PageController.php');
    $embed = strpos($src, 'if ($page !== PageKeys::HOME) {');
    T::true($embed !== false && $embed < strpos($src, 'PreviewGate::decide('), '묶음 갈래가 먼저');
    $branch = substr($src, $embed, strpos($src, '$choice = PreviewGate::decide(') - $embed);
    T::same(0, substr_count($branch, 'draft') + substr_count($branch, 'preset') + substr_count($branch, 'query('), '묶음 갈래는 draft·preset·쿼리를 보지 않음');
    T::true(str_contains($branch, "\$this->filled(\$view, \$page, (int) (\$view['revision'] ?? 0), false)"), '게시본(draft false)으로 채움 — 호출자 기준·같은 캐시 규칙');
});

T::case('2a 5-3 캐시 금지 머리글 경로 — 묶음 주소·없는 이름·인코딩 변형·라우트 불일치 404 모두', function (): void {
    foreach (['/api/plugins/g7-builder/pages/embed-probe', '/api/plugins/g7-builder/pages/embed%2Dprobe', '/api/plugins/g7%2Dbuilder/pages/embed-nope',
        '/api/plugins/g7-builder/pages/embed-NOPE', '/api/plugins/g7-builder/pages/embed-probe?draft=1&preset=landing', '/api/plugins/g7-builder/admin/bundles/embed-a'] as $raw) {
        T::same(true, NoStoreResponse::forRequest(g7b_req($raw)), '붙임: '.$raw);
    }
});
