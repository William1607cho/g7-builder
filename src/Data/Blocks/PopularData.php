<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\PostLists;
use Plugins\G7\Builder\Data\WikiBoards;
use Plugins\G7\Builder\Schema\Blocks\PopularBlock;

/**
 * Popular posts data (all three period tabs in one answer). Taken from `data()` of the g7-home-widgets v0.5.0 popular
 * widget (copied).
 *
 * Only posts of the chosen boards are kept from the core popular posts pool (`getCachedPopularPosts` — secret posts
 * left out, read permission applied). With few chosen boards fewer posts than asked may come back (accepted). No
 * author field is sent.
 *
 * The core popular result comes filtered for the current signed-in user. Only boards of the context
 * ({@see Audience}, `$boards`) are kept, so on the bot path (as a guest) no post of a board a guest cannot read is left,
 * even for a signed-in request.
 */
final class PopularData implements BlockData
{
    public const ITEM_KEYS = ['id', 'board_slug', 'board_name', 'title', 'category', 'created_at',
        'created_at_formatted', 'view_count', 'comment_count'];

    public function __construct(private readonly BoardSource $source) {}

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

        // the core popular result has no categories — collect the post ids of all three periods and read them at once
        $categories = $this->source->categoriesOf(array_column(array_merge(...array_values($lists)), 'id'));

        return self::assemble($lists, $active, $categories, array_column($boards, 'name', 'slug'), WikiBoards::slugsIn($boards),
            static fn (string $period): string => (string) __('g7-builder::messages.blocks.periods.'.$period));
    }

    /**
     * Plain assembly.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $lists  period => posts of the chosen boards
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
