<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\PostLists;
use Plugins\G7\Builder\Data\WikiBoards;
use Plugins\G7\Builder\Schema\Blocks\PopularBlock;

/**
 * 인기글 데이터(기간 탭 3개를 한 응답에). 원본: g7-home-widgets v0.5.0 src/Home/Widgets/PopularWidget.php `data()`(복사).
 *
 * 코어 인기글 캐시(`getCachedPopularPosts`, 비밀글 제외·열람 권한 적용)의 풀에서 고른 게시판 글만 남긴다.
 * 고른 게시판이 적으면 개수보다 적게 나올 수 있다(부족 허용). 작성자 칸은 싣지 않는다.
 *
 * 1d-1: 코어 인기글 결과는 현재 인증 사용자 기준으로 걸러져 온다. 남기는 게시판은 문맥({@see Audience}) 기준 게시판
 * (`$boards`)뿐이라, 봇 경로(비회원 기준)에서는 로그인 요청이어도 비회원이 못 보는 게시판 글이 남지 않는다.
 */
final class PopularData implements BlockData
{
    public const ITEM_KEYS = ['id', 'board_slug', 'board_name', 'title', 'category', 'created_at',
        'created_at_formatted', 'view_count', 'comment_count'];

    public function __construct(private readonly BoardSource $source) {}

    public function type(): string
    {
        return 'popular';
    }

    public function usesBoards(): bool
    {
        return true;
    }

    public function data(array $input, array $boards, Audience $audience): array
    {
        $slugs = array_column($boards, 'slug');
        $limit = (int) ($input['limit'] ?? 10);
        $active = in_array($input['period'] ?? null, PopularBlock::PERIODS, true) ? $input['period'] : 'week';
        $lists = [];

        foreach (PopularBlock::PERIODS as $period) {
            $lists[$period] = $slugs === [] ? [] : PostLists::keepBoards($this->source->popular($period, $limit), $slugs, $limit);
        }

        // 코어 인기글 결과에는 분류가 없다 — 세 기간 글 id 를 모아 분류만 한 번에 읽는다.
        $categories = $this->source->categoriesOf(array_column(array_merge(...array_values($lists)), 'id'));

        return self::assemble($lists, $active, $categories, array_column($boards, 'name', 'slug'), WikiBoards::slugsIn($boards),
            static fn (string $period): string => (string) __('g7-builder::messages.blocks.periods.'.$period));
    }

    /**
     * 순수 조립.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $lists  기간 => 고른 게시판 글
     * @param  array<int, string|null>  $categories
     * @param  array<string, string>  $namesBySlug
     * @param  array<int, string>  $wikiSlugs
     * @param  callable(string): string  $label
     * @return array{period: string, periods: list<array<string, mixed>>}
     */
    public static function assemble(array $lists, string $active, array $categories, array $namesBySlug, array $wikiSlugs, callable $label): array
    {
        $periods = [];

        foreach (PopularBlock::PERIODS as $period) {
            $items = PostLists::fillBoardNames($lists[$period] ?? [], $namesBySlug);
            $items = PostLists::withCategory($items, $categories, $wikiSlugs);
            $periods[] = [
                'key' => $period,
                'label' => $label($period),
                'active' => $period === $active,
                'items' => PostLists::pick($items, self::ITEM_KEYS),
            ];
        }

        return ['period' => $active, 'periods' => $periods];
    }
}
