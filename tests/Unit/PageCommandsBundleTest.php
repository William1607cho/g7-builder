<?php

require_once dirname(__DIR__).'/stubs/ConsoleStubs.php';
require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Plugins\G7\Builder\Console\Commands\PageClearCommand;
use Plugins\G7\Builder\Console\Commands\PageDeleteCommand;
use Plugins\G7\Builder\Console\Commands\PageExportCommand;
use Plugins\G7\Builder\Console\Commands\PageImportCommand;
use Plugins\G7\Builder\Console\Commands\PagePublishCommand;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\BundleDeleter;
use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\Support\PageWriter;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\View\PageCache;

/*
 * artisan `--page=<page key>`: page-export, page-import, page-publish and page-clear take template keys; page-delete
 * takes templates only (report only by default, deletes with --apply). An import gets the same cleaning and limit
 * checks as an admin save, and its key comes only from --page. Only fake layout files are used (the test container
 * /tmp).
 */

/** @return array{sanitizer: PageSanitizer, store: PageStore, writer: PageWriter, bundles: BundleStore, access: PageAccess, editor: PageEditor, deleter: BundleDeleter} */
function g7b_c5(): array
{
    G7bDb::reset();
    Cache::$store = [];
    Log::$records = [];
    $san = new PageSanitizer(BlockRegistry::defaults());
    $store = new PageStore;
    $inv = new PageInvalidator(new PageCache);
    $bundles = new BundleStore;

    return [
        'sanitizer' => $san, 'store' => $store, 'writer' => new PageWriter($store, $inv), 'bundles' => $bundles,
        'access' => new PageAccess($bundles), 'editor' => new PageEditor($store, $san, $inv),
        'deleter' => new BundleDeleter($bundles, new PageCache, new BlockDataCache(static fn (): bool => false)),
    ];
}

/** Fake layout file (test container /tmp) */
function g7b_c5_file(array $doc): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'g7b');
    file_put_contents($path, json_encode($doc, JSON_UNESCAPED_UNICODE));

    return $path;
}

