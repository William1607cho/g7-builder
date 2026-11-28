<?php

namespace Plugins\G7\Builder\Data;

/**
 * 블록 제공자가 게시판 글을 얻는 통로(1d-1) — 구현은 {@see BoardPostsSource}(코어 게시판 서비스 어댑터).
 *
 * 인터페이스로 둔 까닭: 봇 경로 비회원 강제(명령서 4-1)를 프레임워크 없이 시험하려고(가짜 원천을 넣는다).
 * 빌더 안쪽 계약이다 — 다른 확장에 공개하지 않는다.
 */
interface BoardSource
{
    /**
     * 문맥 기준 열람 가능 활성 게시판(코어 표시 순서).
     *
     * @return array<int, array{id: int, slug: string, name: string}>
     */
    public function readableBoards(Audience $audience): array;

    /**
     * 게시판별 최근글(사용자와 무관한 안전집합 — 삭제·답글·미발행 제외, `is_secret` 값 포함).
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentOfBoard(int $boardId): array;

    /**
     * 인기글 풀(코어 캐시 — 비밀글 제외). 게시판 범위는 제공자가 문맥 기준 게시판으로 다시 좁힌다.
     *
     * @return array<int, array<string, mixed>>
     */
    public function popular(string $period, int $limit): array;

    /**
     * @param  array<int, int>  $ids
     * @return array<int, string|null>
     */
    public function categoriesOf(array $ids): array;
}
