<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * `popular` — 인기글(기간 탭 이번주·이번달·1년을 한 응답에). home-widgets `popular` 위젯 흡수.
 * `period` 는 처음 열린 탭. 탭 전환은 브라우저 상태만 바꾼다(재호출 없음). 봇 화면은 처음 탭 목록만 그린다.
 * 데이터: {@see \Plugins\G7\Builder\Data\Blocks\PopularData}
 */
final class PopularBlock extends BoardListBlock
{
    public const PERIODS = ['week', 'month', 'year'];

    public function type(): string
    {
        return 'popular';
    }

    protected function defaultIcon(): string
    {
        return 'fire';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\PopularData::class;
    }

    protected function defaultLimit(): int
    {
        return 10;
    }

    /** 기간마다 빈 문구를 따로 그린다 */
    protected function sharedEmpty(): bool
    {
        return false;
    }

    protected function extraFields(): array
    {
        return [
            'period' => ['kind' => 'enum', 'values' => self::PERIODS, 'default' => 'week'],
        ];
    }
}
