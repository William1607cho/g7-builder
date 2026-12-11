<?php

require_once dirname(__DIR__).'/stubs/ConsoleStubs.php';
require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

use Illuminate\Support\Facades\DB;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\Invalidator;
use Plugins\G7\Builder\Support\PageWriter;

/*
 * page-import clears the caches **after the write commits** (the same order as 0.6.3). Cleared inside an open
 * transaction, a request arriving before the commit would fill the cache pointer again with the old published layout.
 */

/** Fake that records the transaction depth at the moment of each clear */
final class G7bDepthInvalidator implements Invalidator
{
    /** @var list<string> */
    public array $calls = [];

    public function published(string $pageKey): void
    {
        $this->calls[] = 'published:'.$pageKey.'@'.DB::$depth;
    }

    public function draftChanged(string $pageKey): void
    {
        $this->calls[] = 'draft:'.$pageKey.'@'.DB::$depth;
    }
}

T::case('page-import clears the caches after the commit: home, a template that exists, a new one', function (): void {
    G7bDb::reset();
    $inv = new G7bDepthInvalidator;
    $bundles = new BundleStore;
    $bundles->create('embed-old', 'old', null);
    $writer = new PageWriter(new PageStore, $inv);
    $san = new Plugins\G7\Builder\Schema\PageSanitizer(Plugins\G7\Builder\Schema\BlockRegistry::defaults());
    $f = (string) tempnam(sys_get_temp_dir(), 'g7b');
    file_put_contents($f, json_encode(['_meta' => ['version' => 1], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => [['id' => 'b', 'type' => 'text', 'props' => ['title' => 't']]]]]]]]));
    foreach ([['home', true], ['embed-old', true], ['embed-new', true], ['home', false]] as [$page, $publish]) {
        $cmd = new Plugins\G7\Builder\Console\Commands\PageImportCommand;
        $cmd->g7bOptions = ['page' => $page, 'publish' => $publish];
        $cmd->g7bArguments = ['file' => $f];
        $inv->calls = [];
        T::same(0, $cmd->handle($san, $writer, $bundles), $page.': 종료 코드 0');
        T::same([($publish ? 'published:' : 'draft:').$page.'@0'], $inv->calls, $page.($publish ? ' --publish' : '').': 무효화는 커밋 뒤 한 번');
    }
    unlink($f);
});

T::case('a new template starts empty: rows left under its key go when it is made, other keys stay', function (): void {
    G7bDb::reset();
    $now = '2026-11-27 12:00:00';
    // as if a write overlapping a delete had left it: a key with a published row and history but no record row
    G7bDb::insert('builder_pages', ['page_key' => 'embed-x', 'status' => 'published', 'schema_version' => 1, 'revision' => 3, 'config' => '{}', 'updated_by' => null, 'created_at' => $now, 'updated_at' => $now]);
    G7bDb::insert('builder_page_history', ['page_key' => 'embed-x', 'revision' => 2, 'schema_version' => 1, 'config' => '{}', 'updated_by' => null, 'published_at' => $now, 'archived_at' => $now]);
    G7bDb::insert('builder_pages', ['page_key' => 'home', 'status' => 'draft', 'schema_version' => 1, 'revision' => 0, 'config' => '{}', 'updated_by' => null, 'created_at' => $now, 'updated_at' => $now]);
    $b = new BundleStore;
    T::same('created', $b->create('embed-x', 'x', null), '만듦');
    T::same(null, (new PageStore)->find('embed-x', PageStore::STATUS_PUBLISHED), '남은 게시본 없음');
    T::same(0, (new PageStore)->historyCount('embed-x'), '남은 이력 없음');
    T::true((new PageStore)->find('home', PageStore::STATUS_DRAFT) !== null, '홈 그대로');
});

T::case('admin writes: a failed write is logged and answered in one place, the screen pointer is forgotten after a create', function (): void {
    $dir = dirname(__DIR__, 2).'/src/Http/Controllers/Admin/';
    foreach (['BundleAdminController' => 3, 'PageAdminController' => 7, 'PresetAdminController' => 2] as $name => $writes) {
        $src = (string) file_get_contents($dir.$name.'.php');
        T::same($writes, substr_count($src, 'return $this->write('), $name.': every write');
        T::same(0, substr_count($src, 'getMessage(') + substr_count($src, 'bundle_write_failed'), $name.': no exception text, no answer of its own');
    }
    $shared = (string) file_get_contents($dir.'AdminAnswers.php');
    T::true(str_contains($shared, 'SafeLog::error($reason, $e);') && str_contains($shared, "'messages.bundle_write_failed', 500"), 'the log through SafeLog, the answer by its key');
    T::same(0, substr_count($shared, 'getMessage('), 'no exception text');
    $src = (string) file_get_contents($dir.'BundleAdminController.php');
    T::true(str_contains($src, '$cache->forget($key);'), '만들기 뒤 포인터 지움');
    T::true(str_contains($src, "PreviewGate::rawJson((string) \$request->getContent(), 'name')"), 'H#6 이름은 다듬기 전 원문으로 판정');
    T::same(null, Plugins\G7\Builder\Support\PageKeys::embedKey(Plugins\G7\Builder\Support\PreviewGate::rawJson('{"name":" foo "}', 'name')), '앞뒤 공백 이름 거부');
    T::same('embed-foo', Plugins\G7\Builder\Support\PageKeys::embedKey(Plugins\G7\Builder\Support\PreviewGate::rawJson('{"name":"foo"}', 'name')), '정상 이름');
});
