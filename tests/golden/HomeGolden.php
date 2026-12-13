<?php

/*
 * Home golden — gathers the public and admin service results of the `home` page key into one piece.
 *
 * Fixed in `home.json` (its `_about` entry names the code it was taken from); later versions must give the same bytes
 * (HomeGoldenTest). Controllers do not run in this test frame, so the services they call (published, draft and preset
 * screen data; the edit service's draft, save, publish, history, restore and discard; cache keys) are called in the
 * same order. Fake layouts only.
 */

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\DraftPageService;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PresetPageService;
use Plugins\G7\Builder\View\PublishedPageService;

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

/** Fake layout (one section — text, recent posts, spacer) */
function g7b_golden_doc(string $text): array
{
    return ['_meta' => ['version' => 1], 'sections' => [[
        'id' => 's1',
        'columns' => [['id' => 'c1', 'blocks' => [
            ['id' => 'b1', 'type' => 'text', 'props' => ['title' => '가짜 제목', 'body' => $text]],
            ['id' => 'b2', 'type' => 'recent', 'props' => []],
            ['id' => 'b3', 'type' => 'spacer', 'props' => []],
        ]]],
    ]]];
}

/** @return array<string, mixed> */
function g7b_home_golden(): array
{
    G7bDb::reset();
    Cache::$store = [];
    $reg = BlockRegistry::defaults();
    $san = new PageSanitizer($reg);
    $vb = new PageViewBuilder($reg);
    $store = new PageStore;
    $cache = new PageCache;
    $pub = new PublishedPageService($store, $cache, $san, $vb);
    $drafts = new DraftPageService($store, $san, $vb, $pub);
    $editor = new PageEditor($store, $san, new PageInvalidator($cache));
    $out = [];

    $out['public_empty'] = $pub->view('home');
    $out['public_draft_empty'] = $drafts->view('home');
    $out['admin_draft_empty'] = $editor->draft('home');
    $out['admin_save'] = $editor->saveDraft('home', g7b_golden_doc('첫 본문'), 7);
    $out['admin_draft_saved'] = $editor->draft('home');
    $out['public_draft'] = $drafts->view('home');
    $out['public_before_publish'] = $pub->view('home');
    $out['admin_publish'] = $editor->publish('home', 7);
    $out['public_published'] = $pub->view('home');
    $out['public_published_stripped'] = BlockDataService::strip($out['public_published']);
    $out['admin_draft_after_publish'] = $editor->draft('home');
    $editor->saveDraft('home', g7b_golden_doc('둘째 본문'), 8);
    $out['admin_publish_2'] = $editor->publish('home', 8);
    $out['public_published_2'] = $pub->view('home');
    $out['admin_history'] = $editor->history('home');
    $out['admin_restore'] = $editor->restoreToDraft('home', (int) ($out['admin_history'][0]['id'] ?? 0), 9);
    $out['admin_restore_missing'] = $editor->restoreToDraft('home', 999, 9);
    $out['admin_draft_restored'] = $editor->draft('home');
    $out['admin_discard'] = $editor->discardDraft('home');
    $out['admin_publish_no_draft'] = $editor->publish('home', 9);
    $out['public_preset'] = (new PresetPageService(new PresetRegistry, $san, $vb))->view('landing');
    $out['cache_keys'] = [
        $cache->pointerKey('home'),
        $cache->dataKey('home', 3),
        BlockDataCache::scopeKey('home', 3, false),
        BlockDataCache::scopeKey('home', 0, true, 'landing@x'),
    ];
    $keys = array_keys(Cache::$store);
    sort($keys);
    $out['cache_store_keys'] = $keys;
    $out['db'] = G7bDb::$tables;

    return $out;
}

function g7b_home_golden_json(): string
{
    return json_encode(g7b_home_golden(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
}
