<?php

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PresetPageService;

/*
 * The public preset preview (?preset=<id>, and a slot number answered with its bundled default) keeps its screen
 * data in a short cache keyed by the preset file's content hash and the screen data shape marker. An overwritten slot
 * (builder permission only) is not cached.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

/** A plugin root copy under /tmp holding only the preset files (so a test can change one) */
function g7b_preset_root(): string
{
    $root = sys_get_temp_dir().'/g7b-preset-'.getmypid();
    @mkdir($root.'/resources/presets', 0700, true);
    foreach (['community', 'magazine', 'landing', 'portfolio'] as $id) {
        copy(dirname(__DIR__, 2).'/resources/presets/'.$id.'.json', $root.'/resources/presets/'.$id.'.json');
    }

    return $root;
}

function g7b_preset_service(string $root): PresetPageService
{
    return new PresetPageService(new PresetRegistry($root), new PageSanitizer(BlockRegistry::defaults()), new PageViewBuilder(BlockRegistry::defaults()), new PresetSlots);
}

T::case('public preset preview: drawn once, then served from the cache under the content hash', function (): void {
    Cache::$store = [];
    G7bDb::reset();
    $root = g7b_preset_root();
    $first = g7b_preset_service($root)->resolve('landing');
    $tag = (new PresetRegistry($root))->cacheTag('landing');
    $key = 'gbuilder:preset:'.PageCache::VIEW_SCHEME.':'.$tag;
    T::true(is_array(Cache::$store[$key] ?? null), 'screen data cached under the content hash key');
    T::same($first['view'], Cache::$store[$key], 'cached value = the drawn view');
    Cache::$store[$key] = ['has_sections' => true, 'revision' => 0, 'sections' => [], 'is_preset' => true, 'preset' => 'landing', 'mark' => 'cached'];
    $again = g7b_preset_service($root)->resolve('landing');
    T::same('cached', $again['view']['mark'] ?? null, 'second request reads the cache (no new drawing)');
    T::same(['tag' => $tag, 'modified' => false], ['tag' => $again['tag'], 'modified' => $again['modified']], 'same tag, not modified');
    $slot = g7b_preset_service($root)->resolve('2');
    $mtag = (new PresetRegistry($root))->cacheTag('magazine');
    T::same($mtag, $slot['tag'], 'slot 2 without permission = the magazine default (its tag)');
    T::true(is_array(Cache::$store['gbuilder:preset:'.PageCache::VIEW_SCHEME.':'.$mtag] ?? null), 'slot 2 default cached under the magazine key');
});

T::case('public preset preview: a changed preset file gets a new key (old cache not used)', function (): void {
    Cache::$store = [];
    G7bDb::reset();
    $root = g7b_preset_root();
    $old = (new PresetRegistry($root))->cacheTag('landing');
    Cache::$store['gbuilder:preset:'.PageCache::VIEW_SCHEME.':'.$old] = ['mark' => 'old'];
    $doc = json_decode((string) file_get_contents($root.'/resources/presets/landing.json'), true);
    $doc['description'] = ($doc['description'] ?? '').' changed';
    file_put_contents($root.'/resources/presets/landing.json', json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $new = (new PresetRegistry($root))->cacheTag('landing');
    T::true($new !== $old, 'content hash changed');
    $v = g7b_preset_service($root)->resolve('landing');
    T::same(null, $v['view']['mark'] ?? null, 'drawn again, not the old cache');
    T::true(is_array(Cache::$store['gbuilder:preset:'.PageCache::VIEW_SCHEME.':'.$new] ?? null), 'stored under the new key');
});

T::case('public preset preview: an overwritten slot (builder permission) is not cached', function (): void {
    Cache::$store = [];
    G7bDb::reset();
    $root = g7b_preset_root();
    $doc = json_decode((string) file_get_contents($root.'/resources/presets/landing.json'), true);
    G7bDb::insert('builder_pages', ['page_key' => 'preset-2', 'status' => PresetSlots::STATUS, 'schema_version' => 2, 'revision' => 0,
        'config' => json_encode(['page' => $doc['page'], 'from' => 'home'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_by' => 1]);
    $r = g7b_preset_service($root)->resolve('2', true);
    $keys = array_filter(array_keys(Cache::$store), static fn (string $k): bool => str_starts_with($k, 'gbuilder:preset:'));
    T::same([], array_values($keys), 'no preset cache key written for the privileged path ('.($r['modified'] ?? false ? 'modified' : 'default').')');
});

T::case('public preset preview: cache time is short', function (): void {
    T::true(PageCache::PRESET_TTL_SECONDS > 0 && PageCache::PRESET_TTL_SECONDS <= 600, 'preset cache 10 minutes at most');
});
