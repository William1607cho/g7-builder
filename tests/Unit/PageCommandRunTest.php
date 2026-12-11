<?php

use Plugins\G7\Builder\Console\Commands\PageClearCommand;
use Plugins\G7\Builder\Console\Commands\PageExportCommand;
use Plugins\G7\Builder\Console\Commands\PagePublishCommand;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\Invalidator;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageWriter;

/*
 * artisan commands run through `handle()` (not only source text checks): page-publish, page-clear --published-only,
 * page-export --history. Command stand-ins are in tests/stubs/ConsoleStubs.php. Fake layouts only.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';
require_once dirname(__DIR__).'/stubs/ConsoleStubs.php';

final class G7bCmdInvalidator implements Invalidator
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

/** @return array{0: int, 1: Illuminate\Console\Command} */
function g7b_cmd_exec(Illuminate\Console\Command $cmd, array $opts, object ...$deps): array
{
    $cmd->g7bOptions = $opts;

    return [$cmd->handle(...$deps), $cmd];
}

/** The page key checker of the commands (looks at the template records of the in-memory DB) */
function g7b_cmd_access(): Plugins\G7\Builder\Support\PageAccess
{
    return new Plugins\G7\Builder\Support\PageAccess(new Plugins\G7\Builder\Store\BundleStore);
}

/** @return array{0: PageStore, 1: G7bCmdInvalidator} */
function g7b_cmd_store(): array
{
    return [new PageStore, new G7bCmdInvalidator];
}

T::case('4-6 page-publish — 초안 게시(판 1, 이력 0), 허용 밖 키 INVALID, 초안 없으면 실패·게시본 없음', function (): void {
    G7bDb::reset();
    [$store, $inv] = g7b_cmd_store();
    $editor = new PageEditor($store, new PageSanitizer(BlockRegistry::defaults()), $inv);
    [$rc, $cmd] = g7b_cmd_exec(new PagePublishCommand, ['page' => 'home'], $editor, g7b_cmd_access());
    T::same(PagePublishCommand::FAILURE, $rc, '초안 없음 → 실패');
    T::same(null, $store->find('home', PageStore::STATUS_PUBLISHED), '초안 없음 → 게시본 없음');
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    [$rc, $cmd] = g7b_cmd_exec(new PagePublishCommand, ['page' => 'home'], $editor, g7b_cmd_access());
    T::same(0, $rc, '게시 → 종료 코드 0');
    T::same(1, $store->find('home', PageStore::STATUS_PUBLISHED)['revision'] ?? null, '게시본 판 1');
    T::true(in_array('line: 발행함: 판 1', $cmd->g7bMessages, true), '안내 「발행함: 판 1」');
    T::true(in_array('published', $inv->calls, true), '게시 무효화');
    [$rc] = g7b_cmd_exec(new PagePublishCommand, ['page' => 'nope'], $editor, g7b_cmd_access());
    T::same(PagePublishCommand::INVALID, $rc, '허용 밖 페이지 키 → INVALID');
});

T::case('4-6 page-clear --published-only — 게시본만 지움(초안·이력 그대로), draft 와 함께·지정 없음은 INVALID(지움 0)', function (): void {
    G7bDb::reset();
    [$store, $inv] = g7b_cmd_store();
    $editor = new PageEditor($store, new PageSanitizer(BlockRegistry::defaults()), $inv);
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    g7b_cmd_exec(new PagePublishCommand, ['page' => 'home'], $editor, g7b_cmd_access());
    $store->publish('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $writer = new PageWriter($store, $inv);
    $tables = G7bDb::$tables;
    foreach (['draft 와 함께' => ['page' => 'home', 'published-only' => true, 'status' => 'draft'], '지정 없음' => ['page' => 'home']] as $why => $opts) {
        [$rc] = g7b_cmd_exec(new PageClearCommand, $opts, $writer, $store, g7b_cmd_access());
        T::same(PageClearCommand::INVALID, $rc, "{$why} → INVALID");
        T::same($tables, G7bDb::$tables, "{$why} → 지움 0");
    }
    $draft = $store->find('home', PageStore::STATUS_DRAFT);
    $history = $store->historyCount('home');
    [$rc, $cmd] = g7b_cmd_exec(new PageClearCommand, ['page' => 'home', 'published-only' => true], $writer, $store, g7b_cmd_access());
    T::same(0, $rc, '--published-only → 종료 코드 0');
    T::same(null, $store->find('home', PageStore::STATUS_PUBLISHED), '게시본 지움');
    T::same($draft, $store->find('home', PageStore::STATUS_DRAFT), '초안 그대로');
    T::same($history, $store->historyCount('home'), '이력 그대로');
    T::true(in_array('line: 지운 줄: 1 / 남은 이력: '.$history, $cmd->g7bMessages, true), '안내 「지운 줄: 1」');
});

T::case('page-export --history: the list without layouts, the latest backup of a kind, one entry by its id', function (): void {
    G7bDb::reset();
    [$store] = g7b_cmd_store();
    $doc = static fn (string $id): array => ['_meta' => ['version' => 2], 'sections' => [['id' => $id, 'columns' => []]]];
    $run = static function (string $which) use ($store): array {
        [$rc, $cmd] = g7b_cmd_exec(new PageExportCommand, ['page' => 'home', 'status' => 'published', 'history' => $which], $store, g7b_cmd_access());

        return [$rc, json_decode($cmd->output->out->lines[0] ?? 'null', true)];
    };
    T::same([0, []], $run('list'), 'nothing yet');
    T::same([PageExportCommand::FAILURE, null], $run('last-backup'), 'no backup: nothing on the standard output');
    $store->publish('home', $doc('one'), 2, 3);
    $store->publish('home', $doc('two'), 2, 3);
    $store->saveDraft('home', $doc('draft'), 2, 3);
    $store->applyPreset('home', $doc('preset'), 2, 3, 'landing');
    [$rc, $list] = $run('list');
    $kinds = array_column($list, 'kind');
    sort($kinds);
    T::same([0, ['preset_backup', 'publish'], false], [$rc, $kinds, str_contains((string) json_encode($list), 'sections')], 'two entries, no layout in the list');
    T::same([0, $doc('draft')], $run('last-backup'), 'the layout before the preset');
    $first = array_column($list, 'id', 'kind')['publish'];
    T::same([0, $doc('one')], $run((string) $first), 'one entry by its id');
    T::same([PageExportCommand::FAILURE, PageExportCommand::FAILURE], [$run('last-import-backup')[0], $run('999')[0]], 'none of that kind, an unknown id');
    T::same([PageExportCommand::INVALID, PageExportCommand::INVALID], [$run('latest')[0], $run('-1')[0]], 'other words');
});
