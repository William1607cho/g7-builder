<?php

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\View\EmbedPageService;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PublishedPageService;

/*
 * 0.9.0: the visitor screen data follows a width change at once on both write paths — direct save and draft publish —
 * even while the screen data of the previous revision is cached (the data cache is keyed by revision; both paths move
 * the pointer). A draft save alone does not change the visitor screen.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

function g7b_fc_doc(string $width): array
{
    return ['_meta' => ['version' => 2], 'sections' => [['id' => 's', 'settings' => ['width' => $width], 'columns' => [['id' => 'c', 'blocks' => [
        ['id' => 'b', 'type' => 'grid', 'props' => ['items' => [['title' => 'a']], 'cols' => '4']],
    ]]]]]];
}

T::case('캐시 — 바로 편집 저장·초안 발행 모두 방문자 화면 데이터가 새 폭으로 바뀜(옛 판 데이터가 캐시에 있어도)', function (): void {
    G7bDb::reset();
    Cache::$store = [];
    $reg = BlockRegistry::defaults();
    $san = new PageSanitizer($reg);
    $cache = new PageCache;
    $pub = new PublishedPageService(new PageStore, $cache, $san, new PageViewBuilder($reg));
    $bundles = new BundleStore;
    $embeds = new EmbedPageService($pub, new PageAccess($bundles));
    $editor = new PageEditor(new PageStore, $san, new PageInvalidator($cache));
    $row = static fn (): string => (string) ($embeds->view('embed-w')['sections'][0]['row_class'] ?? '');

    $bundles->create('embed-w', 'W', 1);
    $editor->saveDraft('embed-w', g7b_fc_doc('outer'), 1);
    $editor->publish('embed-w', 1);
    T::true(str_contains($row(), 'gbuilder-w-outer'), '게시본 와이드');
    T::true(str_contains($row(), 'gbuilder-w-outer'), '두 번째 읽기(캐시)도 와이드');

    // draft save only: the visitor screen does not change
    $editor->saveDraft('embed-w', g7b_fc_doc('full'), 1);
    T::true(str_contains($row(), 'gbuilder-w-outer'), '초안 저장만 — 방문자 화면 그대로');

    // direct save: the published layout changes at once
    $saved = $editor->saveDirect('embed-w', g7b_fc_doc('full'), 1);
    T::true($saved['ok'], '바로 편집 저장');
    T::true(str_contains($row(), 'gbuilder-w-full'), '바로 편집 저장 뒤 전체 폭');
    T::same($saved['revision'], $embeds->view('embed-w')['revision'], '화면 데이터 판 = 저장한 판');

    // draft edit → publish
    $editor->saveDraft('embed-w', g7b_fc_doc('content'), 1);
    T::true(str_contains($row(), 'gbuilder-w-full'), '초안 저장만 — 그대로');
    $published = $editor->publish('embed-w', 1);
    T::true($published['ok'], '초안 발행');
    T::true(str_contains($row(), 'gbuilder-w-content'), '초안 발행 뒤 본문 폭');
    T::same($published['revision'], $embeds->view('embed-w')['revision'], '화면 데이터 판 = 발행한 판');
});
