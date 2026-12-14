<?php

require_once dirname(__DIR__).'/stubs/ConsoleStubs.php';
require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';
require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\PresetChecks;
use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Console\Commands\PageExportCommand;
use Plugins\G7\Builder\Console\Commands\PageImportCommand;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Listeners\SeoHomeContextListener;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\Support\PageWriter;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\DraftPageService;
use Plugins\G7\Builder\View\EmbedPageService;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PresetPageService;
use Plugins\G7\Builder\View\PublishedPageService;

/*
 * 1.1.0 section name: an optional top-level section key `name`, for the admin edit screen only. Every save path cleans
 * it as single-line plain text (tags, line breaks, surrounding spaces, 30 characters; empty → no key) through the one
 * sanitizer; history and export keep the stored text; preset slots pass it on; no public answer (page API, draft and
 * preset previews, embeds, bot) carries it; a layout without names keeps its exact stored form. Fake layouts only.
 */

/** A layout with one text block per section; `$names[i]` is put as section i's name unless it is the marker `-` */
function g7b_sn_doc(array $names): array
{
    $sections = [];
    foreach ($names as $i => $name) {
        $s = ['id' => 's'.($i + 1)];
        if ($name !== '-') {
            $s['name'] = $name;
        }
        $s['columns'] = [['id' => 'c'.($i + 1), 'blocks' => [['id' => 'b'.($i + 1), 'type' => 'text', 'props' => ['title' => '제목'.($i + 1)]]]]];
        $sections[] = $s;
    }

    return ['_meta' => ['version' => 2], 'sections' => $sections];
}

function g7b_sn_san(): PageSanitizer
{
    return new PageSanitizer(BlockRegistry::defaults());
}

/** @return list<string|null> each saved section's name (null = no key) */
function g7b_sn_names(?array $config): array
{
    return array_map(static fn (array $s): ?string => array_key_exists('name', $s) ? $s['name'] : null, $config['sections'] ?? []);
}

/** @return array{store: PageStore, editor: PageEditor, pub: PublishedPageService, drafts: DraftPageService, embeds: EmbedPageService, bundles: BundleStore, writer: PageWriter} */
function g7b_sn_env(): array
{
    G7bDb::reset();
    Cache::$store = [];
    $reg = BlockRegistry::defaults();
    $san = new PageSanitizer($reg);
    $store = new PageStore;
    $cache = new PageCache;
    $vb = new PageViewBuilder($reg);
    $pub = new PublishedPageService($store, $cache, $san, $vb);
    $bundles = new BundleStore;
    $inv = new PageInvalidator($cache);

    return ['store' => $store, 'editor' => new PageEditor($store, $san, $inv), 'pub' => $pub, 'drafts' => new DraftPageService($store, $san, $vb, $pub),
        'embeds' => new EmbedPageService($pub, new PageAccess($bundles)), 'bundles' => $bundles, 'writer' => new PageWriter($store, $inv)];
}

/** Marker text put in names, counted in public answers */
const G7B_SN_MARK = '섹션이름표식';

/** Dirty input name on the save paths and what it must become */
const G7B_SN_DIRTY = " <i>섹션이름표식</i>\n공지  ";
const G7B_SN_CLEAN = '섹션이름표식 공지';

