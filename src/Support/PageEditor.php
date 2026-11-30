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
        $published = null;

        foreach ([PageStore::STATUS_DRAFT, PageStore::STATUS_PUBLISHED] as $status) {
            $row = $this->store->find($pageKey, $status);

            if ($row === null) {
                continue;
            }

            $result = $this->sanitizer->sanitize($row['config']);

            if ($result->ok && $result->config !== null) {
                if ($status === PageStore::STATUS_DRAFT) {
                    $published = $this->publishedConfig($pageKey);
                }

                return [
                    'source' => $status,
                    'config' => $result->config,
                    'revision' => $status === PageStore::STATUS_PUBLISHED ? $row['revision'] : 0,
                    'updated_at' => $row['updated_at'] ?? null,
                    'same_as_published' => $status === PageStore::STATUS_PUBLISHED
                        || ($published !== null && self::sameConfig($result->config, $published)),
                ];
            }
        }

        return ['source' => 'empty', 'config' => self::emptyConfig(), 'revision' => 0, 'updated_at' => null, 'same_as_published' => false];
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
     * @return array<string, mixed>|null
     */
    private function publishedConfig(string $pageKey): ?array
    {
        $row = $this->store->find($pageKey, PageStore::STATUS_PUBLISHED);

        if ($row === null) {
            return null;
        }

        $result = $this->sanitizer->sanitize($row['config']);

        return $result->ok ? $result->config : null;
    }

    /**
     * 초안 저장.
     *
     * @return array{ok: bool, errors: list<string>, notes: list<string>, config: array<string, mixed>|null}
     */
    public function saveDraft(string $pageKey, mixed $doc, ?int $userId): array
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

        $this->store->saveDraft($pageKey, $result->config, SchemaMigrator::CURRENT, $userId);
        $this->invalidator->draftChanged($pageKey);

        return ['ok' => true, 'errors' => [], 'notes' => $result->notes, 'config' => $result->config];
    }

    /**
     * 저장된 초안을 게시한다. 이전 게시본은 저장소가 이력으로 옮긴다(최근 10개).
     *
     * @return array{ok: bool, error: string|null, revision: int}
     */
    public function publish(string $pageKey, ?int $userId): array
    {
        $row = $this->store->find($pageKey, PageStore::STATUS_DRAFT);

        if ($row === null) {
            return ['ok' => false, 'error' => 'no_draft', 'revision' => 0];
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
        $this->store->saveDraft($pageKey, DisplayContext::contentWidthOnly($pageKey, $result->config), SchemaMigrator::CURRENT, $userId);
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
