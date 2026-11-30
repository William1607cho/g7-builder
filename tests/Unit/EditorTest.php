<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\HistoryPolicy;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\Invalidator;
use Plugins\G7\Builder\Support\PageEditor;

/** 가짜 저장소 — 호출 기록만 남긴다. 게시는 이전 게시본 → 이력, 자기 상한 10개(HistoryPolicy)로 흉내 낸다(실제 저장소 상한은 PageStore::HISTORY_TOTAL). */
final class G7bFakeRepo implements PageRepository
{
    private const KEEP = 10;

    /** @var array<string, array<string, mixed>> */
    public array $rows = [];

    /** @var list<array<string, mixed>> */
    public array $history = [];

    /** @var list<string> */
    public array $calls = [];

    private int $nextHistoryId = 1;

    private int $revision = 0;

    public function find(string $pageKey, string $status): ?array
    {
        $this->calls[] = "find:{$status}";

        return $this->rows[$status] ?? null;
    }

    public function saveDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId, ?int $baseRevision = null): void
    {
        $this->calls[] = 'saveDraft';
        $this->rows['draft'] = ['config' => $config, 'revision' => 0, 'schema_version' => $schemaVersion, 'updated_at' => 'now'];
    }

    public function publish(string $pageKey, array $config, int $schemaVersion, ?int $userId): int
    {
        $this->calls[] = 'publish';

        if (isset($this->rows['published'])) {
            $this->history[] = ['id' => $this->nextHistoryId++, 'revision' => $this->rows['published']['revision'], 'config' => $this->rows['published']['config'], 'updated_by' => $userId];
        }

        $this->rows['published'] = ['config' => $config, 'revision' => ++$this->revision, 'schema_version' => $schemaVersion, 'updated_at' => 'now'];
        $stale = HistoryPolicy::stale(array_column($this->history, 'id'), self::KEEP);
        $this->history = array_values(array_filter($this->history, static fn (array $h): bool => ! in_array($h['id'], $stale, true)));

        return $this->revision;
    }

    public function clear(string $pageKey, string $status): int
    {
        $this->calls[] = "clear:{$status}";
        $had = isset($this->rows[$status]);
        unset($this->rows[$status]);

        return $had ? 1 : 0;
    }

    public function historyList(string $pageKey): array
    {
        $out = [];

        foreach (array_reverse($this->history) as $h) {
            $out[] = ['id' => $h['id'], 'revision' => $h['revision'], 'updated_by' => $h['updated_by'], 'published_at' => null, 'archived_at' => null];
        }

        return $out;
    }

    // 1d-2: 계약에 더한 메서드 — 이 시험 파일은 쓰지 않는다(실제 저장소 시험은 PageStoreBackupTest).
    public function applyPreset(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $presetId): ?int
    {
        $this->calls[] = 'applyPreset';
        $this->rows['draft'] = ['config' => $config, 'revision' => 0, 'schema_version' => $schemaVersion, 'updated_at' => 'now'];

        return null;
    }

    public function historyFind(string $pageKey, int $historyId): ?array
    {
        foreach ($this->history as $h) {
            if ($h['id'] === $historyId) {
                return ['config' => $h['config'], 'revision' => $h['revision'], 'schema_version' => 1];
            }
        }

        return null;
    }

    // 0.8.0 step 3: contract methods — behaviour is tested on the real store (EditModeStoreTest); here they record the call
    public function publishDirect(string $pageKey, array $config, int $schemaVersion, ?int $userId): int
    {
        $this->calls[] = 'publishDirect';

        return $this->publish($pageKey, $config, $schemaVersion, $userId);
    }

    public function replaceDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId): void
    {
        $this->calls[] = 'replaceDraft';
        $this->rows['draft'] = ['config' => $config, 'revision' => 0, 'schema_version' => $schemaVersion, 'updated_at' => 'now'];
    }

    public function copyToDraft(string $pageKey, ?int $userId): ?int
    {
        $this->calls[] = 'copyToDraft';

        return null;
    }

    public function pair(string $pageKey): array
    {
        $this->calls[] = 'pair';
        $one = fn (string $s): ?array => isset($this->rows[$s]) ? ['revision' => (int) $this->rows[$s]['revision'], 'config' => (string) json_encode($this->rows[$s]['config'])] : null;

        // this fake keeps draft revision 0 (old rows): "same as published" takes the old sanitize-and-compare way
        return ['draft' => $one('draft'), 'published' => $one('published')];
    }
}

