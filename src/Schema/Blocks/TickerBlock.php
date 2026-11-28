<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `ticker` — 뉴스 티커(고른 게시판들의 최신글을 한 줄씩 넘긴다, 비밀글은 뺀다). home-widgets `ticker` 위젯 흡수.
 * 감싸개는 카드가 아니라 티커 띠 자체다(overlay). 움직임은 CSS 만(빌더 `gbuilder-ticker-*`, JS 핸들러 없음).
 * 데이터: {@see \Plugins\G7\Builder\Data\Blocks\TickerData}
 */
final class TickerBlock extends BoardListBlock
{
    public function type(): string
    {
        return 'ticker';
    }

    protected function defaultIcon(): string
    {
        return 'bullhorn';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\TickerData::class;
    }

    protected function defaultLimit(): int
    {
        return 5;
    }

    /**
     * 1d-1(4-3): home-widgets 0.5.0 티커 기본값으로 되돌림 — 게시판 1개(slug `notice`, `HomeLayoutService::DEFAULT_TICKER_SLUG`).
     * `notice` 게시판이 없으면(또는 볼 수 없으면) 원본처럼 고른 게시판 없음 → 목록이 비어 티커를 그리지 않는다.
     */
    protected function defaultBoardSlug(): ?string
    {
        return 'notice';
    }

    protected function wrapClass(): string
    {
        return 'gbuilder:min-w-0';
    }

    /** 제목은 띠 안 왼쪽 이름표로 그린다(카드 머리 없음) */
    protected function card(): bool
    {
        return false;
    }

    /** home-widgets 티커처럼 목록이 비면 아무것도 그리지 않는다 */
    protected function sharedEmpty(): bool
    {
        return false;
    }
}
