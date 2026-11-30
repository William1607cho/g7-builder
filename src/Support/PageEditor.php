<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Schema\DisplayContext;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SchemaMigrator;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Store\PageStore;

/**
 * 관리자 편집 서비스 — 초안 조회·저장, 게시, 초안 버리기, 이력 목록·되돌리기.
 *
 * - 모든 쓰기는 정제기({@see PageSanitizer})를 지난 값만 저장한다. 정제에 실패하면 아무것도 쓰지 않는다.
 * - 되돌리기는 이력을 **초안**으로만 가져온다(게시하지 않는다).
 * - 권한 판정은 라우트 미들웨어(`permission:admin,g7-builder.pages.manage`)가 하고, 여기서는 다시 판정하지 않는다.
 * - HTTP·프레임워크에 기대지 않는다(저장소·무효화는 계약으로 받는다) — 단위 테스트에서 가짜로 바꾼다.
 */
final class PageEditor
{
    /** 저장 요청 본문 상한(바이트) — artisan 넣기와 같다 */
    public const MAX_BYTES = 1048576;

    public function __construct(
        private readonly PageRepository $store,
        private readonly PageSanitizer $sanitizer,
        private readonly Invalidator $invalidator,
    ) {}

    /**
     * 편집할 초안. 초안이 없으면 게시본 사본을 초안 모양으로 준다(저장하지 않는다). 둘 다 없으면 빈 구성.
     *
     * `same_as_published`(1c): 저장된 초안이 지금 게시본과 같은 구성이면 참 — 게시 직후 상태 문구 「게시본과 같습니다」.
     * 두 쪽 모두 정제한 구성을 같은 방식으로 직렬화해 비교한다.
     *
     * @return array{source: string, config: array<string, mixed>, revision: int, updated_at: string|null, same_as_published: bool}
     */
    public function draft(string $pageKey): array
    {
        foreach ([PageStore::STATUS_DRAFT, PageStore::STATUS_PUBLISHED] as $status) {
            $row = $this->store->find($pageKey, $status);

            if ($row === null) {
                continue;
            }

            $result = $this->sanitizer->sanitize($row['config']);

            if ($result->ok && $result->config !== null) {
                return [
                    'source' => $status,
                    'config' => $result->config,
                    'revision' => $status === PageStore::STATUS_PUBLISHED ? $row['revision'] : 0,
                    'updated_at' => $row['updated_at'] ?? null,
                    // 0.8.0 step 3: base revision first, old drafts the old way ({@see DraftStatus})
                    'same_as_published' => $status === PageStore::STATUS_PUBLISHED
                        || $this->status()->same($pageKey, $this->store->pair($pageKey)),
                ];
            }
        }

        return ['source' => 'empty', 'config' => self::emptyConfig(), 'revision' => 0, 'updated_at' => null, 'same_as_published' => false];
    }

    /**
     * 0.8.0 편집 화면 데이터 — 방식({@see EditMode})에 따라 바로 편집은 게시본(없으면 빈 구성), 초안 편집은 {@see draft()}.
     * 덧붙임: 초안·게시본 유무, 초안이 기댄 판(`base_revision`), 게시 판, `stale`(초안이 기댄 판 ≠ 지금 게시 판 —
     * 초안을 발행하면 그 사이 바로 고친 내용이 사라진다). 판 번호가 없는 옛 초안(0)은 내용이 발행본과 다를 때만 참.
     *
     * @return array<string, mixed>
     */
    public function editing(string $pageKey, mixed $mode): array
    {
        $pair = $this->store->pair($pageKey);
        $hasDraft = $pair['draft'] !== null;
        $hasPublished = $pair['published'] !== null;
        $mode = EditMode::resolve($mode, $hasDraft);
        $view = $mode === EditMode::DIRECT ? $this->publishedView($pageKey) : $this->draft($pageKey);
        $stale = $hasDraft && $hasPublished && $pair['draft']['revision'] !== $pair['published']['revision'];

        if ($stale && $pair['draft']['revision'] === 0) {
            // old draft rows: no base recorded — warn only when the content differs from the published layout
            $stale = ! $this->status()->same($pageKey, $pair);
        }

        return $view + [
            'mode' => $mode,
            'has_draft' => $hasDraft,
            'has_published' => $hasPublished,
            'base_revision' => $pair['draft']['revision'] ?? 0,
            'published_revision' => $pair['published']['revision'] ?? 0,
            'stale' => $stale,
            // whatever the mode: a saved draft that differs from the published layout (edit header pill fallback)
            'draft_pending' => $hasDraft && ! $this->status()->same($pageKey, $pair),
        ];
    }

