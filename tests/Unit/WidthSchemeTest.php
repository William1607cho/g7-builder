<?php

use Plugins\G7\Builder\Import\HomeWidgetsConverter;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\FieldSanitizer;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SchemaMigrator;
use Plugins\G7\Builder\Schema\SectionSettings;
use Plugins\G7\Builder\Schema\WidthScheme;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageEditor;

/*
 * 0.9.0 width scheme: three widths — full (window 100%), outer (new, "wide", up to 1216px), content (up to 896px) —
 * and the inner content width of a full section. Layouts of schema 1 are upgraded when read: in home, the
 * content width (drawn 1216px there until now) becomes outer so home looks the same; templates other than home keep
 * content; full keeps its stored value. Saving writes schema 2. No database rewrite.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

/** @return array<string, mixed> schema-1 layout with one section per width value given (null = no width key) */
function g7b_ws_doc(array $widths, int $version = 1): array
{
    $sections = [];
    foreach ($widths as $i => $w) {
        $settings = $w === null ? ['padding' => 'sm'] : ['padding' => 'sm', 'width' => $w];
        $sections[] = ['id' => 's'.($i + 1), 'settings' => $settings, 'columns' => [['id' => 'c'.($i + 1), 'blocks' => [['id' => 'b'.($i + 1), 'type' => 'text', 'props' => ['title' => 'T'.$i]]]]]];
    }

    return ['_meta' => ['version' => $version], 'sections' => $sections];
}

/** @return list<string|null> */
function g7b_ws_widths(?array $config): array
{
    return array_map(static fn (array $s): ?string => $s['settings']['width'] ?? null, $config['sections'] ?? []);
}

function g7b_ws_sanitizer(): PageSanitizer
{
    return new PageSanitizer(BlockRegistry::defaults());
}

T::case('폭 체계 — 세 폭·안쪽 내용 폭 칸 선언', function (): void {
    T::same(['full', 'outer', 'content'], array_keys(SectionSettings::WIDTH), '폭 저장 값 셋(넓은 것부터, wide 다시 쓰지 않음)');
    T::same(false, isset(SectionSettings::WIDTH['wide']), 'wide 없음');
    T::same('content', SectionSettings::DEFAULT_WIDTH, '기본 폭');
    T::same(['outer', 'content', 'full'], SectionSettings::INNER_WIDTHS, '안쪽 내용 폭 선택지(와이드 기본)');
    T::same(['kind' => 'enum', 'values' => SectionSettings::INNER_WIDTHS, 'default' => 'outer', 'on_if' => ['width', 'full']], SectionSettings::fields()['inner_width'] ?? null, '안쪽 내용 폭 칸(전체 폭일 때만)');
    T::true(in_array('inner_width', SectionSettings::OPTIONAL, true), '안쪽 내용 폭은 선택 칸(없는 구성은 바이트 그대로)');
    T::same(2, SchemaMigrator::CURRENT, '스키마 판 2');
    T::same('outer', FieldSanitizer::sanitizeAll(SectionSettings::fields(), ['width' => 'outer'])['width'], 'outer 허용');
    foreach (['wide', 'narrow', 'normal', 'huge', '', null, 3] as $old) {
        T::same('content', FieldSanitizer::sanitizeAll(SectionSettings::fields(), ['width' => $old])['width'], '옛 값·밖 값 → content: '.json_encode($old));
    }
    foreach (['outer', 'content', 'full'] as $in) {
        T::same($in, FieldSanitizer::sanitizeAll(SectionSettings::fields(), ['inner_width' => $in])['inner_width'], '안쪽 폭 '.$in);
    }
    T::same('outer', FieldSanitizer::sanitizeAll(SectionSettings::fields(), ['inner_width' => 'wide'])['inner_width'], '안쪽 폭 밖 값 → outer');
});

