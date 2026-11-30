<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageHistory;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\HistoryPresenter;
use Plugins\G7\Builder\Support\Invalidator;
use Plugins\G7\Builder\Support\PageEditor;

/*
 * 0.8.0 step 3: history per template = 5 rows in total, whatever the kind (publish, direct save, preset backup,
 * import backup). A new row cuts the oldest. Rows beyond 5 from before the upgrade are not deleted on upgrade or on
 * read: they go at the key's next write. Other keys are never touched. The list marks each row's kind; restoring
 * still goes into the draft only, then the edit view switches to draft edit.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

final class G7bHtInvalidator implements Invalidator
{
    public function published(string $pageKey): void {}

    public function draftChanged(string $pageKey): void {}
}

function g7b_ht_cfg(string $title): array
{
    return (new PageSanitizer(BlockRegistry::defaults()))->sanitize(['_meta' => ['version' => 1], 'sections' => [
        ['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => $title]]]]]],
    ]])->config;
}

/** admin layout (own helper: this file loads before TemplateScreenTest) */
function g7b_ht_layout(): array
{
    return (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
}

/** @return list<array<string, mixed>> nodes with the given key/value */
function g7b_ht_find(mixed $tree, string $key, mixed $value): array
{
    $out = [];
    if (is_array($tree)) {
        if (($tree[$key] ?? null) === $value) {
            $out[] = $tree;
        }
        foreach ($tree as $v) {
            array_push($out, ...g7b_ht_find($v, $key, $value));
        }
    }

    return $out;
}

/** @return list<int> history ids of the key, oldest first */
function g7b_ht_ids(string $key): array
{
    $ids = [];
    foreach (G7bDb::$tables['builder_page_history'] ?? [] as $r) {
        if ($r['page_key'] === $key) {
            $ids[] = (int) $r['id'];
        }
    }
    sort($ids);

    return $ids;
}

/** old rows written straight into the table (before the upgrade) */
function g7b_ht_seed(string $key, int $n): void
{
    for ($i = 1; $i <= $n; $i++) {
        G7bDb::insert('builder_page_history', ['page_key' => $key, 'revision' => $i, 'schema_version' => 1, 'config' => json_encode(g7b_ht_cfg('옛 '.$i)), 'updated_by' => 1, 'published_at' => null, 'archived_at' => null, 'kind' => $i % 3 === 0 ? 'preset_backup' : 'publish']);
    }
}

T::case('080c 이력 합 5 — 종류 무관, 새 줄이 들어갈 때 가장 오래된 것부터', function (): void {
    G7bDb::reset();
    $store = new PageStore;
    $editor = new PageEditor($store, new PageSanitizer(BlockRegistry::defaults()), new G7bHtInvalidator);
    T::same(5, PageStore::HISTORY_TOTAL, '상한 5');
    for ($i = 1; $i <= 4; $i++) {
        $store->publish('embed-a', g7b_ht_cfg('판 '.$i), 1, 1);
    }
    $editor->saveDirect('embed-a', g7b_ht_cfg('바로 5'), 1);
    $store->applyPreset('embed-a', g7b_ht_cfg('프리셋'), 1, 1, 'landing');
    $editor->saveDirect('embed-a', g7b_ht_cfg('바로 6'), 1);
    $ids = g7b_ht_ids('embed-a');
    T::same(5, count($ids), '합 5');
    $kinds = array_map(static fn (array $r): string => $r['kind'], array_values(array_filter(G7bDb::$tables['builder_page_history'], static fn (array $r): bool => $r['page_key'] === 'embed-a')));
    T::same(['publish', 'publish', 'direct_backup', 'preset_backup', 'direct_backup'], $kinds, '오래된 게시 이력 1이 잘림(종류 무관)');
    T::same(5, count($store->historyList('embed-a')), '목록 5');
});

T::case('080c 기존 6번째 뒤 줄 — 읽기로는 지우지 않고 그 키의 다음 쓰기 때 잘림, 다른 키는 그대로', function (): void {
    G7bDb::reset();
    g7b_ht_seed('home', 8);
    g7b_ht_seed('embed-b', 7);
    $store = new PageStore;
    T::same(8, count($store->historyList('home')), '읽기: 8줄 다 보임');
    T::same(8, $store->historyCount('home'), '읽기 뒤 8줄 그대로');
    $store->find('home', 'draft');
    $store->pair('home');
    T::same(8, count(g7b_ht_ids('home')), '조회로는 안 지움');
    $store->publish('embed-b', g7b_ht_cfg('b'), 1, 1);
    T::same(8, count(g7b_ht_ids('home')), '다른 키 쓰기로는 안 지움');
    T::same(5, count(g7b_ht_ids('embed-b')), '쓴 키(b)는 5로');
    $before = g7b_ht_ids('home');
    $store->saveDraft('home', g7b_ht_cfg('초안'), 1, 1);
    T::same(8, count(g7b_ht_ids('home')), '이력을 넣지 않는 쓰기(초안 저장)로는 안 지움');
    // home has no published row here: the first publish adds no history row but still cuts to the newest 5
    $store->publish('home', g7b_ht_cfg('홈'), 1, 1);
    T::same(array_slice($before, 3), g7b_ht_ids('home'), '다음 쓰기(발행) 때 5로 — 가장 최근 옛 줄 5');
    $store->publish('home', g7b_ht_cfg('홈 2'), 1, 1);
    $after = g7b_ht_ids('home');
    T::same(5, count($after), '그다음 발행도 5');
    T::same(array_slice($before, 4), array_slice($after, 0, 4), '남은 것 = 가장 최근 옛 줄 4 + 새 줄 1');
});

T::case('080c 이력 종류 — 넷 모두 아는 값, 모르는 값은 발행, 표시기도 같은 판정', function (): void {
    foreach (['publish', 'direct_backup', 'preset_backup', 'import_backup'] as $k) {
        T::same($k, PageHistory::kindOf($k), $k);
    }
    T::same('publish', PageHistory::kindOf('nope'), '모르는 값');
    T::same('publish', PageHistory::kindOf(null), '옛 줄(null)');
    $rows = HistoryPresenter::format([['id' => 1, 'revision' => 2, 'updated_by' => null, 'published_at' => null, 'archived_at' => null, 'kind' => 'direct_backup', 'preset' => null]], [], static fn ($v) => $v);
    T::same(['direct_backup', true], [$rows[0]['kind'], $rows[0]['is_backup']], '표시기: 바로 편집 저장 전');
});

T::case('080c 이력 목록 — 종류 표식 넷(발행·바로 편집 저장 전·프리셋 적용 전·가져오기 전)', function (): void {
    $l = g7b_ht_layout();
    foreach (['publish', 'direct_backup', 'preset_backup', 'import_backup'] as $k) {
        $n = g7b_ht_find($l, 'text', '$t:g7-builder.admin.history_kind.'.$k);
        T::same(1, count($n), $k.' 표식 하나');
        T::same("{{h.kind === '{$k}'}}", $n[0]['if'] ?? null, $k.' 조건');
    }
    $ko = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/lang/ko.json'), true)['admin']['history_kind'] ?? [];
    T::same(['publish' => '발행', 'direct_backup' => '바로 편집 저장 전', 'preset_backup' => '프리셋 적용 전', 'import_backup' => '가져오기 전'], $ko, 'ko 표식');
    $en = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/lang/en.json'), true)['admin']['history_kind'] ?? [];
    T::same(['publish', 'direct_backup', 'preset_backup', 'import_backup'], array_keys($en), 'en 키');
});

T::case('080c 이력 되돌리기 — 초안으로만(그대로), 성공 뒤 초안 편집으로 전환', function (): void {
    $seen = 0;
    foreach (g7b_ht_layout()['modals'] ?? [] as $m) {
        if (($m['id'] ?? null) !== 'gbuilder_restore_modal') {
            continue;
        }
        $seen++;
        $btn = array_values(array_filter(g7b_ht_find($m, 'type', 'basic'), static fn (array $n): bool => ($n['props']['data-testid'] ?? null) === 'gbuilder_restore_modal-confirm'))[0] ?? [];
        $call = $btn['actions'][0] ?? [];
        T::true(str_ends_with((string) ($call['target'] ?? ''), '/restore'), '되돌리기 주소(초안으로)');
        $succ = $call['onSuccess'][0]['actions'] ?? [];
        $last = end($succ);
        T::same(['navigate', 'draft', '{{'.AdminLayoutGenerator::KEY.'}}'], [$last['handler'] ?? null, $last['params']['query']['mode'] ?? null, $last['params']['query']['template'] ?? null], '초안 편집으로');
    }
    T::same(1, $seen, '되돌리기 창 하나');
});
