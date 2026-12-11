<?php

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Listeners\SeoDraftNoindexListener;
use Plugins\G7\Builder\Listeners\SeoHomeContextListener;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Support\PreviewGate;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PresetPageService;
use Plugins\G7\Builder\View\PublishedPageService;

/*
 * Public preview `?preset=<id>`: allow list, combinations with draft, bot context, noindex and no DB write.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/HookListenerInterface.php';

$GLOBALS['g7b_can_all'] = static fn (object $u): bool => true;

T::case('4-5 무엇을 그릴까 — preset 이 맞으면 프리셋만(draft 무시)', function (): void {
    $admin = (object) ['id' => 1];
    $can = $GLOBALS['g7b_can_all'];
    T::same(['preset' => 'landing', 'draft' => false], PreviewGate::decide('landing', '1', $admin, $can), '권한자 + draft=1 이어도 프리셋만');
    T::same(['preset' => 'landing', 'draft' => false], PreviewGate::decide('landing', '1', null, $can), '비회원 + draft=1 → 프리셋만');
    T::same(['preset' => 'community', 'draft' => false], PreviewGate::decide('community', null, null, $can), '비회원 프리셋');
    T::same(['preset' => null, 'draft' => true], PreviewGate::decide('LANDING', '1', $admin, $can), '허용 밖 preset 은 없는 것과 같다(권한자 draft 그대로)');
    T::same(['preset' => null, 'draft' => false], PreviewGate::decide('LANDING', '1', null, $can), '허용 밖 preset + 비회원 draft → 게시본');
    T::same(['preset' => null, 'draft' => false], PreviewGate::decide(['landing'], '1', null, $can), '배열 preset[] → 없는 것과 같다');
    T::same(['preset' => null, 'draft' => false], PreviewGate::decide('landing ', null, null, $can), '끝 공백 거부');
    T::same(['preset' => null, 'draft' => false], PreviewGate::decide('../landing', null, null, $can), '경로 이동 거부');
    T::same(['preset' => null, 'draft' => false], PreviewGate::decide(null, '1', (object) ['id' => 6], static fn (object $u): bool => false), 'operator 는 draft 도 게시본');
});

function g7b_preview_ctx(array $query, ?string $raw = null): array
{
    G7bRequest::$params = $query;
    G7bRequest::$qs = $raw ?? http_build_query($query);
    $presets = new PresetPageService(new PresetRegistry(dirname(__DIR__, 2)), new PageSanitizer(BlockRegistry::defaults()), new PageViewBuilder(BlockRegistry::defaults()));
    $seen = [];
    $GLOBALS['g7b_app'][PresetPageService::class] = $presets;
    $GLOBALS['g7b_app'][PublishedPageService::class] = new class {
        public function view(string $page): array
        {
            return PageViewBuilder::empty();
        }
    };
    $GLOBALS['g7b_app'][BlockDataService::class] = new class($seen) {
        public function __construct(public array &$seen) {}

        public function fill(array $view, string $page, int $rev, bool $draft, Audience $aud, string $preset = '-'): array
        {
            $GLOBALS['g7b_fill_args'] = ['guest' => $aud->isGuest(), 'preset' => $preset, 'draft' => $draft, 'rev' => $rev];

            return BlockDataService::strip($view);
        }

        /** the same flag method as the real service */
        public function blocksFailed(): bool
        {
            return false;
        }
    };
    $ctx = (new SeoHomeContextListener)->fill([], ['layoutName' => 'home']);
    unset($GLOBALS['g7b_app'][PresetPageService::class], $GLOBALS['g7b_app'][PublishedPageService::class], $GLOBALS['g7b_app'][BlockDataService::class]);
    G7bRequest::$params = [];
    G7bRequest::$qs = null;

    return $ctx;
}

