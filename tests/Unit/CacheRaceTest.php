<?php

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\View\PageCache;

/*
 * A reader that missed the pointer and read the old published row while a publish committed (and forgot the pointer) does
 * not put the old pointer back for a day. The bot home context works the preset out once.
 */

T::case('a forget between the reader\'s epoch read and its write keeps the pointer away', function (): void {
    $c = new PageCache;
    $c->forget('home');
    $epoch = $c->epoch('home');
    // a publish commits and forgets the pointer while the reader is reading the old row
    $c->forget('home');
    $c->putIfCurrent('home', $epoch, 3, ['revision' => 3]);
    T::same(null, $c->pointer('home'), 'old pointer not written back');
    T::same(null, $c->data('home', 3), 'nor the data (a template made again counts its revisions from 1 again)');
    // no forget in between: the pointer is written as before
    $epoch = $c->epoch('home');
    $c->putIfCurrent('home', $epoch, 4, ['revision' => 4]);
    T::same(4, $c->pointer('home'), 'pointer written');
    T::same(0, (new PageCache)->epoch('embed-never'), 'a page never forgotten: epoch 0');
});

T::case('a forget while the reader is writing takes back what it wrote', function (): void {
    foreach (['rev:3', ':current'] as $at) {
        Cache::$store = [];
        $c = new PageCache;
        // the change lands right before this key is written
        Cache::$fail = static function (string $op, string $key) use ($at): void {
            if ($op === 'put' && str_ends_with($key, $at)) {
                (new PageCache)->forget('home');
            }
        };
        try {
            $c->putIfCurrent('home', $c->epoch('home'), 3, ['revision' => 3]);
        } finally {
            Cache::$fail = null;
        }
        T::same([null, null], [$c->pointer('home'), $c->data('home', 3)], 'nothing of the old row is left, change at '.$at);
    }
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/View/PageCache.php');
    $body = substr($src, (int) strpos($src, 'public function forget('), 600);
    T::true(strpos($body, 'Cache::forever(') < strpos($body, 'Cache::forget('), 'the epoch moves on before the pointer goes');
    Cache::$store = [];
});

T::case('the published view reads the epoch before the database and writes through putIfCurrent', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/View/PublishedPageService.php');
    $epoch = strpos($src, '$epoch = $this->cache->epoch($pageKey);');
    $find = strpos($src, '$this->store->find($pageKey');
    T::true($epoch !== false && $find !== false && $epoch < $find, 'epoch read before the row read');
    T::same(2, substr_count($src, '$this->cache->putIfCurrent($pageKey, $epoch,'), 'both writes are conditional');
    T::same(0, substr_count($src, '$this->cache->put($pageKey'), 'no unconditional write left');
});

T::case('"signed in" for the block data cache reads the same current user as the core board service', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Data/BlockDataCache.php');
    T::same(1, substr_count($src, 'static fn (): bool => Auth::user() !== null'), 'Auth::user() (the default guard), as BoardService::getReadableActiveBoards');
    T::same(0, substr_count($src, 'Auth::check()'), 'no second way of asking');
});

T::case('the bot home context resolves a preset once', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Listeners/SeoHomeContextListener.php');
    T::same(1, substr_count($src, 'app(PresetPageService::class)->resolve('), 'one resolve()');
    T::same(0, substr_count($src, 'app(PresetPageService::class)->view(') + substr_count($src, '->cacheTag('), 'no second working out');
});
