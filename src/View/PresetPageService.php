<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\PageSanitizer;

/**
 * 공개 미리보기 `?preset=<id>` 화면 데이터(1d-2, 명령서 4-5) — 프리셋 파일을 저장된 데이터와 같은 정제기·화면 빌더로 그린다.
 *
 * - DB 에 아무것도 쓰지 않는다(초안·게시본·이력과 무관). 화면 데이터 캐시에도 넣지 않는다(파일이 작고 정제가 싸다).
 * - 판 번호는 0, `is_preset: true`·`preset: <id>` 를 덧붙인다. 초안 표식(`is_draft`)은 붙이지 않는다.
 * - 허용 목록 밖 id·깨진 파일이면 null — 호출처는 `?preset` 이 없는 것과 같게 처리한다.
 * - Slot numbers `1`–`4` ({@see PresetSlots}): an overwritten slot only when `$privileged` (builder permission) —
 *   `preset: "<N>"`, cache tag `slot<N>@<stored text hash>`, `modified: true` (the caller answers `private, no-store`).
 *   Otherwise the slot's bundled default, answered exactly like its string id (same body, same cache tag).
 */
final class PresetPageService
{
    public function __construct(
        private readonly PresetRegistry $presets,
        private readonly PageSanitizer $sanitizer,
        private readonly PageViewBuilder $builder,
        private readonly ?PresetSlots $slots = null,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function view(string $id, bool $privileged = false): ?array
    {
        return $this->resolve($id, $privileged)['view'] ?? null;
    }

    /**
     * 블록 데이터 캐시의 preset 칸(`<id>@<내용 해시>`, overwritten slot `slot<N>@<hash>`).
     */
    public function cacheTag(string $id, bool $privileged = false): ?string
    {
        return $this->resolve($id, $privileged)['tag'] ?? null;
    }

    /**
     * @return array{view: array<string, mixed>, tag: string, modified: bool}|null
     */
    public function resolve(string $flag, bool $privileged = false): ?array
    {
        $slot = PresetSlots::number($flag);

        if ($slot !== null && $privileged && $this->slots !== null) {
            $row = $this->slots->find($slot);

            $view = $row === null ? null : $this->draw($row['page'], (string) $slot, $row['from']);

            // a stored slot that no longer sanitises (e.g. a block type removed later) falls back to the default
            if ($view !== null) {
                return ['view' => $view, 'tag' => 'slot'.$slot.'@'.$row['hash'], 'modified' => true];
            }
        }

        $id = $slot !== null ? PresetSlots::DEFAULTS[$slot] : PresetRegistry::validId($flag);
        $doc = $id === null ? null : $this->presets->get($id);
        $tag = $id === null ? null : $this->presets->cacheTag($id);
        $view = $doc === null ? null : $this->draw($doc['page'], $id);

        return $view === null || $tag === null ? null : ['view' => $view, 'tag' => $tag, 'modified' => false];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function draw(mixed $page, string $id, ?string $from = null): ?array
    {
        // an overwritten slot of an older schema: read as a layout of the template it came from (0.9.0 widths)
        $result = $this->sanitizer->sanitize($page, $from);

        if (! $result->ok || $result->config === null) {
            return null;
        }

        return $this->builder->build($result->config, 0) + ['is_preset' => true, 'preset' => $id];
    }
}