T::case('판 1 → 2 (순수) — 홈만 content·폭 없음 → outer, 나머지 그대로', function (): void {
    $doc = g7b_ws_doc(['content', 'full', null, 'wide', 'narrow', 'normal']);
    T::same(['outer', 'full', 'outer', 'wide', 'narrow', 'normal'], g7b_ws_widths(WidthScheme::upgrade($doc, 'home')), '홈');
    T::same(['content', 'full', null, 'wide', 'narrow', 'normal'], g7b_ws_widths(WidthScheme::upgrade($doc, 'embed-a')), '홈 아닌 템플릿 그대로');
    T::same($doc, WidthScheme::upgrade($doc, null), '맥락 없음(프리셋 파일 등) 그대로');
    T::same($doc, WidthScheme::upgrade($doc, 'preset-1'), '페이지 키가 아니면 그대로');
    $odd = ['_meta' => ['version' => 1], 'sections' => ['x', ['settings' => 'y'], ['id' => 's']]];
    T::same(['_meta' => ['version' => 1], 'sections' => ['x', ['settings' => 'y'], ['id' => 's', 'settings' => ['width' => 'outer']]]], WidthScheme::upgrade($odd, 'home'), '객체 아닌 섹션·설정은 손대지 않음, 설정 없는 섹션은 outer');
    T::same(['_meta' => ['version' => 1], 'sections' => 'x'], WidthScheme::upgrade(['_meta' => ['version' => 1], 'sections' => 'x'], 'home'), '섹션 목록이 아니면 그대로(정제기가 거부)');
});

T::case('읽을 때 변환 — 정제기: 판 1 홈 content → outer, 템플릿 content 그대로, full 그대로, 판 2 로 기록', function (): void {
    $doc = g7b_ws_doc(['content', 'full', null, 'wide']);
    $home = g7b_ws_sanitizer()->sanitize($doc, 'home');
    T::true($home->ok, '홈 정제 성공');
    T::same(['outer', 'full', 'outer', 'content'], g7b_ws_widths($home->config), '홈: content·없음 → outer, full 그대로, 옛 wide → content(지금처럼)');
    T::same(['version' => 2], $home->config['_meta'], '판 2');
    $emb = g7b_ws_sanitizer()->sanitize($doc, 'embed-a');
    T::same(['content', 'full', 'content', 'content'], g7b_ws_widths($emb->config), '템플릿: 바꾸지 않음');
    T::same(['content', 'full', 'content', 'content'], g7b_ws_widths(g7b_ws_sanitizer()->sanitize($doc)->config), '맥락 없음 = 바꾸지 않음');
    // 판 2 구성은 다시 바꾸지 않는다(홈에 새로 고른 본문 폭)
    $v2 = g7b_ws_sanitizer()->sanitize(g7b_ws_doc(['content', 'outer'], 2), 'home');
    T::same(['content', 'outer'], g7b_ws_widths($v2->config), '판 2 홈 content 는 그대로');
    // 멱등 — 같은 구성을 두 번 변환해도 같다
    $again = g7b_ws_sanitizer()->sanitize($home->config, 'home');
    T::same($home->config, $again->config, '두 번 정제해도 같음(홈)');
    T::same($emb->config, g7b_ws_sanitizer()->sanitize($emb->config, 'embed-a')->config, '두 번 정제해도 같음(템플릿)');
    T::same([], $home->notes, '경고 없음');
    T::same(false, array_key_exists('inner_width', $home->config['sections'][1]['settings']), '안쪽 폭 칸 없는 구성에 덧붙이지 않음');
    $full = g7b_ws_sanitizer()->sanitize(['_meta' => ['version' => 2], 'sections' => [['id' => 's', 'settings' => ['width' => 'full', 'inner_width' => 'full'], 'columns' => [['blocks' => []]]]]]);
    T::same('full', $full->config['sections'][0]['settings']['inner_width'] ?? null, '안쪽 폭 값 유지');
});

