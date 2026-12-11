<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';
require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

use G7BuilderDev\AdminLayoutGenerator;
use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\BundleDeleter;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\View\PageCache;

/*
 * Admin template management: the list (home on top), delete scope (that template only, home refused), codes, the admin
 * screen (key being edited, code copy, delete dialog, display name as text binding) and permissions (the routes sit in
 * the admin permission group).
 */

/** In-memory DB with home and two templates (a: draft, published twice, history; b: published once) */
function g7b_admin_env(): array
{
    G7bDb::reset();
    Cache::$store = [];
    $bundles = new BundleStore;
    $editor = new PageEditor(new PageStore, new PageSanitizer(BlockRegistry::defaults()), new PageInvalidator(new PageCache));
    $doc = static fn (string $t): array => ['_meta' => ['version' => 1], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => [['id' => 'b', 'type' => 'text', 'props' => ['title' => $t]]]]]]]];
    $bundles->create('embed-b', '나', 1);
    $bundles->create('embed-a', '가', 1);
    foreach (['a1', 'a2'] as $t) {
        $editor->saveDraft('embed-a', $doc($t), 1);
        $editor->publish('embed-a', 1);
    }
    $editor->saveDraft('embed-a', $doc('a 초안'), 1);
    $editor->saveDraft('embed-b', $doc('b1'), 1);
    $editor->publish('embed-b', 1);
    $editor->saveDraft('home', $doc('h1'), 1);
    $editor->publish('home', 1);
    $editor->saveDraft('home', $doc('h2'), 1);
    $editor->publish('home', 1);

    return [$bundles, new BundleDeleter($bundles, new PageCache, new BlockDataCache(static fn (): bool => false))];
}

T::case('2a 5-4 목록 — 홈 맨 위, 묶음은 이름 순, 게시 여부·판, 코드는 묶음만', function (): void {
    [$bundles] = g7b_admin_env();
    $list = $bundles->all();
    T::same(['home', 'embed-a', 'embed-b'], array_column($list, 'key'), '순서');
    T::same([true, false, false], array_column($list, 'home'), '홈 표시');
    T::same([null, '가', '나'], array_column($list, 'label'), '표시 이름(홈은 언어 파일)');
    T::same([true, true, true], array_column($list, 'published'), '게시 여부');
    T::same([2, 2, 1], array_column($list, 'revision'), '마지막 게시 판');
    T::same([null, '[빌더페이지내용:a]', '[빌더페이지내용:b]'], array_map(static fn (array $e): ?string => PageKeys::code($e['key']), $list), '코드(주 문법)');
    G7bDb::reset();
    T::same([['key' => 'home', 'name' => null, 'label' => null, 'home' => true, 'published' => false, 'published_at' => null, 'revision' => 0]], (new BundleStore)->all(), '빈 표 — 홈 한 줄(게시본 없음)');
});

T::case('2a 5-4 지우기 — 그 묶음의 기록·초안·게시본·이력만, 다른 묶음·홈은 그대로, 캐시 정리', function (): void {
    [, $deleter] = g7b_admin_env();
    Cache::$store['gbuilder:page:embed-a:current'] = 2;
    Cache::$store['gbuilder:page:embed-b:current'] = 1;
    $gen = Cache::$store[BlockDataCache::GENERATION_KEY] ?? 0;
    $before = G7bDb::$tables;
    $keep = static fn (array $rows): array => array_values(array_filter($rows, static fn (array $r): bool => $r['page_key'] !== 'embed-a'));
    T::same(['pages' => 3, 'history' => 1], $deleter->delete('embed-a'), '기록·초안·게시본 3줄 + 이력 1줄');
    T::same($keep($before['builder_pages']), G7bDb::$tables['builder_pages'], '다른 줄(홈·embed-b) 그대로');
    T::same($keep($before['builder_page_history']), G7bDb::$tables['builder_page_history'], '다른 이력(홈) 그대로');
    T::same(false, array_key_exists('gbuilder:page:embed-a:current', Cache::$store), '지운 묶음 화면 포인터 지움');
    T::same(1, Cache::$store['gbuilder:page:embed-b:current'] ?? null, '다른 묶음 포인터 그대로');
    T::same($gen + 1, Cache::$store[BlockDataCache::GENERATION_KEY] ?? null, '블록 데이터 세대 +1');
    T::same(null, $deleter->delete('embed-a'), '두 번째는 없음');
});

