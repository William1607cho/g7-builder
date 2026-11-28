<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;

/**
 * 블록 한 종류의 요청별 데이터 조립(1c). 블록 선언({@see \Plugins\G7\Builder\Schema\Blocks\DataBlock})과 짝이다.
 *
 * 권한·비밀글·삭제글 판정은 하지 않는다 — 코어 게시판 서비스가 판정한 결과만 받아 합치고 자른다
 * (home-widgets `HomeWidget::data()` 와 같은 규칙).
 */
interface BlockData
{
    /** 블록 종류 이름(선언의 `type()` 과 같다) */
    public function type(): string;

    /** 게시판 선택을 쓰는가(HTML 은 쓰지 않는다) */
    public function usesBoards(): bool;

    /**
     * @param  array<string, mixed>  $input  정제된 종류 전용 칸 값(`_data`)
     * @param  array<int, array{id: int, slug: string, name: string}>  $boards  이 블록이 쓸 게시판(문맥 기준 권한·선택 적용 끝)
     * @param  Audience  $audience  누구 기준인가(1d-1 — 봇 경로는 비회원 기준). 게시판 밖 판단(캐시 여부 등)도 이 값으로 한다
     * @return array<string, mixed> 블록 노드가 읽는 데이터(`items`·`periods`·`html` 등)
     */
    public function data(array $input, array $boards, Audience $audience): array;
}
