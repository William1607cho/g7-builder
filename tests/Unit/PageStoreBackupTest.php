<?php

use Illuminate\Support\Facades\Schema;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\Invalidator;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PresetApplier;

/*
 * Applying a preset with the automatic backup before it: the real PageStore runs on a fake in-memory DB
 * (tests/stubs/DbStubs.php). Backup source (draft → published → none), published layout unchanged, no change on a
 * failed transaction, backup → restore round trip, history limit, migration up/down.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

final class G7bBackupInvalidator implements Invalidator
{
    public array $calls = [];

    public function published(string $pageKey): void
    {
        $this->calls[] = 'published';
    }

    public function draftChanged(string $pageKey): void
    {
        $this->calls[] = 'draftChanged';
    }
}

final class G7bAdminBoards implements BoardSource
{
    public function readableBoards(Audience $audience): array
    {
        return [['id' => 4, 'slug' => 'free', 'name' => '자유'], ['id' => 7, 'slug' => 'notice', 'name' => '공지']];
    }

    public function recentOfBoard(int $boardId): array
    {
        return [];
    }

    public function popular(string $period, int $limit): array
    {
        return [];
    }

    public function categoriesOf(array $ids): array
    {
        return [];
    }
}

function g7b_cfg(string $title): array
{
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize(['_meta' => ['version' => 1], 'sections' => [
        ['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => $title]]]]]],
    ]]);

    return $r->config;
}

/** @return array{0: PresetApplier, 1: PageStore, 2: PageEditor, 3: G7bBackupInvalidator} */
function g7b_applier(): array
{
    $store = new PageStore;
    $inv = new G7bBackupInvalidator;
    $san = new PageSanitizer(BlockRegistry::defaults());

    return [new PresetApplier($store, $san, $inv, new \Plugins\G7\Builder\Presets\PresetSource(new PresetRegistry(dirname(__DIR__, 2))), new G7bAdminBoards), $store, new PageEditor($store, $san, $inv), $inv];
}

function g7b_history_rows(string $kind): array
{
    return array_values(array_filter(G7bDb::$tables['builder_page_history'], static fn (array $r): bool => $r['kind'] === $kind));
}

T::case('4-6 적용 — 초안이 있으면 초안을 백업하고 초안에 프리셋, 게시본 그대로', function (): void {
    G7bDb::reset();
    [$applier, $store] = g7b_applier();
    $store->saveDraft('home', g7b_cfg('옛 초안'), 1, 3);
    $store->publish('home', g7b_cfg('게시본'), 1, 3);
    $store->saveDraft('home', g7b_cfg('지금 초안'), 1, 3);
    $publishedBefore = $store->find('home', PageStore::STATUS_PUBLISHED);
    $r = $applier->apply('home', 'landing', 1);
    T::same(true, $r['ok'], '성공');
    $backups = g7b_history_rows(PageStore::KIND_PRESET_BACKUP);
    T::same(1, count($backups), '백업 1줄');
    T::same(0, $backups[0]['revision'], '초안 백업은 판 0');
    T::same('landing', $backups[0]['preset'], '적용한 프리셋 id 표식');
    T::same(g7b_cfg('지금 초안'), json_decode($backups[0]['config'], true), '백업 내용 = 적용 전 초안');
    T::same($publishedBefore, $store->find('home', PageStore::STATUS_PUBLISHED), '게시본 불변');
    $draft = $store->find('home', PageStore::STATUS_DRAFT)['config'];
    T::same('일을 더 가볍게 만드는 도구', $draft['sections'][0]['columns'][0]['blocks'][0]['props']['title'], '초안 = 프리셋');
    $recent = end($draft['sections'])['columns'][0]['blocks'][0]['props']['boards'];
    T::same(['mode' => 'only', 'ids' => [7]], $recent, '게시판 slug notice → 관리자 기준 id 7 로 풂');
});

