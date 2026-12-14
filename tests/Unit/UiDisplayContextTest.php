<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';
require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

use G7BuilderDev\AdminLayoutGenerator;
use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * Display context of a template other than home (it sits in a page body): the hero title is drawn as h2.
 * 0.9.0: the 0.8.0 block of the "full" width in templates is gone — full (now the window width) is saved, copied,
 * restored and drawn in every template like in home.
 */

/** @return array<string, mixed> one section (width, hero heading) */
function g7b_dc_doc(string $width, string $heading = 'h1'): array
{
    return ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => ['width' => 'content'], 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => 'T']]]]]],
        ['id' => 's2', 'settings' => ['width' => $width], 'columns' => [['id' => 'c2', 'blocks' => [['id' => 'b2', 'type' => 'hero', 'props' => ['title' => 'H', 'heading' => $heading]]]]]],
    ]];
}

/** @return array<string, mixed> */
function g7b_dc_view(array $doc, ?bool $embed): array
{
    $config = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc)->config ?? [];
    $builder = new PageViewBuilder(BlockRegistry::defaults());

    return $embed === null ? $builder->build($config, 3) : $builder->build($config, 3, $embed);
}

T::case('표시 맥락 — 화면 데이터: 템플릿도 전체 폭은 전체 폭, 히어로 제목만 h2', function (): void {
    foreach ([['full', 'h1'], ['content', 'h2'], ['full', 'h2'], ['outer', 'h1']] as [$w, $h]) {
        $doc = g7b_dc_doc($w, $h);
        T::same(json_encode(g7b_dc_view($doc, null)), json_encode(g7b_dc_view($doc, false)), "홈(기본) = 홈(명시) {$w}/{$h}");
    }
    $home = g7b_dc_view(g7b_dc_doc('full', 'h1'), false);
    $emb = g7b_dc_view(g7b_dc_doc('full', 'h1'), true);
    // 0.9.0: a template inside a general page also carries the title-hiding mark on its section rows (setting on by default)
    $mark = ' '.PageViewBuilder::HIDE_TITLE;
    T::same($home['sections'][1]['row_class'].$mark, $emb['sections'][1]['row_class'], '템플릿 전체 폭 = 홈 전체 폭(사람)');
    T::same($home['sections'][1]['row_desktop_class'].$mark, $emb['sections'][1]['row_desktop_class'], '템플릿 전체 폭 = 홈 전체 폭(데스크톱)');
    foreach ($home['sections'] as $i => $sec) {
        foreach (['row_class', 'row_mobile_class', 'row_desktop_class'] as $k) {
            $home['sections'][$i][$k] = $sec[$k].$mark;
        }
    }
    T::same([false, true], [$emb['sections'][1]['cols'][0]['blocks'][0]['is_h1'], $emb['sections'][1]['cols'][0]['blocks'][0]['is_h2']], '템플릿 히어로 h2');
    T::same([true, false], [$home['sections'][1]['cols'][0]['blocks'][0]['is_h1'], $home['sections'][1]['cols'][0]['blocks'][0]['is_h2']], '홈 히어로 h1');
    $home['sections'][1]['cols'][0]['blocks'][0]['is_h1'] = false;
    $home['sections'][1]['cols'][0]['blocks'][0]['is_h2'] = true;
    T::same(json_encode($home), json_encode($emb), '달라지는 칸은 h2 표식과 제목 숨김 표식뿐');
});

T::case('표시 맥락 — 저장: 템플릿 폭 「전체」도 저장(0.8.0 막힘 없앰)', function (): void {
    G7bDb::reset();
    Cache::$store = [];
    (new BundleStore)->create('embed-a', '가', 1);
    $editor = new PageEditor(new PageStore, new PageSanitizer(BlockRegistry::defaults()), new PageInvalidator(new PageCache));
    $r = $editor->saveDraft('embed-a', g7b_dc_doc('full'), 1);
    T::same([true, []], [$r['ok'], $r['errors']], '템플릿 전체 폭 저장');
    T::same('full', (new PageStore)->find('embed-a', PageStore::STATUS_DRAFT)['config']['sections'][1]['settings']['width'] ?? null, '저장 값 그대로');
    T::same(true, $editor->saveDraft('home', g7b_dc_doc('full'), 1)['ok'], '홈 전체 폭 저장');
});

T::case('표시 맥락 — 연결: 공개 화면 데이터는 페이지 키로 맥락(히어로 단계)', function (): void {
    $root = dirname(__DIR__, 2);
    $pub = (string) file_get_contents($root.'/src/View/PublishedPageService.php');
    T::true(str_contains($pub, "\$this->builder->build(\$result->config, \$row['revision'], PageKeys::isEmbed(\$pageKey))"), '공개 화면 데이터는 페이지 키로 맥락');
});

T::case('표시 맥락 — 편집 화면: 히어로 제목 단계 안내', function (): void {
    $hero = g7b_uc_one('gbuilder-admin-hero-heading-note');
    T::same('$t:g7-builder.admin.hero_h2_note', $hero['text'] ?? null, '히어로 안내');
    T::same(g7b_open_if("{{blk.type === 'hero' && ".AdminLayoutGenerator::KEY." !== 'home'}}"), $hero['if'] ?? null, '홈 아닌 템플릿의 히어로에만');
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin'];
    $en = g7b_ub_json_file('resources/lang/en.json')['admin'];
    T::true(($ko['hero_h2_note'] ?? '') !== '' && ($en['hero_h2_note'] ?? '') !== '', 'hero_h2_note');
});
