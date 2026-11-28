<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Support\PageAccess;
use Plugins\G7\Builder\Support\PageKeys;

/**
 * 묶음(`embed-<이름>`) 공개 화면 데이터(2a, 명령서 5-3·설계 D-04·D-08·D-15 A) — **게시본만**.
 *
 * - 초안·프리셋 갈래가 없다(호출처가 `draft`·`preset` 을 넘기지 않는다 — 주어져도 무시).
 * - 없는 이름·게시본 없음·형식 틀린 키는 모두 같은 빈 화면 데이터({@see PageViewBuilder::empty()}) — 있는지 드러내지 않는다.
 * - 없는 이름은 캐시에도 쓰지 않는다(아무 이름으로나 캐시 키가 늘지 않게). 있는 묶음은 홈과 같은 게시본 서비스·캐시를 쓴다.
 */
final class EmbedPageService
{
    public function __construct(
        private readonly PublishedPageService $published,
        private readonly PageAccess $access,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function view(string $pageKey): array
    {
        if (! PageKeys::isEmbed($pageKey) || ! $this->access->known($pageKey)) {
            return PageViewBuilder::empty();
        }

        return $this->published->view($pageKey);
    }
}