    /**
     * @return array{source: string, config: array<string, mixed>, revision: int, updated_at: string|null, same_as_published: bool}
     */
    private function publishedView(string $pageKey): array
    {
        $row = $this->store->find($pageKey, PageStore::STATUS_PUBLISHED);
        $config = $row === null ? null : $this->sanitizer->sanitize($row['config'])->config;

        if ($row === null || $config === null) {
            // a published row that cannot be sanitized: `invalid` (the editor blocks direct save instead of overwriting
            // it with the empty layout shown here)
            return ['source' => $row === null ? 'empty' : 'invalid', 'config' => self::emptyConfig(), 'revision' => 0, 'updated_at' => null, 'same_as_published' => false];
        }

        return ['source' => PageStore::STATUS_PUBLISHED, 'config' => $config, 'revision' => $row['revision'], 'updated_at' => $row['updated_at'] ?? null, 'same_as_published' => true];
    }

    /**
     * 0.8.0 바로 편집 저장 — 초안 저장과 같은 정제·표시 맥락 검사 뒤 게시본에 바로 쓴다(저장 직전 게시본은 이력).
     *
     * @return array{ok: bool, errors: list<string>, notes: list<string>, config: array<string, mixed>|null, revision: int}
     */
    public function saveDirect(string $pageKey, mixed $doc, ?int $userId): array
    {
        $result = $this->sanitizer->sanitize($doc);
        $errors = (! $result->ok || $result->config === null) ? $result->errors : DisplayContext::fullWidthErrors($pageKey, $result->config);

        if ($errors !== [] || $result->config === null) {
            return ['ok' => false, 'errors' => $errors === [] ? ['invalid'] : $errors, 'notes' => [], 'config' => null, 'revision' => 0];
        }

        $revision = $this->store->publishDirect($pageKey, $result->config, SchemaMigrator::CURRENT, $userId);
        $this->invalidator->published($pageKey);

        return ['ok' => true, 'errors' => [], 'notes' => $result->notes, 'config' => $result->config, 'revision' => $revision];
    }

    /**
     * 0.8.0 「템플릿 구성을 초안으로 복사」 — 게시본이 없으면 쓰지 않는다.
     *
     * @return array{ok: bool, error: string|null, revision: int}
     */
    public function copyToDraft(string $pageKey, ?int $userId): array
    {
        $revision = $this->store->copyToDraft($pageKey, $userId);

        if ($revision === null) {
            return ['ok' => false, 'error' => 'no_published', 'revision' => 0];
        }

        // display context: an old "Full" width in a template other than home is copied as the content width
        // (same rule as restore — the published layout itself is untouched)
        $copied = $this->store->find($pageKey, PageStore::STATUS_DRAFT);
        $result = $copied === null ? null : $this->sanitizer->sanitize($copied['config']);

        if ($result !== null && $result->ok && $result->config !== null) {
            $narrowed = DisplayContext::contentWidthOnly($pageKey, $result->config);

            if (! self::sameConfig($narrowed, $result->config)) {
                // keep the copied revision as the base (not "published now" — a direct save may have landed since)
                $this->store->saveDraft($pageKey, $narrowed, SchemaMigrator::CURRENT, $userId, $revision);
            }
        }

        $this->invalidator->draftChanged($pageKey);

        return ['ok' => true, 'error' => null, 'revision' => $revision];
    }

    /**
     * 정제한 두 구성이 같은가(직렬화 비교 — 키 순서는 정제기가 늘 같게 만든다).
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    public static function sameConfig(array $a, array $b): bool
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        return json_encode($a, $flags) === json_encode($b, $flags);
    }

    /**
     * 0.8.0 step 3: template list status — no full edit data per template ({@see DraftStatus::forList()}).
     *
     * @return array{source: string, same_as_published: bool}
     */
    public function listStatus(string $pageKey): array
    {
        return $this->status()->forList($pageKey);
    }

    private function status(): DraftStatus
    {
        return new DraftStatus($this->store, $this->sanitizer);
    }

