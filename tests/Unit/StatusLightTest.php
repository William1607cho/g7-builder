<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\DraftStatus;
use Plugins\G7\Builder\Support\Invalidator;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\TemplateStatus;

/*
 * 0.8.0: lighter list status."Same as published" no longer sanitizes the draft and the
 * published layout for every template: the draft's base revision decides first —
 *   base ≠ published revision → not the same (the published layout moved, or the draft was edited from another base)
 *   base = published revision  → same when the stored layouts are the same string (no decode, no sanitize)
 *   base 0 (old draft rows, no record) → the old way (sanitize both, compare)
 * The pill result (published / draft pending / not published / both) stays the same (TemplateScreenTest).
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

final class G7bSlInvalidator implements Invalidator
{
    public function published(string $pageKey): void {}

    public function draftChanged(string $pageKey): void {}
}

function g7b_sl_cfg(string $title): array
{
    return (new PageSanitizer(BlockRegistry::defaults()))->sanitize(['_meta' => ['version' => 1], 'sections' => [
        ['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => $title]]]]]],
    ]])->config;
}

/** @return array{0: PageStore, 1: PageEditor} */
function g7b_sl_kit(): array
{
    G7bDb::reset();
    $store = new PageStore;

    return [$store, new PageEditor($store, new PageSanitizer(BlockRegistry::defaults()), new G7bSlInvalidator)];
}

function g7b_sl_pending(PageEditor $e): bool
{
    return TemplateStatus::draftPending($e->listStatus('embed-a'));
}

T::case('가벼운 판정 — 경로별 알약(초안 있음 여부)', function (): void {
    [$store, $e] = g7b_sl_kit();
    T::same(['source' => 'empty', 'same_as_published' => false], $e->listStatus('embed-a'), '둘 다 없음');
    $store->publish('embed-a', g7b_sl_cfg('판1'), 1, 1);
    T::same(['source' => 'published', 'same_as_published' => true], $e->listStatus('embed-a'), '발행본만');
    $e->copyToDraft('embed-a', 1);
    T::same(false, g7b_sl_pending($e), '복사 직후 = 같음');
    $e->saveDraft('embed-a', g7b_sl_cfg('고침'), 1);
    T::same(true, g7b_sl_pending($e), '초안 고침 → 초안 있음');
    $e->publish('embed-a', 1);
    T::same(false, g7b_sl_pending($e), '초안 발행 → 같음');
    $e->saveDirect('embed-a', g7b_sl_cfg('바로'), 1);
    T::same(true, g7b_sl_pending($e), '바로 편집 저장 뒤 초안(옛 판 기준) → 초안 있음');
    $e->copyToDraft('embed-a', 1);
    T::same(false, g7b_sl_pending($e), '다시 복사 → 같음');
    $e->discardDraft('embed-a');
    T::same(false, g7b_sl_pending($e), '초안 버림 → 없음');
    $store->clear('embed-a', 'published');
    $e->saveDraft('embed-a', g7b_sl_cfg('초안만'), 1);
    T::same(['source' => 'draft', 'same_as_published' => false], $e->listStatus('embed-a'), '초안만(발행본 없음)');
});

T::case('옛 초안(판 0) — 지금 방식(정제 뒤 비교)으로 같음·다름', function (): void {
    [$store, $e] = g7b_sl_kit();
    $store->publish('embed-a', g7b_sl_cfg('같은'), 1, 1);
    G7bDb::insert('builder_pages', ['page_key' => 'embed-a', 'status' => 'draft', 'schema_version' => 1, 'revision' => 0, 'config' => json_encode(g7b_sl_cfg('같은'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), 'updated_by' => 1, 'updated_at' => 'x', 'created_at' => 'x']);
    T::same(false, g7b_sl_pending($e), '옛 초안·같은 내용(문자열은 달라도) → 같음');
    foreach (G7bDb::$tables['builder_pages'] as $i => $r) {
        if ($r['status'] === 'draft') {
            G7bDb::$tables['builder_pages'][$i]['config'] = json_encode(g7b_sl_cfg('다른'));
        }
    }
    T::same(true, g7b_sl_pending($e), '옛 초안·다른 내용 → 초안 있음');
});

T::case('판 기록이 있으면 읽기만 — 정제·디코드 없음(저장소의 구성 찾기 호출 0)', function (): void {
    $pairs = [
        'same' => ['draft' => ['revision' => 3, 'config' => '{"a":1}'], 'published' => ['revision' => 3, 'config' => '{"a":1}']],
        'edited' => ['draft' => ['revision' => 3, 'config' => '{"a":2}'], 'published' => ['revision' => 3, 'config' => '{"a":1}']],
        'moved' => ['draft' => ['revision' => 2, 'config' => '{"a":1}'], 'published' => ['revision' => 3, 'config' => '{"a":1}']],
    ];
    $want = ['same' => true, 'edited' => false, 'moved' => false];
    foreach ($pairs as $name => $pair) {
        $repo = new class($pair) implements PageRepository {
            public int $finds = 0;

            public function __construct(private array $p) {}

            public function pair(string $pageKey): array
            {
                return $this->p;
            }

            public function find(string $pageKey, string $status): ?array
            {
                $this->finds++;

                return null;
            }

            public function saveDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId, ?int $baseRevision = null): void {}

            public function publish(string $pageKey, array $config, int $schemaVersion, ?int $userId): int
            {
                return 0;
            }

            public function clear(string $pageKey, string $status): int
            {
                return 0;
            }

            public function historyList(string $pageKey): array
            {
                return [];
            }

            public function applyPreset(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $presetId): ?int
            {
                return null;
            }

            public function publishDirect(string $pageKey, array $config, int $schemaVersion, ?int $userId): int
            {
                return 0;
            }

            public function replaceDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId): void {}

            public function copyToDraft(string $pageKey, ?int $userId): ?int
            {
                return null;
            }

            public function historyFind(string $pageKey, int $historyId): ?array
            {
                return null;
            }
        };
        $status = (new DraftStatus($repo, new PageSanitizer(BlockRegistry::defaults())))->forList('embed-a', $repo->pair('embed-a'));
        T::same(['source' => 'draft', 'same_as_published' => $want[$name]], $status, $name);
        // same revision with another stored string is compared after sanitizing (StatusRecheckTest) — two reads there
        T::same($name === 'edited' ? 2 : 0, $repo->finds, $name.' — 구성 찾기(같은 판·다른 문자열만 2)');
    }
});

T::case('목록 응답 — 템플릿마다 가벼운 판정(편집 데이터 전체 읽기 아님)', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Controllers/Admin/BundleAdminController.php');
    T::true(str_contains($src, 'TemplateStatus::decorate($entry, $editor->listStatus($entry[\'key\'], $pair)'), '목록은 listStatus');
    T::same(1, substr_count($src, '->pair('), 'one read of the stored rows per template (status and sketch)');
    T::same(0, substr_count($src, '$editor->draft('), '목록에서 draft() 안 부름');
});
