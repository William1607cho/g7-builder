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
 * 2a 단계 H 검토 #1 — page-import 는 캐시 무효화를 **쓰기 커밋 뒤**에 한다(0.6.3 과 같은 순서).
 * 무효화가 열린 트랜잭션 안에서 불리면, 커밋 전 사이에 들어온 요청이 옛 게시본으로 캐시 포인터를 다시 채운다.
 */

/** 무효화가 불린 순간의 트랜잭션 깊이를 남기는 가짜 */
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

T::case('2a H#1 page-import 무효화는 커밋 뒤(트랜잭션 깊이 0) — 홈·있는 묶음·새 묶음', function (): void {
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

T::case('2a H#4·보안 A 새 묶음은 빈 상태에서 시작 — 같은 키로 남은 초안·게시본·이력은 만들기 때 지움(다른 키 그대로)', function (): void {
    G7bDb::reset();
    $now = '2026-11-27 12:00:00';
    // 지우기와 겹친 쓰기가 남긴 것처럼: 기록 줄 없이 게시본·이력만 있는 키
    G7bDb::insert('builder_pages', ['page_key' => 'embed-x', 'status' => 'published', 'schema_version' => 1, 'revision' => 3, 'config' => '{}', 'updated_by' => null, 'created_at' => $now, 'updated_at' => $now]);
    G7bDb::insert('builder_page_history', ['page_key' => 'embed-x', 'revision' => 2, 'schema_version' => 1, 'config' => '{}', 'updated_by' => null, 'published_at' => $now, 'archived_at' => $now]);
    G7bDb::insert('builder_pages', ['page_key' => 'home', 'status' => 'draft', 'schema_version' => 1, 'revision' => 0, 'config' => '{}', 'updated_by' => null, 'created_at' => $now, 'updated_at' => $now]);
    $b = new BundleStore;
    T::same('created', $b->create('embed-x', 'x', null), '만듦');
    T::same(null, (new PageStore)->find('embed-x', PageStore::STATUS_PUBLISHED), '남은 게시본 없음');
    T::same(0, (new PageStore)->historyCount('embed-x'), '남은 이력 없음');
    T::true((new PageStore)->find('home', PageStore::STATUS_DRAFT) !== null, '홈 그대로');
});

T::case('2a H#7·보안 B 관리자 묶음 API — DB 예외는 SafeLog·사유 키 응답, 만들기 뒤 화면 포인터 지움', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Controllers/Admin/BundleAdminController.php');
    T::same(3, substr_count($src, 'return $this->writeFailed('), '만들기·표시 이름·지우기 3곳');
    T::true(str_contains($src, "SafeLog::error(\$reason, \$e);") && str_contains($src, "'messages.bundle_write_failed', 500"), '로그는 SafeLog, 응답은 사유 키');
    T::same(0, substr_count($src, 'getMessage('), '예외 메시지 안 씀');
    T::true(str_contains($src, '$cache->forget($key);'), '만들기 뒤 포인터 지움');
    T::true(str_contains($src, "PreviewGate::rawJson((string) \$request->getContent(), 'name')"), 'H#6 이름은 다듬기 전 원문으로 판정');
    T::same(null, Plugins\G7\Builder\Support\PageKeys::embedKey(Plugins\G7\Builder\Support\PreviewGate::rawJson('{"name":" foo "}', 'name')), '앞뒤 공백 이름 거부');
    T::same('embed-foo', Plugins\G7\Builder\Support\PageKeys::embedKey(Plugins\G7\Builder\Support\PreviewGate::rawJson('{"name":"foo"}', 'name')), '정상 이름');
});
