<?php

namespace Plugins\G7\Builder\Store;

/**
 * 페이지 구성 저장소 계약 — 편집 서비스가 이 계약에만 기대어 단위 테스트에서 가짜로 바꿀 수 있게 한다.
 *
 * 구현은 {@see PageStore} 하나다.
 */
interface PageRepository
{
    /**
     * @return array{config: array<string, mixed>, revision: int, schema_version: int, updated_at: string|null}|null
     */
    public function find(string $pageKey, string $status): ?array;

    /**
     * @param  array<string, mixed>  $config  정제된 구성
     */
    public function saveDraft(string $pageKey, array $config, int $schemaVersion, ?int $userId): void;

    /**
     * @param  array<string, mixed>  $config  정제된 구성
     * @return int 새 게시 판 번호
     */
    public function publish(string $pageKey, array $config, int $schemaVersion, ?int $userId): int;

    /**
     * @return int 지운 줄 수(0 또는 1)
     */
    public function clear(string $pageKey, string $status): int;

    /**
     * 이력 목록 — 시각·수정자 id·판 번호만(구성 본문은 싣지 않는다). 최근 것부터.
     *
     * @return list<array{id: int, revision: int, updated_by: int|null, published_at: string|null, archived_at: string|null}>
     */
    public function historyList(string $pageKey): array;

    /**
     * 프리셋을 초안에 적용 — 현재 구성 백업(이력 `preset_backup`) → 초안 쓰기, 한 트랜잭션(1d-2). 게시본은 바꾸지 않는다.
     *
     * @param  array<string, mixed>  $config  정제된 프리셋 구성
     * @return int|null 백업 이력 id(백업할 것이 없었으면 null)
     */
    public function applyPreset(string $pageKey, array $config, int $schemaVersion, ?int $userId, string $presetId): ?int;

    /**
     * 이력 한 줄의 구성.
     *
     * @return array{config: array<string, mixed>, revision: int, schema_version: int}|null
     */
    public function historyFind(string $pageKey, int $historyId): ?array;
}