    /**
     * 초안 저장. `$shownRevision`: the published revision the editor showed — recorded as the base of a first draft.
     *
     * @return array{ok: bool, errors: list<string>, notes: list<string>, config: array<string, mixed>|null}
     */
    public function saveDraft(string $pageKey, mixed $doc, ?int $userId, ?int $shownRevision = null): array
    {
        $result = $this->sanitizer->sanitize($doc);

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'errors' => $result->errors, 'notes' => [], 'config' => null];
        }

        // 0.8.0 표시 맥락: 홈이 아닌 템플릿은 폭 「전체」를 저장하지 않는다
        $context = DisplayContext::fullWidthErrors($pageKey, $result->config);

        if ($context !== []) {
            return ['ok' => false, 'errors' => $context, 'notes' => [], 'config' => null];
        }

        $this->store->saveDraft($pageKey, $result->config, SchemaMigrator::CURRENT, $userId, $shownRevision);
        $this->invalidator->draftChanged($pageKey);

        return ['ok' => true, 'errors' => [], 'notes' => $result->notes, 'config' => $result->config];
    }

    /**
     * 저장된 초안을 게시한다. 이전 게시본은 저장소가 이력으로 옮긴다(최근 5개, 종류 합).
     * `$shownRevision` (editor): the published revision the dialog was shown with. When the draft is based on another
     * revision than the current published one (direct edits in between would be lost) and the editor had not seen the
     * current one, nothing is written (`stale_changed`) — the editor reloads and shows the warning. null (artisan): as before.
     *
     * @return array{ok: bool, error: string|null, revision: int}
     */
    public function publish(string $pageKey, ?int $userId, ?int $shownRevision = null): array
    {
        $row = $this->store->find($pageKey, PageStore::STATUS_DRAFT);

        if ($row === null) {
            return ['ok' => false, 'error' => 'no_draft', 'revision' => 0];
        }

        if ($shownRevision !== null) {
            $pair = $this->store->pair($pageKey);
            $now = $pair['published']['revision'] ?? null;

            if ($now !== null && ($pair['draft']['revision'] ?? 0) !== $now && $shownRevision !== $now) {
                return ['ok' => false, 'error' => 'stale_changed', 'revision' => 0];
            }
        }

        $result = $this->sanitizer->sanitize($row['config']);

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'error' => 'invalid_draft', 'revision' => 0];
        }

        $revision = $this->store->publish($pageKey, $result->config, SchemaMigrator::CURRENT, $userId);
        $this->invalidator->published($pageKey);

        return ['ok' => true, 'error' => null, 'revision' => $revision];
    }

    /**
     * 초안 행만 지운다(게시본·이력은 그대로).
     *
     * @return int 지운 줄 수(0 또는 1)
     */
    public function discardDraft(string $pageKey): int
    {
        $deleted = $this->store->clear($pageKey, PageStore::STATUS_DRAFT);
        $this->invalidator->draftChanged($pageKey);

        return $deleted;
    }

    /**
     * @return list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null}>
     */
    public function history(string $pageKey): array
    {
        return $this->store->historyList($pageKey);
    }

    /**
     * 이력 한 줄을 초안으로 가져온다. 게시하지 않는다.
     *
     * @return array{ok: bool, error: string|null, revision: int}
     */
    public function restoreToDraft(string $pageKey, int $historyId, ?int $userId): array
    {
        $row = $this->store->historyFind($pageKey, $historyId);

        if ($row === null) {
            return ['ok' => false, 'error' => 'history_not_found', 'revision' => 0];
        }

        $result = $this->sanitizer->sanitize($row['config']);

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'error' => 'invalid_history', 'revision' => 0];
        }

        // 0.8.0 표시 맥락: 옛 이력의 폭 「전체」는 템플릿이면 본문 폭으로 가져온다(되돌리기는 막지 않음)
        // 0.8.0: the restored draft replaces the draft — based on the published revision now
        $this->store->replaceDraft($pageKey, DisplayContext::contentWidthOnly($pageKey, $result->config), SchemaMigrator::CURRENT, $userId);
        $this->invalidator->draftChanged($pageKey);

        return ['ok' => true, 'error' => null, 'revision' => $row['revision']];
    }

    /**
     * @return array{_meta: array{version: int}, sections: list<never>}
     */
    public static function emptyConfig(): array
    {
        return ['_meta' => ['version' => SchemaMigrator::CURRENT], 'sections' => []];
    }
}
