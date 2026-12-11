<?php

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/PluginStubs.php';
require_once dirname(__DIR__, 2).'/plugin.php';

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PublishedPageService;

/*
 * The screen data cache keys carry an install generation (like the block data cache). At generation 0 they have no such
 * part (as in 0.11.0); install and "delete data too" move it on, so a reinstall within the cache lifetime never shows
 * what the previous install had published.
 * Helpers g7b_embed_env / g7b_embed_doc come from EmbedPublicTest.php (loaded first).
 */

T::case('generation 0 keeps the plain keys, a later generation adds :i<n>', function (): void {
    Cache::$store = [];
    $c = new PageCache;
    T::same(['gbuilder:page:home:current', 'gbuilder:page:home:w8:rev:3', 'gbuilder:page:embed-a:epoch'], [$c->pointerKey('home'), $c->dataKey('home', 3), $c->epochKey('embed-a')], 'generation 0 = plain keys');
    Cache::$store['gbuilder:page:home:current'] = 3;
    Cache::$store['gbuilder:page:home:w8:rev:3'] = ['revision' => 3, 'kept' => true];
    T::same(['revision' => 3, 'kept' => true], $c->data('home', (int) $c->pointer('home')), 'cache entry read at generation 0');
    Cache::$store[PageCache::GENERATION_KEY] = 2;
    $c2 = new PageCache;
    T::same(['gbuilder:page:home:i2:current', 'gbuilder:page:home:i2:w8:rev:3'], [$c2->pointerKey('home'), $c2->dataKey('home', 3)], 'generation 2');
    T::same(null, $c2->pointer('home'), 'generation 2 does not read the generation 0 pointer');
});

T::case('install gives back what the core\'s own install says', function (): void {
    $plugin = new Plugins\G7\Builder\Plugin;
    T::same(true, $plugin->install(), 'done');
    App\Extension\AbstractPlugin::$installs = false;
    try {
        T::same(false, $plugin->install(), 'a refusal is passed on');
    } finally {
        App\Extension\AbstractPlugin::$installs = true;
    }
});

T::case('uninstall with data, reinstall — the old published template is not shown', function (): void {
    [, $editor, $bundles, $pub] = g7b_embed_env();
    $bundles->create('embed-x', 'X', 1);
    $editor->saveDraft('embed-x', g7b_embed_doc('old'), 1);
    $editor->publish('embed-x', 1);
    T::same('old', $pub->view('embed-x')['sections'][0]['cols'][0]['blocks'][0]['title'] ?? null, 'published and cached');
    T::true(array_key_exists('gbuilder:page:embed-x:current', Cache::$store), 'pointer cached');

    $plugin = new Plugins\G7\Builder\Plugin;
    $dataGen = (int) (Cache::$store[BlockDataCache::GENERATION_KEY] ?? 0);
    $plugin->uninstallData();
    // the core dropped the tables; installing again starts from empty tables
    G7bDb::reset();
    T::same(true, $plugin->install(), 'install');
    T::same(2, Cache::$store[PageCache::GENERATION_KEY] ?? null, 'screen data generation moved on twice (delete data, install)');
    T::same($dataGen + 2, Cache::$store[BlockDataCache::GENERATION_KEY] ?? null, 'block data generation moved on too');
    T::true(array_key_exists('gbuilder:page:embed-x:current', Cache::$store), 'the old pointer is still in the cache (expires with its TTL)');

    $reg = BlockRegistry::defaults();
    $fresh = new PublishedPageService(new PageStore, new PageCache, new PageSanitizer($reg), new PageViewBuilder($reg));
    T::same(false, $fresh->view('embed-x')['has_sections'] ?? null, 'after reinstall: nothing published, the old screen data is not used');
});
