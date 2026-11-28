<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `webzine` — 웹진 최근글(썸네일 + 제목 + 요약 + 게시판·분류 + 날짜). home-widgets `webzine` 위젯 흡수.
 * 요약·썸네일은 g7-webzine-addon 공개 계약 `WebzineCards`(있을 때만). 애드온이 없거나 꺼지면 같은 칸 값
 * (제목·아이콘·게시판·개수)으로 최근 게시물(`recent`)을 대신 그린다.
 * 데이터: {@see \Plugins\G7\Builder\Data\Blocks\WebzineData}
 */
final class WebzineBlock extends BoardListBlock
{
    public function type(): string
    {
        return 'webzine';
    }

    protected function defaultIcon(): string
    {
        return 'newspaper';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\WebzineData::class;
    }

    protected function defaultLimit(): int
    {
        return 5;
    }
}