T::case('저장 경로 — 판 2 로 기록, 홈 아닌 템플릿의 전체 폭 저장 허용', function (): void {
    G7bDb::reset();
    (new BundleStore)->create('embed-a', '가', 1);
    $store = new PageStore;
    $editor = new PageEditor($store, g7b_ws_sanitizer(), new G7bBackupInvalidator);
    $r = $editor->saveDraft('home', g7b_ws_doc(['content']), 1);
    T::true($r['ok'], '홈 초안 저장');
    T::same(['outer'], g7b_ws_widths($store->find('home', PageStore::STATUS_DRAFT)['config']), '저장된 초안: 변환된 값');
    T::same(2, $store->find('home', PageStore::STATUS_DRAFT)['config']['_meta']['version'], '저장된 초안: 판 2');
    $rows = array_values(array_filter(G7bDb::$tables['builder_pages'], static fn (array $x): bool => $x['page_key'] === 'home' && $x['status'] === 'draft'));
    T::same(2, (int) $rows[0]['schema_version'], '판 칸 2');
    T::true($editor->saveDraft('embed-a', g7b_ws_doc(['full'], 2), 1)['ok'], '템플릿 전체 폭 저장 허용');
    T::same(['full'], g7b_ws_widths($store->find('embed-a', PageStore::STATUS_DRAFT)['config']), '템플릿 전체 폭 그대로 저장');
    T::true($editor->saveDirect('embed-a', g7b_ws_doc(['full', 'outer'], 2), 1)['ok'], '템플릿 바로 저장 전체 폭 허용');
});

T::case('읽기 경로 — 게시본·초안·바로 편집·초안 복사·이력 되돌리기·게시', function (): void {
    G7bDb::reset();
    (new BundleStore)->create('embed-a', '가', 1);
    $store = new PageStore;
    // 0.8.0 이 저장한 그대로(판 1)의 줄
    $store->publish('home', g7b_ws_doc(['content', 'full']), 1, 1);
    $store->publish('embed-a', g7b_ws_doc(['content', 'full']), 1, 1);
    $editor = new PageEditor($store, g7b_ws_sanitizer(), new G7bBackupInvalidator);
    T::same(['outer', 'full'], g7b_ws_widths($editor->editing('home', 'direct')['config']), '바로 편집(게시본) 홈');
    T::same(['content', 'full'], g7b_ws_widths($editor->editing('embed-a', 'direct')['config']), '바로 편집(게시본) 템플릿 — 전체 폭 그대로');
    T::same(['outer', 'full'], g7b_ws_widths($editor->draft('home')['config']), '초안 없음 → 게시본(홈)');
    T::true($editor->copyToDraft('embed-a', 1)['ok'], '초안 복사');
    T::same(['content', 'full'], g7b_ws_widths($editor->draft('embed-a')['config']), '복사한 초안 — 템플릿 전체 폭 그대로(본문 폭으로 바꾸지 않음)');
    $store->saveDraft('home', g7b_ws_doc(['content']), 1, 1);
    T::same(['outer'], g7b_ws_widths($editor->draft('home')['config']), '판 1 초안(홈)');
    T::true($editor->publish('home', 1)['ok'], '게시');
    T::same(['outer'], g7b_ws_widths($store->find('home', PageStore::STATUS_PUBLISHED)['config']), '게시본: 변환된 값');
    T::same(2, $store->find('home', PageStore::STATUS_PUBLISHED)['config']['_meta']['version'], '게시본: 판 2');
    // 이력: 판 1 게시본이 이력으로 갔다 → 되돌리기
    $hist = $store->historyList('home');
    T::true($hist !== [], '이력 있음');
    $restored = $editor->restoreToDraft('home', (int) $hist[0]['id'], 1);
    T::true($restored['ok'], '되돌리기');
    T::same(['outer', 'full'], g7b_ws_widths($store->find('home', PageStore::STATUS_DRAFT)['config']), '되돌린 초안: 판 1 이력 → 홈 변환');
    $store->publish('embed-a', g7b_ws_doc(['full']), 1, 1);
    $eh = $store->historyList('embed-a');
    $editor->restoreToDraft('embed-a', (int) $eh[0]['id'], 1);
    T::same(['content', 'full'], g7b_ws_widths($store->find('embed-a', PageStore::STATUS_DRAFT)['config']), '템플릿 이력 되돌리기 — 전체 폭 그대로');
});

