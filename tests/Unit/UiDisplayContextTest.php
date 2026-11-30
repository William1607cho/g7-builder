<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';
require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

use G7BuilderDev\AdminLayoutGenerator;
use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\DisplayContext;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SectionSettings;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * 0.8.0 step 2 (part B): display context — the only public output change of this step. In a template that is not
 * home: (1) section width "full" cannot be chosen (editor option dimmed, the save check rejects it, automatic paths turn
 * it into the content width) and a stored "full" is drawn at the content width; (2) the hero title is drawn as h2.
 * Home output stays byte-identical.
 */

/** @return array<string, mixed> one section (width, hero heading) */
function g7b_dc_doc(string $width, string $heading = 'h1'): array
{
    return ['_meta' => ['version' => 1], 'sections' => [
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

T::case('080b 표시 맥락 — 순수 판정: 홈 아닌 템플릿의 폭 「전체」는 저장 거부·자동 경로는 본문 폭으로', function (): void {
    $cfg = g7b_dc_doc('full');
    T::same(['s2: '.DisplayContext::FULL_WIDTH_ERROR], DisplayContext::fullWidthErrors('embed-a', $cfg), '템플릿: s2 거부');
    T::same([], DisplayContext::fullWidthErrors('home', $cfg), '홈: 그대로');
    T::same([], DisplayContext::fullWidthErrors('embed-a', g7b_dc_doc('content')), '본문 폭: 그대로');
    $fixed = DisplayContext::contentWidthOnly('embed-a', $cfg);
    T::same('content', $fixed['sections'][1]['settings']['width'] ?? null, '자동 경로: 전체 → 본문');
    T::same($cfg['sections'][0], $fixed['sections'][0], '다른 섹션 그대로');
    T::same($cfg, DisplayContext::contentWidthOnly('home', $cfg), '홈은 바꾸지 않음');
    T::true(str_contains(DisplayContext::FULL_WIDTH_ERROR, '「전체」'), '거부 문구');
});

T::case('080b 표시 맥락 — 화면 데이터: 템플릿은 전체 폭 → 본문 폭, 히어로 제목 h2 / 홈은 바이트까지 그대로', function (): void {
    foreach ([['full', 'h1'], ['content', 'h2'], ['full', 'h2']] as [$w, $h]) {
        $doc = g7b_dc_doc($w, $h);
        T::same(json_encode(g7b_dc_view($doc, null)), json_encode(g7b_dc_view($doc, false)), "홈(기본) = 홈(명시) {$w}/{$h}");
    }
    $home = g7b_dc_view(g7b_dc_doc('full', 'h1'), false);
    T::true(str_contains($home['sections'][1]['row_class'], SectionSettings::WIDTH['full']), '홈 전체 폭 그대로');
    T::same([true, false], [$home['sections'][1]['cols'][0]['blocks'][0]['is_h1'], $home['sections'][1]['cols'][0]['blocks'][0]['is_h2']], '홈 히어로 h1 그대로');
    $emb = g7b_dc_view(g7b_dc_doc('full', 'h1'), true);
    T::same($emb['sections'][0]['row_class'], $emb['sections'][1]['row_class'], '템플릿 전체 폭 → 본문 폭(사람)');
    T::same($emb['sections'][0]['row_desktop_class'], $emb['sections'][1]['row_desktop_class'], '템플릿 전체 폭 → 본문 폭(데스크톱)');
    T::same([false, true], [$emb['sections'][1]['cols'][0]['blocks'][0]['is_h1'], $emb['sections'][1]['cols'][0]['blocks'][0]['is_h2']], '템플릿 히어로 h2');
    $plain = g7b_dc_view(g7b_dc_doc('content', 'h2'), true);
    $plainHome = g7b_dc_view(g7b_dc_doc('content', 'h2'), false);
    T::same(json_encode($plainHome), json_encode($plain), '템플릿이라도 전체 폭·h1 히어로가 없으면 같음');
    // only is_h1 / is_h2 and the row classes may differ
    $a = g7b_dc_view(g7b_dc_doc('full', 'h1'), false);
    $b = g7b_dc_view(g7b_dc_doc('full', 'h1'), true);
    $a['sections'][1]['row_class'] = $b['sections'][1]['row_class'];
    $a['sections'][1]['row_mobile_class'] = $b['sections'][1]['row_mobile_class'];
    $a['sections'][1]['row_desktop_class'] = $b['sections'][1]['row_desktop_class'];
    $a['sections'][1]['cols'][0]['blocks'][0]['is_h1'] = false;
    $a['sections'][1]['cols'][0]['blocks'][0]['is_h2'] = true;
    T::same(json_encode($a), json_encode($b), '달라지는 칸은 폭 클래스 3·제목 단계 2 뿐');
});

T::case('080b 표시 맥락 — 저장: 템플릿 폭 「전체」 거부(저장 안 함), 홈은 저장', function (): void {
    G7bDb::reset();
    Cache::$store = [];
    (new BundleStore)->create('embed-a', '가', 1);
    $editor = new PageEditor(new PageStore, new PageSanitizer(BlockRegistry::defaults()), new PageInvalidator(new PageCache));
    $r = $editor->saveDraft('embed-a', g7b_dc_doc('full'), 1);
    T::same(false, $r['ok'], '템플릿 거부');
    T::same(['s2: '.DisplayContext::FULL_WIDTH_ERROR], $r['errors'], '거부 문구(위치)');
    T::same(null, (new PageStore)->find('embed-a', PageStore::STATUS_DRAFT), '저장 안 함');
    T::same(true, $editor->saveDraft('embed-a', g7b_dc_doc('content'), 1)['ok'], '본문 폭은 저장');
    T::same(true, $editor->saveDraft('home', g7b_dc_doc('full'), 1)['ok'], '홈 전체 폭은 저장');
});

T::case('080b 표시 맥락 — 연결: 공개 화면 데이터·프리셋 적용·이력 되돌리기', function (): void {
    $root = dirname(__DIR__, 2);
    $pub = (string) file_get_contents($root.'/src/View/PublishedPageService.php');
    T::true(str_contains($pub, "\$this->builder->build(\$result->config, \$row['revision'], PageKeys::isEmbed(\$pageKey))"), '공개 화면 데이터는 페이지 키로 맥락');
    $preset = (string) file_get_contents($root.'/src/Support/PresetApplier.php');
    T::true(str_contains($preset, 'DisplayContext::contentWidthOnly($pageKey, '), '프리셋 적용은 본문 폭으로');
    $editor = (string) file_get_contents($root.'/src/Support/PageEditor.php');
    T::true(str_contains($editor, 'DisplayContext::fullWidthErrors($pageKey, $result->config)'), '초안 저장 검사');
    T::true(str_contains($editor, 'DisplayContext::contentWidthOnly($pageKey, $result->config)'), '이력 되돌리기는 본문 폭으로');
});

T::case('080b 표시 맥락 — 편집 화면: 홈 아닌 템플릿은 폭 「전체」 흐림 + 안내, 히어로 제목 단계 안내', function (): void {
    $width = g7b_uc_one('gbuilder-admin-f-section-width');
    $opts = $width['props']['options'] ?? [];
    T::same(['content', 'full'], array_column($opts, 'value'), '선택지');
    T::same('{{'.AdminLayoutGenerator::KEY." !== 'home'}}", $opts[1]['disabled'] ?? null, '홈 아니면 「전체」 흐림');
    T::same(false, array_key_exists('disabled', $opts[0]), '본문 폭은 늘');
    $hint = g7b_uc_one('gbuilder-admin-width-home-only');
    T::same('$t:g7-builder.admin.width_home_only', $hint['text'] ?? null, '안내');
    T::same('{{'.AdminLayoutGenerator::KEY." !== 'home'}}", $hint['if'] ?? null, '홈 아닌 템플릿에만');
    $hero = g7b_uc_one('gbuilder-admin-hero-heading-note');
    T::same('$t:g7-builder.admin.hero_h2_note', $hero['text'] ?? null, '히어로 안내');
    T::same("{{blk.type === 'hero' && ".AdminLayoutGenerator::KEY." !== 'home'}}", $hero['if'] ?? null, '홈 아닌 템플릿의 히어로에만');
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin'];
    $en = g7b_ub_json_file('resources/lang/en.json')['admin'];
    foreach (['width_home_only', 'hero_h2_note'] as $k) {
        T::true(($ko[$k] ?? '') !== '' && ($en[$k] ?? '') !== '', $k);
    }
});
