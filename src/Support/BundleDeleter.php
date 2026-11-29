<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Store\BundleStore;
use Plugins\G7\Builder\View\PageCache;
use Throwable;

/**
 * 묶음 지우기(2a, 명령서 5-4) — 관리자 API·artisan 이 함께 쓴다.
 *
 * 기록·초안·게시본·이력을 한 트랜잭션으로 지운 뒤({@see BundleStore::delete()}) 캐시를 정리한다:
 * 화면 데이터 포인터를 지우고, 블록 데이터 세대를 올린다(같은 이름을 다시 만들면 판 번호가 1부터 다시 쓰이므로 옛 블록 데이터가
 * 짧게라도 읽히지 않게). 2b: 일반 페이지 봇 캐시도 비운다({@see PageShowCache}). 홈·형식 틀린 키·없는 묶음은 지우지 않는다.
 */
final class BundleDeleter
{
    public function __construct(
        private readonly BundleStore $bundles,
        private readonly PageCache $pages,
        private readonly BlockDataCache $data,
    ) {}

    /**
     * @return array{pages: int, history: int}|null 지운 줄 수(지우지 않았으면 null)
     */
    public function delete(string $pageKey): ?array
    {
        $deleted = $this->bundles->delete($pageKey);

        if ($deleted !== null) {
            $this->afterDelete($pageKey);
        }

        return $deleted;
    }

    private function afterDelete(string $pageKey): void
    {
        try {
            $this->pages->forget($pageKey);
            $this->data->bump();
        } catch (Throwable $e) {
            // 캐시 정리 실패는 지우기를 되돌리지 않는다(포인터·세대 키는 수명이 짧다)
            SafeLog::warning('bundle cache cleanup failed', $e);
        }

        // 2b: 이 묶음을 넣은 일반 페이지의 봇 화면(커밋 뒤, 실패는 경고만)
        PageShowCache::invalidate();
    }
}