T::case('읽기 경로 — 화면 데이터·초안 미리보기·상태·가져오기는 페이지 키를 맥락으로', function (): void {
    $root = dirname(__DIR__, 2);
    $need = [
        'src/View/PublishedPageService.php' => '$this->sanitizer->sanitize($row[\'config\'], $pageKey)',
        'src/View/DraftPageService.php' => '$this->sanitizer->sanitize($row[\'config\'], $pageKey)',
        'src/Support/DraftStatus.php' => '$this->sanitizer->sanitize($row[\'config\'], $pageKey)',
        'src/Console/Commands/PageImportCommand.php' => '$sanitizer->sanitize($doc, $page)',
        'src/Http/Controllers/Admin/PresetAdminController.php' => '$sanitizer->sanitize($saved[\'config\'], $page)',
    ];
    foreach ($need as $file => $needle) {
        T::true(str_contains((string) file_get_contents($root.'/'.$file), $needle), $file.' — 페이지 키 맥락');
    }
    foreach (['src/Support/PageEditor.php', 'src/Support/PresetApplier.php', 'src/View/PageViewBuilder.php'] as $file) {
        T::same(false, str_contains((string) file_get_contents($root.'/'.$file), 'DisplayContext'), $file.' — 0.8.0 전체 폭 막힘 없음');
    }
    T::same(false, is_file($root.'/src/Schema/DisplayContext.php'), '막힘 클래스 지움');
    // every one-argument sanitize() call is listed here with its reason; any other one is a read path without context
    $allowed = [
        'src/Import/HomeWidgetsImporter.php' => 1, // converter output, already the current schema
        'src/Import/ImportDefaults.php' => 1,      // same
        'src/Schema/HtmlCleaner.php' => 1,         // another sanitizer (HTML), not a layout
    ];
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src')) as $f) {
        if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
            $text = (string) file_get_contents($f->getPathname());
            // one argument: no comma outside nested (balanced) parentheses
            $n = preg_match_all('/->sanitize\((?:[^(),]|(\((?:[^()]|(?1))*\)))*\)/', $text);
            if ($n > 0) {
                $found[substr($f->getPathname(), strlen($root) + 1)] = $n;
            }
        }
    }
    ksort($found);
    T::same($allowed, $found, '맥락 없이(인자 하나로) 정제하는 곳 = 허용 목록뿐');
});

T::case('프리셋 — 기본 4종은 판 2(와이드), 판 1 슬롯은 출처 맥락으로 변환', function (): void {
    $files = new PresetRegistry(dirname(__DIR__, 2));
    foreach (PresetRegistry::IDS as $id) {
        $page = $files->get($id)['page'];
        T::same(2, $page['_meta']['version'] ?? null, $id.' 판 2');
        T::same(false, in_array('content', g7b_ws_widths($page), true), $id.' — 본문 폭 없음(옛 홈 1216 = 와이드)');
    }
    $landing = $files->get('landing')['page']['sections'][0]['settings'];
    T::same(['full', 'outer'], [$landing['width'] ?? null, $landing['inner_width'] ?? null], '랜딩형 첫 섹션 — 전체 폭 + 안쪽 와이드');

    G7bDb::reset();
    (new BundleStore)->create('embed-a', '가', 1);
    [$applier, $store] = g7b_slot_applier();
    // 0.8.0 이 덮어쓴 슬롯(판 1, 홈에서 옴)
    (new PresetSlots)->save(2, g7b_ws_doc(['content', 'full']), '', 'home', 1, 1);
    T::true($applier->apply('embed-a', '2', 1)['ok'], '판 1 홈 슬롯을 템플릿에 적용');
    T::same(['outer', 'full'], g7b_ws_widths($store->find('embed-a', PageStore::STATUS_DRAFT)['config']), '홈에서 온 판 1 슬롯 → 와이드, 전체 폭 그대로');
    (new PresetSlots)->save(3, g7b_ws_doc(['content']), '소개', 'embed-b', 1, 1);
    $applier->apply('home', '3', 1);
    T::same(['content'], g7b_ws_widths($store->find('home', PageStore::STATUS_DRAFT)['config']), '템플릿에서 온 판 1 슬롯 → 그대로');
    $applier->apply('embed-a', 'landing', 1);
    T::same('full', $store->find('embed-a', PageStore::STATUS_DRAFT)['config']['sections'][0]['settings']['width'] ?? null, '템플릿에 랜딩형 적용 — 전체 폭 그대로');
});