final class G7bFakeInvalidator implements Invalidator
{
    /** @var list<string> */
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

/** @return array{0: PageEditor, 1: G7bFakeRepo, 2: G7bFakeInvalidator} */
function g7b_editor(): array
{
    $repo = new G7bFakeRepo;
    $inv = new G7bFakeInvalidator;

    return [new PageEditor($repo, new PageSanitizer(BlockRegistry::defaults()), $inv), $repo, $inv];
}

function g7b_config(string $title): array
{
    return ['_meta' => ['version' => 1], 'sections' => [
        ['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => $title]]]]]],
    ]];
}

T::case('이력 — 상한 개수만 남긴다(HistoryPolicy, 예: 상한 10)', function (): void {
    T::same([], HistoryPolicy::stale(range(1, 10), 10), '10개면 지울 것 없음');
    T::same([2, 1], HistoryPolicy::stale(range(1, 12), 10), '12개면 가장 오래된 2개');
    T::same([2, 1], HistoryPolicy::stale([5, 1, 12, 3, 4, 6, 7, 8, 9, 10, 11, 2], 10), '순서 무관 — 작은 id 2개(큰 순 출력)');
    T::same([3, 1], HistoryPolicy::stale([5, 1, 13, 3, 4, 6, 7, 8, 9, 10, 11, 12], 10), '빈 번호가 있어도 작은 것부터');
    T::same([], HistoryPolicy::stale([], 10), '빈 이력');
    T::same([2, 1], HistoryPolicy::stale(['2', 1, 1], 0), '중복·문자열 정리, keep 0');
});

T::case('이력 — 게시 12회 뒤 이력 10개(가짜 저장소, 같은 규칙)', function (): void {
    [$editor, $repo] = g7b_editor();

    for ($n = 1; $n <= 12; $n++) {
        $editor->saveDraft('home', g7b_config("판{$n}"), 1);
        T::same(true, $editor->publish('home', 1)['ok'], "게시 {$n}");
    }

    $list = $editor->history('home');
    T::same(10, count($list), '이력 10개');
    T::same(11, $list[0]['revision'], '가장 최근 이력 = 직전 게시본(판 11)');
    T::same(2, $list[9]['revision'], '가장 오래된 이력 = 판 2');
    T::same(['id', 'revision', 'updated_by', 'published_at', 'archived_at'], array_keys($list[0]), '목록 칸은 시각·수정자 id·판 번호·id 뿐(구성 본문 없음)');
});

T::case('되돌리기 — 초안으로만 가져오고 게시하지 않는다', function (): void {
    [$editor, $repo, $inv] = g7b_editor();
    $editor->saveDraft('home', g7b_config('첫 판'), 1);
    $editor->publish('home', 1);
    $editor->saveDraft('home', g7b_config('둘째 판'), 1);
    $editor->publish('home', 1);
    $historyId = $editor->history('home')[0]['id'];
    $repo->calls = [];
    $inv->calls = [];

    $r = $editor->restoreToDraft('home', $historyId, 2);
    T::same(true, $r['ok'], '성공');
    T::same(1, $r['revision'], '가져온 판 번호');
    T::same(false, in_array('publish', $repo->calls, true), '게시 호출 없음');
    // 0.8.0 step 3: the restored layout replaces the draft (based on the published revision now — EditModeStoreTest)
    T::same(['replaceDraft'], array_values(array_filter($repo->calls, static fn (string $c): bool => $c !== 'find:draft' && $c !== 'find:published')), '쓰기는 초안 바꾸기 하나');
    T::same('첫 판', $repo->rows['draft']['config']['sections'][0]['columns'][0]['blocks'][0]['props']['title'], '초안 = 이력 구성');
    T::same('둘째 판', $repo->rows['published']['config']['sections'][0]['columns'][0]['blocks'][0]['props']['title'], '게시본 그대로');
    T::same(['draftChanged'], $inv->calls, '게시본 캐시는 비우지 않음');

    $missing = $editor->restoreToDraft('home', 999, 2);
    T::same(['ok' => false, 'error' => 'history_not_found', 'revision' => 0], $missing, '없는 이력');
});

T::case('편집 서비스 — 초안 조회·저장·게시·버리기', function (): void {
    [$editor, $repo, $inv] = g7b_editor();

    $empty = $editor->draft('home');
    T::same('empty', $empty['source'], '둘 다 없으면 빈 구성');
    T::same(PageEditor::emptyConfig(), $empty['config'], '빈 구성 모양');

    $bad = $editor->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => 'x'], 1);
    T::same(false, $bad['ok'], '검증 실패');
    T::same(['sections 가 목록이 아닙니다.'], $bad['errors'], '오류 위치');
    T::same(false, isset($repo->rows['draft']), '실패하면 쓰지 않음');

    $colErr = $editor->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => [['columns' => []]]], 1);
    T::same(['s1: 열이 0개입니다(허용 1~4).'], $colErr['errors'], '오류에 자리(s1) 포함');

    T::same(['ok' => false, 'error' => 'no_draft', 'revision' => 0], $editor->publish('home', 1), '초안 없이 게시 거부');

    $ok = $editor->saveDraft('home', g7b_config('<b>굵게</b> 제목'), 1);
    T::same(true, $ok['ok'], '저장 성공');
    T::same('굵게 제목', $repo->rows['draft']['config']['sections'][0]['columns'][0]['blocks'][0]['props']['title'], '정제를 지난 값만 저장(태그 제거)');

    $pub = $editor->publish('home', 1);
    T::same(['ok' => true, 'error' => null, 'revision' => 1], $pub, '게시 판 1');
    T::same('published', end($inv->calls), '게시 뒤 캐시·봇 캐시 무효화');

    $repo->rows = ['published' => $repo->rows['published']];
    $copy = $editor->draft('home');
    T::same('published', $copy['source'], '초안이 없으면 게시본 사본');
    T::same(1, $copy['revision'], '사본의 판 번호');
    T::same(false, isset($repo->rows['draft']), '사본은 저장하지 않음');

    $editor->saveDraft('home', g7b_config('새 초안'), 1);
    T::same(1, $editor->discardDraft('home'), '초안 한 줄 지움');
    T::same(false, isset($repo->rows['draft']), '초안 없음');
    T::same(true, isset($repo->rows['published']), '게시본 그대로');
    T::same(0, $editor->discardDraft('home'), '두 번째는 0');
});
