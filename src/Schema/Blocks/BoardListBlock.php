<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * 게시판 글 목록 블록의 공통 칸 — 게시판 선택(전체·포함·제외 + id 최대 500), 개수(종류별 범위).
 *
 * 범위·기본값은 home-widgets 0.5.0 위젯과 같다(최근글·인기글·티커·갤러리·웹진 모두 1~20).
 * 게시판 선택 기본값은 `all`(home-widgets 의 「포함 안 함 목록 빈 값」과 같은 결과 — 열람 가능 전체).
 * 1d-1(4-3): 기본 게시판 slug 가 있는 종류(티커 `notice`)는 기본값이 「포함 + 그 slug 게시판 하나」다
 * (서버 기본값은 slug 표식 — {@see \Plugins\G7\Builder\Data\BoardScope::resolve()} 가 열람 가능 게시판에서 id 로 푼다.
 * 관리자 화면은 새 블록을 추가할 때 게시판 목록에서 그 id 를 바로 채운다).
 */
abstract class BoardListBlock extends DataBlock
{
    public const LIMIT_MIN = 1;

    public const LIMIT_MAX = 20;

    abstract protected function defaultLimit(): int;

    /** 기본으로 고를 게시판 slug(없으면 전체 게시판) */
    protected function defaultBoardSlug(): ?string
    {
        return null;
    }

    /**
     * 종류 전용 칸(게시판·개수 뒤).
     *
     * @return array<string, array<string, mixed>>
     */
    protected function extraFields(): array
    {
        return [];
    }

    protected function sharedEmpty(): bool
    {
        return true;
    }

    protected function ownFields(): array
    {
        $slug = $this->defaultBoardSlug();
        $boards = $slug === null
            ? ['kind' => 'boards', 'default' => ['mode' => 'all', 'ids' => []]]
            : ['kind' => 'boards', 'default' => ['mode' => 'only', 'ids' => [], 'slug' => $slug], 'default_slug' => $slug];

        return [
            'boards' => $boards,
            'limit' => ['kind' => 'int', 'min' => self::LIMIT_MIN, 'max' => self::LIMIT_MAX, 'default' => $this->defaultLimit()],
        ] + $this->extraFields();
    }
}