T::case('4-6 적용 — 초안이 없으면 게시본을 백업, 둘 다 없으면 백업 없음', function (): void {
    G7bDb::reset();
    [$applier, $store] = g7b_applier();
    $store->publish('home', g7b_cfg('게시본'), 1, 3);
    $applier->apply('home', 'magazine', 1);
    $b = g7b_history_rows(PageStore::KIND_PRESET_BACKUP);
    T::same(1, count($b), '게시본 백업 1줄');
    T::same(1, $b[0]['revision'], '게시본 판 번호');
    T::same(g7b_cfg('게시본'), json_decode($b[0]['config'], true), '백업 = 게시본');
    G7bDb::reset();
    [$applier, $store] = g7b_applier();
    $r = $applier->apply('home', 'portfolio', null);
    T::same([true, null], [$r['ok'], $r['backup_id']], '둘 다 없음 → 백업 없음·적용 성공');
    T::same(0, count(G7bDb::$tables['builder_page_history']), '이력 0줄');
    T::true($store->find('home', PageStore::STATUS_DRAFT) !== null, '초안 생김');
    T::same(null, $store->find('home', PageStore::STATUS_PUBLISHED), '게시본 없음 그대로');
});

T::case('4-6 허용 목록 밖 id — 거부, 변화 0', function (): void {
    G7bDb::reset();
    [$applier, $store, , $inv] = g7b_applier();
    $store->saveDraft('home', g7b_cfg('초안'), 1, 3);
    $before = G7bDb::$tables;
    foreach (['LANDING', 'landing ', '../landing', ['landing'], null, '', 'x', str_repeat('a', 40)] as $bad) {
        $r = $applier->apply('home', $bad, 1);
        T::same([false, 'invalid_preset'], [$r['ok'], $r['error']], '거부: '.json_encode($bad));
    }
    T::same($before, G7bDb::$tables, 'DB 변화 0');
    T::same([], $inv->calls, '무효화도 0');
});

T::case('4-6 트랜잭션 — 백업이 실패하면 초안을 쓰지 않는다(전부 되돌림)', function (): void {
    G7bDb::reset();
    [$applier, $store] = g7b_applier();
    $store->saveDraft('home', g7b_cfg('초안'), 1, 3);
    $store->publish('home', g7b_cfg('게시본'), 1, 3);
    $before = G7bDb::$tables;
    G7bDb::$failInsert = 'builder_page_history';
    $thrown = false;
    try {
        $applier->apply('home', 'landing', 1);
    } catch (RuntimeException) {
        $thrown = true;
    }
    G7bDb::$failInsert = null;
    T::true($thrown, '예외가 올라온다(컨트롤러는 500 — 코어 예외 처리)');
    T::same($before, G7bDb::$tables, '변화 0(초안·게시본·이력)');
});

T::case('4-6 백업 → 되돌리기 왕복 — 원래 초안과 같다', function (): void {
    G7bDb::reset();
    [$applier, $store, $editor] = g7b_applier();
    $store->saveDraft('home', g7b_cfg('왕복 초안'), 1, 3);
    $original = $store->find('home', PageStore::STATUS_DRAFT)['config'];
    $applier->apply('home', 'community', 1);
    $id = $store->latestBackupId('home');
    T::true(is_int($id), '최근 백업 id');
    $r = $editor->restoreToDraft('home', (int) $id, 1);
    T::same(true, $r['ok'], '되돌리기 성공');
    T::same($original, $store->find('home', PageStore::STATUS_DRAFT)['config'], '초안 = 원래 초안');
    $list = $store->historyList('home');
    T::same(PageStore::KIND_PRESET_BACKUP, $list[0]['kind'], '목록에서 백업 구분(kind)');
    T::same('community', $list[0]['preset'], '목록에 프리셋 id');
    T::same(false, array_key_exists('config', $list[0]), '목록에 구성 본문 없음');
});

