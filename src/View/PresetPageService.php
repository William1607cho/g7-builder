<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;

/**
 * 공개 미리보기 `?preset=<id>` 화면 데이터(1d-2, 명령서 4-5) — 프리셋 파일을 저장된 데이터와 같은 정제기·화면 빌더로 그린다.
 *
 * - DB 에 아무것도 쓰지 않는다(초안·게시본·이력과 무관). 화면 데이터 캐시에도 넣지 않는다(파일이 작고 정제가 싸다).
 * - 판 번호는 0, `is_preset: true`·`preset: <id>` 를 덧붙인다. 초안 표식(`is_draft`)은 붙이지 않는다.
 * - 허용 목록 밖 id·깨진 파일이면 null — 호출처는 `?preset` 이 없는 것과 같게 처리한다.
 */
final class PresetPageService
{
    public function __construct(
        private readonly PresetRegistry $presets,
        private readonly PageSanitizer $sanitizer,
        private readonly PageViewBuilder $builder,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function view(string $id): ?array
    {
        $doc = $this->presets->get($id);

        if ($doc === null) {
            return null;
        }

        $result = $this->sanitizer->sanitize($doc['page']);

        if (! $result->ok || $result->config === null) {
            return null;
        }

        return $this->builder->build($result->config, 0) + ['is_preset' => true, 'preset' => $id];
    }

    /**
     * 블록 데이터 캐시의 preset 칸(`<id>@<내용 해시>`).
     */
    public function cacheTag(string $id): ?string
    {
        return $this->presets->cacheTag($id);
    }
}
