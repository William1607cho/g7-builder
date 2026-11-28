<?php

namespace Plugins\G7\Builder\Data;

/**
 * 갤러리·웹진 블록이 게시판 글 목록(썸네일 포함)을 얻는 통로(1d-1) — 구현은 {@see BoardGallerySource}.
 * {@see BoardSource} 와 같은 까닭으로 인터페이스로 둔다(빌더 안쪽 계약).
 */
interface GallerySource
{
    /**
     * @param  array{id: int, slug: string, name: string}  $board  문맥 기준 열람 가능 판정이 끝난 게시판
     * @return array<int, array<string, mixed>>
     */
    public function ofBoard(array $board, Audience $audience): array;
}