T::case('2a 5-4 지우기 거부 — 홈·형식 틀림·없는 묶음은 아무것도 지우지 않음', function (): void {
    [, $deleter] = g7b_admin_env();
    $before = G7bDb::$tables;
    foreach (['home', 'embed-A', 'embed--a', 'embed-nope', ''] as $k) {
        T::same(null, $deleter->delete($k), '거부: '.json_encode($k));
    }
    T::same($before, G7bDb::$tables, '쓰기 0');
});

T::case('2a 5-4 라우트 — 묶음 API 가 관리자 권한 묶음 안, 바꾸기·지우기는 묶음 키만', function (): void {
    $routes = (string) file_get_contents(dirname(__DIR__, 2).'/src/routes/api.php');
    $group = strpos($routes, "Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'permission:admin,g7-builder.pages.manage'])->group(function () {");
    T::true($group !== false, '관리자 묶음(인증 + 빌더 권한) 있음');
    foreach (["Route::get('bundles'", "Route::post('bundles'", "Route::patch('bundles/{page}'", "Route::delete('bundles/{page}'"] as $r) {
        $at = strpos($routes, $r);
        T::true($at !== false && $at > $group, '권한 묶음 안: '.$r);
    }
    // + page linking (store) uses the same constraint — PageLinksTest
    T::same(3, substr_count($routes, "->where('page', PageKeys::EMBED_ROUTE_PATTERN)"),'바꾸기·지우기 2곳 + 페이지 연결 1곳 묶음 키만(홈 입구 없음)');
    T::same(0, substr_count($routes, 'BundleAdminController::class, \'') - 4, '묶음 API 4개뿐(다른 입구 없음)');
});