// 0.8.0: history is 5 rows in total per page, whatever the kind (was: publish 10 + backups 5 each)
T::case('4-6 → 0.8.0 이력 상한 — 종류 무관 합 5, 가장 오래된 것부터', function (): void {
    G7bDb::reset();
    [$applier, $store] = g7b_applier();
    for ($i = 1; $i <= 12; $i++) {
        $store->publish('home', g7b_cfg('판 '.$i), 1, 3);
    }
    T::same(5, count(g7b_history_rows(PageStore::KIND_PUBLISH)), '게시 이력 5');
    for ($i = 1; $i <= 7; $i++) {
        $store->saveDraft('home', g7b_cfg('초안 '.$i), 1, 3);
        $applier->apply('home', 'landing', 1);
    }
    T::same(5, count(g7b_history_rows(PageStore::KIND_PRESET_BACKUP)), '백업 5');
    T::same(0, count(g7b_history_rows(PageStore::KIND_PUBLISH)), '더 오래된 게시 이력은 밀려남');
    $kept = array_map(static fn (array $r): array => json_decode($r['config'], true), g7b_history_rows(PageStore::KIND_PRESET_BACKUP));
    T::same(g7b_cfg('초안 3'), $kept[0], '오래된 백업부터 지움(남은 첫째 = 초안 3)');
    $store->publish('home', g7b_cfg('판 13'), 1, 3);
    T::same(4, count(g7b_history_rows(PageStore::KIND_PRESET_BACKUP)), '게시하면 가장 오래된 백업 하나가 밀려남');
    T::same(5, count($store->historyList('home')), '목록 5');
    T::same(14, $store->find('home', PageStore::STATUS_PUBLISHED)['revision'] + 1, '판 번호는 계속 커짐(13)');
});

function g7b_migrations(): array
{
    $dir = dirname(__DIR__, 2).'/database/migrations';
    $files = glob($dir.'/*.php') ?: [];
    sort($files);

    return array_map(static fn (string $f): object => require $f, $files);
}

T::case('4-6 마이그레이션 — 추가형(칸만), up 멱등, 「데이터도 함께 삭제」(역순 down) 뒤 깨끗', function (): void {
    Schema::$tables = [];
    $m = g7b_migrations();
    T::same(3, count($m), '마이그레이션 3개(표 2 + 칸 추가 1)');
    foreach ($m as $x) {
        $x->up();
    }
    T::true(Schema::hasColumn('builder_page_history', 'kind') && Schema::hasColumn('builder_page_history', 'preset'), 'kind·preset 칸');
    T::true(Schema::hasColumn('builder_page_history', 'config') && Schema::hasColumn('builder_page_history', 'revision'), '옛 칸 그대로');
    $cols = Schema::$tables['builder_page_history'];
    $m[2]->up();
    T::same($cols, Schema::$tables['builder_page_history'], '칸 추가 up 두 번 → 그대로(멱등)');
    foreach (array_reverse($m) as $x) {
        $x->down();
    }
    T::same([], Schema::$tables, '역순 down 뒤 표 0');
    $m[2]->down();
    T::true(true, '표가 없을 때 칸 추가 down → 예외 없음');
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/database/migrations/2026_11_27_000003_add_backup_columns_to_builder_page_history_table.php');
    T::same(0, substr_count($src, 'dropIfExists') + substr_count($src, 'Schema::create') + substr_count($src, 'renameColumn') + substr_count($src, '->change()'), '추가형: 표 만들기·지우기·이름 바꾸기·바꾸기 없음');
});

T::case('4-6 관리자 API — 기존 관리자 API 와 같은 미들웨어 묶음 안(권한 없는 역할 401/403)', function (): void {
    $routes = (string) file_get_contents(dirname(__DIR__, 2).'/src/routes/api.php');
    $group = strpos($routes, "Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'permission:admin,g7-builder.pages.manage'])->group(");
    $preset = strpos($routes, "Route::post('pages/{page}/preset'");
    $end = strrpos($routes, '});');
    T::true($group !== false && $preset !== false && $preset > $group && $preset < $end, '프리셋 적용 라우트가 auth:sanctum + permission 묶음 안');
    T::same(1, substr_count($routes, "'pages/{page}/preset'"), '프리셋 적용 라우트 하나(공개 쪽 없음)');
});