T::case('섹션 이름 정제 — 태그·줄바꿈·탭·제어 문자·앞뒤 공백·30자(글자 단위)·빈 값이면 키 없음·글자 아닌 값', function (): void {
    $cases = [
        ['공지 영역', '공지 영역'],
        ['<b>공지</b> 영역', '공지 영역'],
        ['<script>x</script>이름', 'x이름'],
        ['<!-- 주석 -->이름', '이름'],
        ['1<2 그리고 3>2', '1<2 그리고 3>2'],
        ["첫 줄\n둘째 줄", '첫 줄 둘째 줄'],
        ["첫 줄\r\n\r\n둘째 줄", '첫 줄 둘째 줄'],
        ["탭\t사이", '탭 사이'],
        ["벨\x07소리\x7F", '벨소리'],
        ['   앞뒤 공백   ', '앞뒤 공백'],
        ['가운데    여러 칸', '가운데 여러 칸'],
        [str_repeat('가', 30), str_repeat('가', 30)],
        [str_repeat('가', 31), str_repeat('가', 30)],
        [str_repeat('😀', 31), str_repeat('😀', 30)],
        [str_repeat('é', 40), str_repeat('é', 30)],
        [str_repeat('가', 29).' 나', str_repeat('가', 29)],
        [123, '123'],
        [1.5, '1.5'],
        ['', null],
        ['    ', null],
        ["\n\t", null],
        ['<b></b>', null],
        [null, null],
        [true, null],
        [false, null],
        [['공지'], null],
        [['a' => 'b'], null],
    ];
    foreach ($cases as [$in, $want]) {
        $r = g7b_sn_san()->sanitize(['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'name' => $in, 'columns' => [['id' => 'c1', 'blocks' => []]]]]]);
        T::same(true, $r->ok, '저장 됨: '.json_encode($in, JSON_UNESCAPED_UNICODE));
        T::same([$want], g7b_sn_names($r->config), '정제: '.json_encode($in, JSON_UNESCAPED_UNICODE));
        T::same([], $r->notes, '이름 칸은 안내 없음(모르는 키로 버리지 않음): '.json_encode($in, JSON_UNESCAPED_UNICODE));
        if ($want !== null) {
            T::same(true, mb_strlen($want, 'UTF-8') <= 30, '30자 이하');
        }
    }
    $r = g7b_sn_san()->sanitize(['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'name' => str_repeat('😀', 31), 'columns' => [['id' => 'c1', 'blocks' => []]]]]]);
    T::same(30, mb_strlen((string) $r->config['sections'][0]['name'], 'UTF-8'), '다중 바이트 — 바이트가 아니라 글자로 자름');
});

T::case('섹션 이름 — 키 차례 id → name → settings → columns, 이름 없으면 세 키 그대로', function (): void {
    $r = g7b_sn_san()->sanitize(g7b_sn_doc(['이름', '-', '']));
    T::same(['id', 'name', 'settings', 'columns'], array_keys($r->config['sections'][0]), '이름 있는 섹션');
    T::same(['id', 'settings', 'columns'], array_keys($r->config['sections'][1]), '이름 키 없는 섹션');
    T::same(['id', 'settings', 'columns'], array_keys($r->config['sections'][2]), '빈 이름 — 키 없음');
    // the name goes in the input before the id: the output order is the sanitizer's, not the input's
    $doc = g7b_sn_doc(['-']);
    $doc['sections'][0] = ['columns' => $doc['sections'][0]['columns'], 'name' => '뒤에 온 이름', 'id' => 's1'];
    T::same(['id', 'name', 'settings', 'columns'], array_keys(g7b_sn_san()->sanitize($doc)->config['sections'][0]), '들어온 차례와 무관');
});

T::case('이름 없는 구성 — 정제 결과·저장 바이트가 이름 기능 전과 같다(다시 정제해도 같음)', function (): void {
    $plain = g7b_sn_san()->sanitize(g7b_sn_doc(['-', '-']))->config;
    $json = json_encode($plain, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::same(0, substr_count((string) $json, '"name"'), '이름 키 0');
    // the same layout with names, the names taken out again, is byte for byte the layout without names
    $named = g7b_sn_san()->sanitize(g7b_sn_doc(['가', '나']))->config;
    foreach ($named['sections'] as $i => $s) {
        unset($named['sections'][$i]['name']);
    }
    T::same($json, json_encode($named, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '이름만 다르다');
    T::same($json, json_encode(g7b_sn_san()->sanitize($plain)->config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '다시 정제해도 같은 바이트');
    $e = g7b_sn_env();
    $e['editor']->saveDraft('home', g7b_sn_doc(['-', '-']), 1);
    T::same($json, json_encode($e['store']->find('home', PageStore::STATUS_DRAFT)['config'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '저장된 초안 바이트 = 정제 결과');
    $e['editor']->publish('home', 1);
    $e['editor']->saveDraft('home', $e['store']->find('home', PageStore::STATUS_PUBLISHED)['config'], 1);
    T::same($json, json_encode($e['store']->find('home', PageStore::STATUS_DRAFT)['config'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '저장된 구성을 다시 저장해도 같은 바이트');
});

T::case('저장 경로 — 초안·바로 저장·발행·이력·되돌리기 모두 같은 정제(이름은 섹션을 따라감)', function (): void {
    $e = g7b_sn_env();
    $r = $e['editor']->saveDraft('home', g7b_sn_doc([G7B_SN_DIRTY, '-', '두번째']), 1);
    T::same(true, $r['ok'], '초안 저장');
    T::same([G7B_SN_CLEAN, null, '두번째'], g7b_sn_names($e['store']->find('home', PageStore::STATUS_DRAFT)['config']), '초안 — 정제된 이름');
    T::same(true, $e['editor']->publish('home', 1)['ok'], '발행');
    T::same([G7B_SN_CLEAN, null, '두번째'], g7b_sn_names($e['store']->find('home', PageStore::STATUS_PUBLISHED)['config']), '발행본 — 이름 그대로');
    // reordered sections: the names move with their sections
    $doc = g7b_sn_doc([G7B_SN_DIRTY, '-', '두번째']);
    $doc['sections'] = [$doc['sections'][2], $doc['sections'][0], $doc['sections'][1]];
    $d = $e['editor']->saveDirect('home', $doc, 1);
    T::same(true, $d['ok'], '바로 저장');
    $pubCfg = $e['store']->find('home', PageStore::STATUS_PUBLISHED)['config'];
    T::same(['두번째', G7B_SN_CLEAN, null], g7b_sn_names($pubCfg), '바로 저장 — 정제, 순서를 바꾸면 이름이 섹션을 따라감');
    T::same(['s3', 's1', 's2'], array_column($pubCfg['sections'], 'id'), '섹션 id 차례');
    $hist = $e['editor']->history('home');
    T::true($hist !== [], '이력 있음');
    $old = $e['store']->historyFind('home', (int) $hist[0]['id']);
    T::same([G7B_SN_CLEAN, null, '두번째'], g7b_sn_names($old['config'] ?? null), '이력 — 저장된 이름 그대로');
    $back = $e['editor']->restoreToDraft('home', (int) $hist[0]['id'], 1);
    T::same(true, $back['ok'], '되돌리기');
    T::same([G7B_SN_CLEAN, null, '두번째'], g7b_sn_names($e['store']->find('home', PageStore::STATUS_DRAFT)['config']), '되돌린 초안 — 이름 그대로');
});

T::case('저장 경로 — page-import 는 같은 정제, page-export 는 저장된 원문(이름 포함)', function (): void {
    $e = g7b_sn_env();
    $file = (string) tempnam(sys_get_temp_dir(), 'g7b');
    file_put_contents($file, json_encode(g7b_sn_doc([G7B_SN_DIRTY, '']), JSON_UNESCAPED_UNICODE));
    $cmd = new PageImportCommand;
    $cmd->g7bOptions = ['page' => 'embed-names', 'publish' => true];
    $cmd->g7bArguments = ['file' => $file];
    T::same(0, $cmd->handle(g7b_sn_san(), $e['writer'], $e['bundles']), '가져오기');
    unlink($file);
    T::same([G7B_SN_CLEAN, null], g7b_sn_names($e['store']->find('embed-names', PageStore::STATUS_PUBLISHED)['config'] ?? null), '가져오기 — 정제된 이름, 빈 이름은 키 없음');
    $out = new PageExportCommand;
    $out->g7bOptions = ['page' => 'embed-names', 'status' => 'published'];
    T::same(0, $out->handle($e['store'], new PageAccess($e['bundles'])), '내보내기');
    $line = (string) ($out->output->out->lines[0] ?? '');
    T::same([G7B_SN_CLEAN, null], g7b_sn_names(json_decode($line, true)), '내보내기 — 저장된 원문');
});

T::case('프리셋 슬롯 — 덮어쓰기는 이름을 담고, 적용하면 초안에 이름이 온다', function (): void {
    G7bDb::reset();
    $cfg = g7b_sn_san()->sanitize(g7b_sn_doc([G7B_SN_DIRTY, '-']))->config;
    (new PresetSlots)->save(3, $cfg, '소개', 'embed-about', 2, 1);
    T::same([G7B_SN_CLEAN, null], g7b_sn_names((new PresetSlots)->find(3)['page'] ?? null), '슬롯 — 이름 그대로');
    [$applier, $store] = g7b_slot_applier();
    $r = $applier->apply('home', '3', 1);
    T::same([true, 'preset-3'], [$r['ok'], $r['preset']], '적용');
    T::same([G7B_SN_CLEAN, null], g7b_sn_names($store->find('home', PageStore::STATUS_DRAFT)['config'] ?? null), '적용한 초안 — 이름 그대로');
});

T::case('공개 응답에 이름 0 — 페이지 API·초안 미리보기·템플릿 끼우기·덮어쓴 프리셋 미리보기, 화면 데이터는 이름 없을 때와 같다', function (): void {
    $e = g7b_sn_env();
    $e['bundles']->create('embed-a', 'A', 1);
    foreach (['home', 'embed-a'] as $key) {
        $e['editor']->saveDraft($key, g7b_sn_doc([G7B_SN_DIRTY, '-', '두번째'.G7B_SN_MARK]), 1);
        $e['editor']->publish($key, 1);
        $e['editor']->saveDraft($key, g7b_sn_doc([G7B_SN_DIRTY.'초안', '-', '-']), 1);
    }
    $views = [
        'page API home' => $e['pub']->view('home'),
        'draft preview' => $e['drafts']->view('home'),
        'embed' => $e['embeds']->view('embed-a'),
    ];
    (new PresetSlots)->save(2, g7b_sn_san()->sanitize(g7b_sn_doc([G7B_SN_DIRTY, '-']))->config, '소개', 'embed-about', 2, 1);
    $presets = new PresetPageService(new PresetRegistry(dirname(__DIR__, 2)), g7b_sn_san(), new PageViewBuilder(BlockRegistry::defaults()), new PresetSlots);
    $views['preset slot preview'] = $presets->resolve('2', true)['view'] ?? [];
    foreach ($views as $what => $v) {
        $json = (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        T::true(($v['has_sections'] ?? false) === true, $what.' — 그려짐');
        T::same(0, substr_count($json, G7B_SN_MARK), $what.' — 이름 글자 0');
        T::same(0, substr_count($json, '두번째'), $what.' — 이름 글자 0(둘째 이름)');
        foreach ($v['sections'] ?? [] as $i => $s) {
            T::same(false, array_key_exists('name', $s), $what.' — 섹션 '.$i.' 화면 데이터에 name 키 없음');
        }
    }
    // the screen data of a named layout is the screen data of the same layout without names
    $vb = new PageViewBuilder(BlockRegistry::defaults());
    $named = $vb->build(g7b_sn_san()->sanitize(g7b_sn_doc(['가', '나', '-']))->config, 5);
    $plain = $vb->build(g7b_sn_san()->sanitize(g7b_sn_doc(['-', '-', '-']))->config, 5);
    T::same(json_encode($plain), json_encode($named), '이름 유무와 무관하게 같은 화면 데이터');
});

T::case('공개 응답에 이름 0 — 봇 화면(홈 문맥)', function (): void {
    $e = g7b_sn_env();
    $e['editor']->saveDraft('home', g7b_sn_doc([G7B_SN_DIRTY, '-']), 1);
    $e['editor']->publish('home', 1);
    G7bRequest::$params = [];
    G7bRequest::$qs = null;
    $GLOBALS['g7b_app'][PublishedPageService::class] = $e['pub'];
    $GLOBALS['g7b_app'][PresetPageService::class] = new PresetPageService(new PresetRegistry(dirname(__DIR__, 2)), g7b_sn_san(), new PageViewBuilder(BlockRegistry::defaults()), new PresetSlots);
    $GLOBALS['g7b_app'][BlockDataService::class] = new class {
        public function fill(array $view, string $page, int $rev, bool $draft, Audience $aud, string $preset = '-'): array
        {
            return BlockDataService::strip($view);
        }

        public function blocksFailed(): bool
        {
            return false;
        }
    };
    $ctx = (new SeoHomeContextListener)->fill([], ['layoutName' => 'home']);
    unset($GLOBALS['g7b_app'][PresetPageService::class], $GLOBALS['g7b_app'][PublishedPageService::class], $GLOBALS['g7b_app'][BlockDataService::class]);
    $data = $ctx[SeoHomeContextListener::CONTEXT_KEY]['data'] ?? [];
    T::true(($data['has_sections'] ?? false) === true, '봇 문맥에 게시본');
    T::same(0, substr_count((string) json_encode($data, JSON_UNESCAPED_UNICODE), G7B_SN_MARK), '봇 문맥 — 이름 글자 0');
});

T::case('동봉 프리셋 파일 — 섹션 name 0, 프리셋 검사가 이름 있는 섹션을 잡는다', function (): void {
    $reg = new PresetRegistry(dirname(__DIR__, 2));
    foreach (PresetRegistry::IDS as $id) {
        $doc = json_decode((string) file_get_contents((string) $reg->path($id)), true);
        T::same([], PresetChecks::sectionNameProblems($doc['page'] ?? null), $id.' — 섹션 name 0');
    }
    T::same(['섹션 2: name 키'], PresetChecks::sectionNameProblems(g7b_sn_doc(['-', '이름'])), '이름 있는 섹션은 잡힘(빈 값도 키가 있으면)');
    T::same(['섹션 1: name 키'], PresetChecks::sectionNameProblems(g7b_sn_doc([''])), '빈 이름도 키가 있으면 잡힘');
    T::same([], PresetChecks::sectionNameProblems(['sections' => 'x']), '목록이 아니면 이 검사는 넘김(정제 검사가 잡음)');
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/scripts/check-presets.php');
    T::true(str_contains($src, 'PresetChecks::sectionNameProblems('), '프리셋 검사(--check)가 이 항목을 부름');
});