T::case('2a 5-4 → 0.8.0 관리자 화면 — 편집 대상은 모양 확인을 거친 주소 키, 코드 복사·지우기는 템플릿만', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $json = (string) json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    // the address is read only inside the checked expressions (key, edit flag, missing flag)
    // 0.8.0: + the edit tab check (computed value) and the tab fix condition (UiTabsTest)
    // 0.8.0: + the edit mode check (computed value and the pageDraft parameter, UiEditModeTest)
    $rest = str_replace([AdminLayoutGenerator::MODE_COMPUTED, AdminLayoutGenerator::MODE_PARAM, AdminLayoutGenerator::TAB_COMPUTED, AdminLayoutGenerator::TAB_SHAPE, "(query?.tab ?? '') !== '' && query.tab !== 'layout'", AdminLayoutGenerator::MISSING, AdminLayoutGenerator::EDITING, AdminLayoutGenerator::KNOWN, AdminLayoutGenerator::KEY, AdminLayoutGenerator::SHAPE], '', $json);
    T::same(0, substr_count($rest, 'route?.') + substr_count($rest, 'route.') + substr_count($rest, 'query.') + substr_count($rest, 'query?.'), '주소창 값은 확인 식 안에서만');
    T::same(0, substr_count($json, '/admin/pages/home'), '홈 고정 주소 0');
    T::true(str_contains($json, '/api/plugins/g7-builder/admin/pages/{{'.AdminLayoutGenerator::KEY.'}}/draft'), '초안 주소 = 확인된 키(없거나 틀리면 홈)');
    T::same(['pageDraft', 'pageHistory', 'adminBoards', 'bundles', 'pageLinks', 'presetSlots', 'gbuilderIcons', 'gbuilderImages'], array_column($layout['data_sources'], 'id'), '데이터 소스(템플릿 목록·페이지 연결 목록·프리셋 슬롯·올린 아이콘·올린 이미지 더함)');
    T::same(2, substr_count($json, '"template":"{{b.key}}"'), '고르기·편집은 목록 줄의 key 로만 주소를 바꿈');
    $current = '(bundles?.data ?? []).find((x) => x.key === '.AdminLayoutGenerator::KEY.')';
    T::same(1, substr_count($json, '"handler":"g7-builder.copyCode","params":{"text":"{{'.$current."?.code ?? ''}}\"}"), '코드 복사 — 서버가 준 코드');
    // 0.8.0: + the dimmed preview of a non-home box / of the non-home bottom bar (no action — UiConsistencyTest)
    T::same(2, substr_count($json, '"if":"{{b.home !== true}}","props":{"type":"button"'), '지우기 단추는 홈 박스에 없음(+ 흐린 미리보기)');
    T::same(1, substr_count($json, '"if":"{{b.home === true}}","props":{"type":"button","className":"gbuilder:inline-flex gbuilder:items-center gbuilder:rounded gbuilder:border gbuilder:border-gray-300 gbuilder:bg-white gbuilder:px-2 gbuilder:py-0.5 gbuilder:text-xs gbuilder:text-gray-700 gbuilder:opacity-40'), '홈 박스의 삭제는 흐린 단추뿐');
    T::same(2, substr_count($json, '"if":"{{'.AdminLayoutGenerator::KEY." !== 'home'}}\",\"props\":{\"type\":\"button\""), '코드 복사·표시 이름 바꾸기는 홈 편집 화면에 없음');
    T::same(1, substr_count($json, '"if":"{{'.AdminLayoutGenerator::KEY." !== 'home' && ".AdminLayoutGenerator::MODE." === 'draft'}}\",\"props\":{\"type\":\"button\""), '홈 아닌 초안 편집의 흐린 미리보기');
    T::same(0, preg_match('/"html":"[^"]*label/', $json), '표시 이름을 HTML 칸으로 그리지 않음(글자 바인딩)');
    T::true(str_contains($json, '"text":"{{b.label}}"'), '표시 이름은 text 바인딩');
    T::true(str_contains($json, '"target":"/api/plugins/g7-builder/admin/bundles/{{_global.gbuilderDelete?.key ?? \'\'}}","params":{"method":"DELETE"}'), '지우기는 엔진 모달 확인 뒤 목록 키로');
    T::true(str_contains($json, '"if":"{{b.home === true}}"') && str_contains($json, '"if":"{{'.AdminLayoutGenerator::KEY." === 'home' && ".AdminLayoutGenerator::MODE." === 'draft'}}\""), '초안 미리보기 링크는 홈(초안 편집)만');
    T::same(0, substr_count($json, '스테이징'), '내부 문구 없음');
});

T::case('2a 5-4 언어 파일 — 묶음 문구 ko·en, 「스테이징」 같은 내부 문구를 새로 넣지 않음, 복원 안내 한 줄', function (): void {
    $root = dirname(__DIR__, 2);
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true);
    $en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true);
    T::same(array_keys($ko['admin']['bundles']), array_keys($en['admin']['bundles']), '묶음 문구 키 ko = en');
    T::same('홈', $ko['admin']['bundles']['home_label'], '홈 표시 이름 고정');
    T::same('일반 페이지를 옛 버전으로 복원해도 블록은 현재 발행본으로 나옵니다.', $ko['admin']['bundles']['restore_note'], '복원 안내');
    T::same(0, substr_count(json_encode($ko['admin']['bundles'], JSON_UNESCAPED_UNICODE), '스테이징'), '묶음 문구에 내부 문구 없음');
});

T::case('2a 5-4 코드 복사 핸들러 — 원본·생성물 모두 등록, 코드 꼴만 받음, 실패는 거부(조용한 성공 없음)', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['resources/js/main.js', 'dist/js/plugin.iife.js'] as $f) {
        $js = (string) file_get_contents($root.'/'.$f);
        T::true(str_contains($js, "dispatcher.registerHandler(ID + '.copyCode', copyCode, { category: 'plugin', source: ID });"), $f.': 등록');
        T::true(str_contains($js, 'var CODE_RULE = /^\[빌더페이지내용:[a-z0-9]+(?:-[a-z0-9]+)*\]$/;'), $f.': 코드 꼴 검사');
        T::same(2, substr_count($js, 'return Promise.reject('), $f.': 거부 2곳(꼴 아님·클립보드 없음)');
        T::same(0, substr_count($js, 'execCommand'), $f.': 옛 복사 명령 없음');
    }
});