function g7b_c5_doc(string $t = '빌더 probe 묶음'): array
{
    return ['_meta' => ['version' => 1], 'sections' => [['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => $t]]]]]]]];
}

/** @return array{0: int, 1: Illuminate\Console\Command} */
function g7b_c5_import(array $e, string $file, array $opts): array
{
    $cmd = new PageImportCommand;
    $cmd->g7bOptions = $opts;
    $cmd->g7bArguments = ['file' => $file];

    return [$cmd->handle($e['sanitizer'], $e['writer'], $e['bundles']), $cmd];
}

T::case('2a 5-5 page-import --page=embed-<이름> — 없으면 정제 뒤 묶음을 만들고 초안(·게시)', function (): void {
    $e = g7b_c5();
    $f = g7b_c5_file(g7b_c5_doc());
    [$rc, $cmd] = g7b_c5_import($e, $f, ['page' => 'embed-probe']);
    T::same(0, $rc, '종료 코드 0');
    T::true(in_array('line: 새 빌더 템플릿: embed-probe', $cmd->g7bMessages, true), '안내 「새 빌더 템플릿」');
    T::same('probe', $e['bundles']->label('embed-probe'), '표시 이름 기본 = 이름');
    T::true($e['store']->find('embed-probe', PageStore::STATUS_DRAFT) !== null, '초안');
    T::same(null, $e['store']->find('embed-probe', PageStore::STATUS_PUBLISHED), '게시본 없음(--publish 없음)');
    [$rc, $cmd] = g7b_c5_import($e, $f, ['page' => 'embed-two', 'label' => 'UI 시험', 'publish' => true]);
    T::same(['UI 시험', 1], [$e['bundles']->label('embed-two'), $e['store']->find('embed-two', PageStore::STATUS_PUBLISHED)['revision'] ?? null], '--label·--publish');
    [$rc, $cmd] = g7b_c5_import($e, $f, ['page' => 'embed-probe', 'label' => '바꾸려는 이름']);
    T::same(0, $rc, '있는 묶음에 다시 넣기');
    T::same('probe', $e['bundles']->label('embed-probe'), '있는 묶음의 표시 이름은 바꾸지 않음');
    T::true(in_array('line: 경고: --label 은 새 빌더 템플릿을 만들 때만 씁니다(지금 표시 이름은 바꾸지 않음).', $cmd->g7bMessages, true), '경고 안내');
    T::same(false, in_array('line: 새 빌더 템플릿: embed-probe', $cmd->g7bMessages, true), '다시 만들지 않음');
    unlink($f);
});

T::case('2a 5-5 page-import — 형식 틀린 키 INVALID, 깨진 파일·정제 실패는 묶음도 만들지 않음, 파일 안 키·이름 칸 무시', function (): void {
    $e = g7b_c5();
    $f = g7b_c5_file(g7b_c5_doc());
    foreach (['Embed-a', 'embed-A', 'embed--a', 'embed-', 'page-a', ''] as $k) {
        [$rc] = g7b_c5_import($e, $f, ['page' => $k]);
        T::same(PageImportCommand::INVALID, $rc, 'INVALID: '.json_encode($k));
    }
    T::same([], G7bDb::$tables['builder_pages'], '쓰기 0');
    $bad = (string) tempnam(sys_get_temp_dir(), 'g7b');
    file_put_contents($bad, '{"sections": [');
    [$rc] = g7b_c5_import($e, $bad, ['page' => 'embed-a']);
    T::same([PageImportCommand::FAILURE, false], [$rc, $e['bundles']->exists('embed-a')], '깨진 JSON — 묶음 만들지 않음');
    $bad2 = g7b_c5_file(['_meta' => ['version' => 1], 'sections' => 'x']);
    [$rc] = g7b_c5_import($e, $bad2, ['page' => 'embed-a']);
    T::same([PageImportCommand::FAILURE, false], [$rc, $e['bundles']->exists('embed-a')], '정제 실패 — 묶음 만들지 않음');
    $other = g7b_c5_file(g7b_c5_doc() + ['page' => 'embed-other', 'page_key' => 'embed-other', 'name' => 'other', 'key' => 'home']);
    [$rc] = g7b_c5_import($e, $other, ['page' => 'embed-a']);
    T::same(0, $rc, '키·이름 칸이 든 파일도 --page 로만 넣음');
    T::same(['embed-a'], array_values(array_unique(array_column(G7bDb::$tables['builder_pages'], 'page_key'))), '다른 키(embed-other·home)에 쓰지 않음');
    foreach ([$f, $bad, $bad2, $other] as $p) {
        unlink($p);
    }
});

T::case('2a 5-5 page-import — 상한 50 이면 만들지 않음, 쓰기 예외는 메시지 없이 클래스 이름만·되돌림', function (): void {
    $e = g7b_c5();
    for ($i = 1; $i <= 50; $i++) {
        $e['bundles']->create('embed-n'.$i, 'n', null);
    }
    $f = g7b_c5_file(g7b_c5_doc());
    [$rc, $cmd] = g7b_c5_import($e, $f, ['page' => 'embed-n51']);
    T::same(PageImportCommand::FAILURE, $rc, '상한 → 실패');
    T::same([false, null], [$e['bundles']->exists('embed-n51'), $e['store']->find('embed-n51', PageStore::STATUS_DRAFT)], '묶음·초안 없음');
    T::true(in_array('error: 빌더 템플릿 상한(50개)에 닿아 만들지 않았습니다.', $cmd->g7bMessages, true), '상한 안내');

    $e = g7b_c5();
    G7bDb::$failInsert = 'builder_pages';
    [$rc, $cmd] = g7b_c5_import($e, $f, ['page' => 'embed-x']);
    G7bDb::$failInsert = null;
    T::same(PageImportCommand::FAILURE, $rc, '쓰기 예외 → 실패');
    T::true(in_array('error: 쓰지 못했습니다(예외 RuntimeException).', $cmd->g7bMessages, true), '안내는 예외 클래스 이름만');
    $all = json_encode([$cmd->g7bMessages, Log::$records], JSON_UNESCAPED_UNICODE);
    T::same(false, str_contains($all, '가짜 DB'), '예외 메시지가 출력·로그에 없음');
    T::same('RuntimeException', Log::$records[0][2]['exception'] ?? null, '로그는 클래스 이름·코드·사유 키');
    T::same([], G7bDb::$tables['builder_pages'], '묶음·초안 되돌림(한 트랜잭션)');
    unlink($f);
});

T::case('2a 5-5 page-export·page-publish·page-clear --page — 홈은 그대로, 있는 묶음은 받고, 없는 묶음·형식 틀림은 INVALID', function (): void {
    $e = g7b_c5();
    $f = g7b_c5_file(g7b_c5_doc());
    g7b_c5_import($e, $f, ['page' => 'embed-a']);
    $run = static function (Illuminate\Console\Command $cmd, array $opts, object ...$deps): array {
        $cmd->g7bOptions = $opts;

        return [$cmd->handle(...$deps), $cmd];
    };
    [$rc, $cmd] = $run(new PageExportCommand, ['page' => 'embed-a', 'status' => 'draft'], $e['store'], $e['access']);
    T::same(0, $rc, '내보내기 — 묶음 초안');
    T::true(str_contains($cmd->output->out->lines[0] ?? '', '빌더 probe 묶음'), '내보내기 내용(가짜 구성)');
    foreach (['embed-nope', 'embed-A', 'nope'] as $k) {
        [$rc] = $run(new PageExportCommand, ['page' => $k, 'status' => 'draft'], $e['store'], $e['access']);
        T::same(PageExportCommand::INVALID, $rc, '내보내기 INVALID: '.$k);
        [$rc] = $run(new PagePublishCommand, ['page' => $k], $e['editor'], $e['access']);
        T::same(PagePublishCommand::INVALID, $rc, '게시 INVALID: '.$k);
        [$rc] = $run(new PageClearCommand, ['page' => $k, 'published-only' => true], $e['writer'], $e['store'], $e['access']);
        T::same(PageClearCommand::INVALID, $rc, '지우기 INVALID: '.$k);
    }
    [$rc, $cmd] = $run(new PagePublishCommand, ['page' => 'embed-a'], $e['editor'], $e['access']);
    T::same([0, 1], [$rc, $e['store']->find('embed-a', PageStore::STATUS_PUBLISHED)['revision'] ?? null], '게시 — 묶음 판 1');
    [$rc] = $run(new PageClearCommand, ['page' => 'embed-a', 'published-only' => true], $e['writer'], $e['store'], $e['access']);
    T::same([0, null, true], [$rc, $e['store']->find('embed-a', PageStore::STATUS_PUBLISHED), $e['bundles']->exists('embed-a')], 'page-clear — 게시본만 지움(묶음은 그대로)');
    [$rc, $cmd] = $run(new PageExportCommand, ['page' => 'home', 'status' => 'draft'], $e['store'], $e['access']);
    T::same(PageExportCommand::FAILURE, $rc, '홈 — 0.6.x 와 같은 판정(초안 없음 → 실패)');
    unlink($f);
});

T::case('2a 5-5 page-delete — 묶음만, 기본은 보고만(쓰기 0), --apply 일 때 그 묶음만 지움, 홈 거부', function (): void {
    $e = g7b_c5();
    $f = g7b_c5_file(g7b_c5_doc());
    g7b_c5_import($e, $f, ['page' => 'embed-a', 'publish' => true]);
    g7b_c5_import($e, $f, ['page' => 'embed-b', 'publish' => true]);
    $e['editor']->saveDraft('home', g7b_c5_doc('홈'), 1);
    $run = static function (array $opts) use ($e): array {
        $cmd = new PageDeleteCommand;
        $cmd->g7bOptions = $opts;

        return [$cmd->handle($e['bundles'], $e['store'], $e['deleter']), $cmd];
    };
    $before = G7bDb::$tables;
    foreach (['home', 'embed-A', 'embed--a', '', 'page-a'] as $k) {
        [$rc] = $run(['page' => $k, 'apply' => true]);
        T::same(PageDeleteCommand::INVALID, $rc, 'INVALID: '.json_encode($k));
    }
    [$rc] = $run(['page' => 'embed-nope', 'apply' => true]);
    T::same(PageDeleteCommand::FAILURE, $rc, '없는 묶음 → 실패');
    [$rc, $cmd] = $run(['page' => 'embed-a']);
    T::same(0, $rc, '보고만 → 0');
    T::true(in_array('line: 지울 것: 빌더 템플릿 embed-a / 초안 1 / 발행본 1 / 이력 0', $cmd->g7bMessages, true), '보고 줄');
    T::true(in_array('line: 결과: 쓰지 않음(--apply 를 주면 지웁니다)', $cmd->g7bMessages, true), '쓰지 않음 안내');
    T::same($before, G7bDb::$tables, '거부·보고만 — 쓰기 0');
    [$rc, $cmd] = $run(['page' => 'embed-a', 'apply' => true]);
    T::same(0, $rc, '--apply → 0');
    T::true(in_array('line: 결과: 지움 — 줄 3 / 이력 0', $cmd->g7bMessages, true), '지운 건수');
    T::same(false, $e['bundles']->exists('embed-a'), 'embed-a 없음');
    T::same([true, true], [$e['bundles']->exists('embed-b'), $e['store']->find('home', PageStore::STATUS_DRAFT) !== null], 'embed-b·홈 그대로');
    unlink($f);
});

T::case('2a 5-5 등록·서명 — page-delete 등록, --page 기본은 home(0.6.x 그대로), import-home-widgets 는 1.0 에서 뺌', function (): void {
    $root = dirname(__DIR__, 2);
    $prov = (string) file_get_contents($root.'/src/Providers/BuilderServiceProvider.php');
    T::true(str_contains($prov, 'PageDeleteCommand::class'), 'page-delete 등록');
    foreach (['PageExportCommand', 'PageImportCommand', 'PagePublishCommand', 'PageClearCommand'] as $c) {
        T::true(str_contains((string) file_get_contents($root.'/src/Console/Commands/'.$c.'.php'), '{--page=home : 페이지 키(home 또는 embed-<이름>)}'), $c.': --page 기본 home');
    }
    // the one-off home-widgets import is gone (command, its classes and their registration)
    T::same(false, str_contains($prov, 'ImportHomeWidgetsCommand'), 'import-home-widgets not registered');
    T::same(false, is_dir($root.'/src/Import'), 'no import classes');
    T::same('RuntimeException', SafeLog::shortName(new RuntimeException('비밀 같은 메시지')), '짧은 예외 이름 — 메시지 없음');
});