T::case('4-5(보정) 원래 쿼리 문자열로 판정 — 프레임워크가 앞뒤 공백을 지우기 전 값', function (): void {
    T::same('landing ', PreviewGate::rawQuery('preset=landing%20', 'preset'), '끝 공백 그대로');
    T::same(' landing', PreviewGate::rawQuery('preset=%20landing', 'preset'), '앞 공백 그대로');
    T::same('landing ', PreviewGate::rawQuery('preset=landing+', 'preset'), '+ 는 공백');
    T::same(['landing'], PreviewGate::rawQuery('preset%5B%5D=landing', 'preset'), 'preset[] 는 배열');
    T::same('LANDING', PreviewGate::rawQuery('a=1&preset=landing&preset=LANDING', 'preset'), '같은 키 여럿이면 마지막(PHP 규칙)');
    T::same(null, PreviewGate::rawQuery('', 'preset'), '빈 쿼리');
    T::same(null, PreviewGate::rawQuery(null, 'preset'), '쿼리 없음');
    T::same('landing', PreviewGate::rawQuery('draft=1&preset=landing', 'preset'), '정상 값');
    $can = static fn (object $u): bool => true;
    T::same(null, PreviewGate::decide(PreviewGate::rawQuery('preset=landing%20', 'preset'), null, null, $can)['preset'], 'landing%20 → 거부');
    T::same(null, PreviewGate::decide(PreviewGate::rawQuery('preset=%09landing', 'preset'), null, null, $can)['preset'], '탭 → 거부');
    T::same(' landing', PreviewGate::rawJson('{"preset":" landing"}', 'preset'), 'JSON 본문 원문(앞 공백 그대로)');
    T::same(null, PreviewGate::rawJson('["landing"]', 'preset'), 'JSON 목록 → null');
    T::same(null, PreviewGate::rawJson('x', 'preset'), '깨진 JSON → null');
    T::same(['landing'], PreviewGate::rawJson('{"preset":["landing"]}', 'preset'), 'JSON 배열 값 그대로(검증에서 거부)');
    $ctx = g7b_preview_ctx(['preset' => 'landing'], 'preset=landing%20');
    T::same(false, $ctx['gbuilder_page']['data']['has_sections'] ?? null, '봇: 다듬긴 값이 landing 이어도 원문 landing%20 → 게시본');
    $ctx = g7b_preview_ctx(['preset' => 'landing'], 'preset=landing');
    T::same(true, $ctx['gbuilder_page']['data']['is_preset'] ?? null, '봇: 원문 landing → 프리셋');
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Controllers/PageController.php');
    T::true(str_contains($src, "PreviewGate::rawQuery(\$request->server('QUERY_STRING'), 'preset')"), '공개 API 는 원문 쿼리로 판정');
    $adm = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Controllers/Admin/PageAdminController.php');
    T::true(str_contains($adm, "PreviewGate::rawJson((string) \$request->getContent(), 'preset')"), '관리자 적용은 원문 JSON 으로 판정');
});

T::case('4-5 봇 컨텍스트 — 허용 목록 preset 이면 프리셋(비회원 기준·캐시 칸 id@해시), 아니면 게시본', function (): void {
    $ctx = g7b_preview_ctx(['preset' => 'landing', 'draft' => '1']);
    T::same(true, $ctx['gbuilder_page']['data']['is_preset'] ?? null, 'landing: 프리셋 화면');
    T::same('landing', $ctx['gbuilder_page']['data']['preset'] ?? null, 'landing: 프리셋 id');
    T::same(true, $GLOBALS['g7b_fill_args']['guest'], '비회원 기준으로 채움');
    T::same(false, $GLOBALS['g7b_fill_args']['draft'], 'draft 무시');
    T::true(str_starts_with($GLOBALS['g7b_fill_args']['preset'], 'landing@'), '캐시 칸 landing@해시');
    foreach ([['preset' => 'LANDING'], ['preset' => 'landing%20'], ['preset' => '../landing'], ['preset' => ['landing']], ['preset[]' => 'landing'], []] as $q) {
        $ctx = g7b_preview_ctx($q);
        T::same(false, $ctx['gbuilder_page']['data']['has_sections'] ?? null, '허용 밖 → 게시본(없음): '.json_encode($q));
        T::same('-', $GLOBALS['g7b_fill_args']['preset'], '허용 밖 → 캐시 칸 없음: '.json_encode($q));
    }
});

T::case('4-5 noindex — preset·draft 쿼리가 있는 봇 홈', function (): void {
    $l = new SeoDraftNoindexListener;
    foreach ([['preset' => 'landing'], ['preset' => 'LANDING'], ['preset[]' => 'x', 'preset' => ['x']], ['draft' => '1'], ['preset' => 'landing', 'draft' => '1']] as $q) {
        G7bRequest::$params = $q;
        T::true(str_contains((string) ($l->noindex([], ['layoutName' => 'home'])['extraHeadTags'] ?? ''), 'noindex'), 'noindex: '.json_encode($q));
    }
    G7bRequest::$params = ['page' => '2'];
    T::same([], $l->noindex([], ['layoutName' => 'home']), '다른 쿼리는 그대로');
    G7bRequest::$params = ['preset' => 'landing'];
    T::same([], $l->noindex([], ['layoutName' => 'board']), '홈이 아니면 그대로');
    G7bRequest::$params = [];
});

T::case('4-5 미리보기는 DB 에 쓰지 않는다 · overlay 데이터 소스가 preset 을 넘긴다', function (): void {
    $root = dirname(__DIR__, 2);
    $svc = (string) file_get_contents($root.'/src/View/PresetPageService.php');
    T::same(0, substr_count($svc, 'DB::') + substr_count($svc, 'PageStore') + substr_count($svc, 'Cache::'), '프리셋 화면 서비스: DB·저장소 쓰기 없음, 캐시 파사드 직접 쓰기 없음');
    // the only cache write is the short preset key through PageCache
    T::same(1, substr_count($svc, '$this->cache->putPreset('), '프리셋 캐시 쓰기는 PageCache 프리셋 키 한 곳');
    $overlay = json_decode((string) file_get_contents($root.'/resources/extensions/home.json'), true);
    T::same("{{query.preset ?? ''}}", $overlay['data_sources'][0]['params']['preset'] ?? null, 'overlay params.preset');
    T::same("{{query.draft ?? ''}}", $overlay['data_sources'][0]['params']['draft'] ?? null, 'overlay params.draft 그대로');
    $ctl = (string) file_get_contents($root.'/src/Http/Controllers/PageController.php');
    T::true(str_contains($ctl, 'PreviewGate::decide('), '공개 API 는 PreviewGate 로 판정');
});