T::case('편집 화면 — 저장 본문은 지금 판(2): 홈에서 새로 고른 본문 폭은 본문 폭으로 저장', function (): void {
    $layout = (string) file_get_contents(dirname(__DIR__, 2).'/resources/layouts/admin/builder_page.json');
    T::same(0, preg_match_all('/"_meta":\s*\{\s*"version":\s*1\s*\}/', $layout), '판 1 을 보내는 곳 0');
    T::true(preg_match_all('/"_meta":\s*\{\s*"version":\s*2\s*\}/', $layout) >= 3, '바로 저장·초안 저장·빈 구성 기본값 = 판 2');
    G7bDb::reset();
    $store = new PageStore;
    $editor = new PageEditor($store, g7b_ws_sanitizer(), new G7bBackupInvalidator);
    T::true($editor->saveDraft('home', g7b_ws_doc(['content', 'outer', 'full'], 2), 1)['ok'], '홈 판 2 저장');
    T::same(['content', 'outer', 'full'], g7b_ws_widths($store->find('home', PageStore::STATUS_DRAFT)['config']), '홈 판 2 본문 폭은 그대로');
    T::true($editor->saveDirect('home', g7b_ws_doc(['content'], 2), 1)['ok'], '홈 판 2 바로 저장');
    T::same(['content'], g7b_ws_widths($store->find('home', PageStore::STATUS_PUBLISHED)['config']), '바로 저장도 본문 폭 그대로');
});

T::case('덮어쓴 슬롯 미리보기·초안 상태 — 판 1 슬롯은 출처 맥락, 판 1 게시본과 같은 판 2 초안은 같음', function (): void {
    G7bDb::reset();
    $reg = BlockRegistry::defaults();
    (new PresetSlots)->save(1, g7b_ws_doc(['content']), '', 'home', 1, 1);
    (new PresetSlots)->save(2, g7b_ws_doc(['content']), '소개', 'embed-b', 1, 1);
    $svc = new \Plugins\G7\Builder\View\PresetPageService(new PresetRegistry(dirname(__DIR__, 2)), g7b_ws_sanitizer(), new \Plugins\G7\Builder\View\PageViewBuilder($reg), new PresetSlots);
    $home = $svc->view('1', true);
    $emb = $svc->view('2', true);
    T::true($home !== null && $emb !== null, '미리보기 둘');
    T::same(\Plugins\G7\Builder\Schema\SectionSettings::WIDTH_DESKTOP['outer'].' '.\Plugins\G7\Builder\Schema\SectionSettings::PADDING['sm'], $home['sections'][0]['row_desktop_class'] ?? null, '홈에서 온 판 1 슬롯 미리보기 = 와이드');
    T::same(\Plugins\G7\Builder\Schema\SectionSettings::WIDTH_DESKTOP['content'].' '.\Plugins\G7\Builder\Schema\SectionSettings::PADDING['sm'], $emb['sections'][0]['row_desktop_class'] ?? null, '템플릿에서 온 판 1 슬롯 미리보기 = 본문 폭');

    G7bDb::reset();
    $store = new PageStore;
    $editor = new PageEditor($store, g7b_ws_sanitizer(), new G7bBackupInvalidator);
    $store->publish('home', g7b_ws_doc(['content']), 1, 1);
    $rev = $store->find('home', PageStore::STATUS_PUBLISHED)['revision'];
    // the editor saves what it was shown (schema 2, outer) based on the published revision
    T::true($editor->saveDraft('home', g7b_ws_sanitizer()->sanitize(g7b_ws_doc(['content']), 'home')->config, 1, $rev)['ok'], '보인 그대로 초안 저장');
    T::same(false, $editor->editing('home', 'draft')['draft_pending'], '판 1 게시본 = 판 2 초안(내용 같음) → 같음');
    T::same(['source' => 'draft', 'same_as_published' => true], $editor->listStatus('home'), '목록 상태도 같음');
});

T::case('홈 위젯 가져오기 — 홈 기본 폭은 와이드(옛 홈 본문 폭 1216 그대로)', function (): void {
    T::same('outer', HomeWidgetsConverter::SECTION_SETTINGS['width'], '가져오기 섹션 폭');
    $doc = HomeWidgetsConverter::convert(['state' => 'ok', 'extra_sections' => 0, 'sections' => []])['doc'];
    T::same(2, $doc['_meta']['version'], '가져오기 판 2');
});
