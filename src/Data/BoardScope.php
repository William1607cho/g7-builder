<?php

namespace Plugins\G7\Builder\Data;

/**
 * 블록 하나가 쓸 게시판 집합 계산 — 순수 클래스.
 * 원본: g7-home-widgets v0.5.0 src/Home/BoardScope.php(복사·이름공간만 바꿈, 1c 흡수 원칙 — 런타임 호출 없음).
 *
 * - `all`: 열람 가능 전체
 * - `only`: 열람 가능 ∩ 고른 목록
 * - `exclude`: 열람 가능 − 고른 목록(새로 만든 게시판은 자동으로 포함된다)
 *
 * 열람 가능 목록은 코어 `BoardService::getReadableActiveBoards()` 결과를 그대로 받는다 —
 * 권한 판정은 이 클래스가 하지 않는다. 설정은 "표시 여부"만 좁힐 수 있고 권한을 넓힐 수 없다.
 */
final class BoardScope
{
    /** @var array<int, array{id: int, slug: string, name: string}> id => 게시판 */
    private array $readable = [];

    /**
     * @param  iterable<array{id: int, slug: string, name: string}>  $readable  열람 가능 활성 게시판(코어 정렬 순서)
     */
    public function __construct(iterable $readable)
    {
        foreach ($readable as $board) {
            $this->readable[(int) $board['id']] = [
                'id' => (int) $board['id'],
                'slug' => (string) $board['slug'],
                'name' => (string) $board['name'],
            ];
        }
    }

    /**
     * 블록 설정의 `boards` 로 실제 쓸 게시판 목록을 정한다(코어 정렬 순서 유지).
     *
     * 열람 가능 목록 밖의 id 는 어떤 방식에서도 나오지 않는다.
     *
     * @param  array{mode?: string, ids?: array<int, int>}  $boards  정리된 선택
     * @return array<int, array{id: int, slug: string, name: string}>
     */
    public function resolve(array $boards): array
    {
        $mode = $boards['mode'] ?? 'all';
        $ids = array_fill_keys(array_map('intval', $boards['ids'] ?? []), true);

        // 1d-1(4-3): 기본 게시판 slug 표식 — 「포함 + 고른 것 없음 + slug」은 열람 가능 게시판 가운데 그 slug 의 id 하나로 푼다
        // (home-widgets 0.5.0 `HomeLayoutService::build()` 의 `idBySlug(notice)` 와 같은 자리). 없으면 원본처럼 빈 선택.
        if ($mode === 'only' && $ids === [] && is_string($boards['slug'] ?? null)) {
            $id = $this->idBySlug($boards['slug']);
            $ids = $id === null ? [] : [$id => true];
        }

        $out = [];
        foreach ($this->readable as $id => $board) {
            if ($mode === 'only' && ! isset($ids[$id])) {
                continue;
            }
            if ($mode === 'exclude' && isset($ids[$id])) {
                continue;
            }
            $out[] = $board;
        }

        return $out;
    }

    /**
     * 열람 가능 게시판 id 목록(코어 정렬 순서).
     *
     * @return array<int, int>
     */
    public function ids(): array
    {
        return array_keys($this->readable);
    }

    /**
     * 열람 가능 게시판 가운데 slug 가 일치하는 것의 id(1d-1 복원 — 원본 v0.5.0 `BoardScope::idBySlug()` 그대로).
     */
    public function idBySlug(string $slug): ?int
    {
        foreach ($this->readable as $id => $board) {
            if ($board['slug'] === $slug) {
                return $id;
            }
        }

        return null;
    }
}
