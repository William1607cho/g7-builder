<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SchemaMigrator;
use Plugins\G7\Builder\Store\PageRepository;

/**
 * 관리자 「초안에 적용」(1d-2, 명령서 4-6) — 프리셋 → 정제 → 게시판 slug 풀기 → 저장소 한 트랜잭션(백업 → 초안).
 *
 * - 입력은 프리셋 id 하나, 허용 목록 검증은 공개 미리보기와 같다({@see PresetRegistry::validId()}).
 * - 게시판 slug 표식은 적용 때 관리자(호출자) 기준 열람 게시판에서 id 로 푼다(관리자 칩이 고른 상태로 보이게 —
 *   공개 화면 표시 때의 `idBySlug` 와 같은 해석). 없는 slug 는 표식을 그대로 둔다 → 표시 때도 없으면 빈 목록(원본 티커와 같다).
 * - 게시본은 바꾸지 않는다. 권한은 라우트 미들웨어(`auth:sanctum` + `permission:admin,g7-builder.pages.manage`)가 판정한다.
 */
final class PresetApplier
{
    public function __construct(
        private readonly PageRepository $store,
        private readonly PageSanitizer $sanitizer,
        private readonly Invalidator $invalidator,
        private readonly PresetRegistry $presets,
        private readonly BoardSource $boards,
        private readonly ?PresetSlots $slots = null,
    ) {}

    /**
     * @return array{ok: bool, error: string|null, backup_id: int|null, preset: string|null}
     */
    public function apply(string $pageKey, mixed $presetFlag, ?int $userId): array
    {
        // a slot number 1–4 (the overwritten slot, else its bundled default) or a bundled id
        $slot = PresetSlots::number($presetFlag);
        $row = $slot === null || $this->slots === null ? null : $this->slots->find($slot);
        $id = $row !== null ? PresetSlots::key((int) $slot) : ($slot !== null ? PresetSlots::DEFAULTS[$slot] : PresetRegistry::validId($presetFlag));
        $page = $row !== null ? $row['page'] : ($id === null ? null : ($this->presets->get($id)['page'] ?? null));

        if ($id === null || $page === null) {
            return ['ok' => false, 'error' => 'invalid_preset', 'backup_id' => null, 'preset' => null];
        }

        // 0.9.0: an overwritten slot of an older schema is read as a layout of the template it came from (home content
        // → outer); the bundled files are already of the current schema
        $result = $this->sanitizer->sanitize($page, $row !== null ? $row['from'] : null);

        if (! $result->ok || $result->config === null) {
            return ['ok' => false, 'error' => 'invalid_preset', 'backup_id' => null, 'preset' => null];
        }

        $slugs = [];
        foreach ($this->boards->readableBoards(Audience::caller()) as $board) {
            $slugs[$board['slug']] ??= (int) $board['id'];
        }

        $config = self::resolveSlugs($result->config, $slugs);
        $backupId = $this->store->applyPreset($pageKey, $config, SchemaMigrator::CURRENT, $userId, $id);
        $this->invalidator->draftChanged($pageKey);

        return ['ok' => true, 'error' => null, 'backup_id' => $backupId, 'preset' => $id];
    }

    /**
     * 구성 안 모든 게시판 칸의 slug 표식(`{only, [], slug}`)을 id 로 푼다 — 순수 함수. 모르는 slug 는 표식 그대로.
     *
     * @param  array<string, mixed>  $config  정제된 구성
     * @param  array<string, int>  $idBySlug  열람 가능 게시판 slug => id
     * @return array<string, mixed>
     */
    public static function resolveSlugs(array $config, array $idBySlug): array
    {
        foreach ($config['sections'] ?? [] as $s => $section) {
            foreach ($section['columns'] ?? [] as $c => $column) {
                foreach ($column['blocks'] ?? [] as $b => $block) {
                    $boards = $block['props']['boards'] ?? null;

                    if (! is_array($boards) || ($boards['mode'] ?? '') !== 'only' || ($boards['ids'] ?? []) !== [] || ! is_string($boards['slug'] ?? null)) {
                        continue;
                    }

                    $found = $idBySlug[$boards['slug']] ?? null;

                    if (is_int($found) && $found > 0) {
                        $config['sections'][$s]['columns'][$c]['blocks'][$b]['props']['boards'] = ['mode' => 'only', 'ids' => [$found]];
                    }
                }
            }
        }

        return $config;
    }
}
