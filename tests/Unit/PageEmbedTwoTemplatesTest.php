<?php

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Data\Blocks\GalleryData;
use Plugins\G7\Builder\Data\Blocks\HtmlData;
use Plugins\G7\Builder\Data\Blocks\PopularData;
use Plugins\G7\Builder\Data\Blocks\RecentData;
use Plugins\G7\Builder\Data\Blocks\TickerData;
use Plugins\G7\Builder\Data\Blocks\WebzineData;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Embed\PageEmbedder;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\View\BlockDataService;

/*
 * A page with several templates — which templates exist is looked up once for the whole body, and the boards
 * the visitor may read are worked out once per audience for the whole page (not again for every template).
 * Helpers: g7b_embed_env / g7b_embed_doc (EmbedPublicTest), G7bFakeBoards / g7b_bot_view / g7b_bot_service-like set up
 * (BotAudienceTest) — both files are read before this one.
 */

/** Counts readableBoards() calls; answers like G7bFakeBoards */
final class G7bCountingBoards implements BoardSource
{
    public int $readable = 0;

    public function __construct(private readonly G7bFakeBoards $inner) {}

    public function readableBoards(Audience $audience): array
    {
        $this->readable++;

        return $this->inner->readableBoards($audience);
    }

    public function recentOfBoard(int $boardId): array
    {
        return $this->inner->recentOfBoard($boardId);
    }

    public function popular(string $period, int $limit): array
    {
        return $this->inner->popular($period, $limit);
    }

    public function categoriesOf(array $ids): array
    {
        return $this->inner->categoriesOf($ids);
    }
}

T::case('template existence: one lookup for every distinct template in the page body', function (): void {
    [$embeds, $editor, $bundles] = g7b_embed_env();
    foreach (['a', 'b', 'c'] as $n) {
        $bundles->create('embed-'.$n, strtoupper($n), 1);
        $editor->saveDraft('embed-'.$n, g7b_embed_doc('text '.$n), 1);
        $editor->publish('embed-'.$n, 1);
    }
    $fill = static fn (array $view, string $key, Audience $audience): array => [BlockDataService::strip($view), false];
    $embedder = new PageEmbedder($embeds, null, null, $fill);
    $body = '<p>[g7-builder:a]</p><p>[g7-builder:b]</p><p>[g7-builder:nope]</p><p>[g7-builder:c]</p><p>[g7-builder:a]</p>';
    G7bDb::$metaLookups = 0;
    $out = $embedder->embed(['id' => 7, 'content' => $body, 'content_mode' => 'html'], Audience::caller());
    T::same(1, G7bDb::$metaLookups, 'one template lookup for 4 distinct names');
    T::same(['a', 'b', 'nope', 'c', 'a'], array_column($out['segments'], 'name'), 'segments in body order');
    T::same(['text a', 'text b', null, 'text c', 'text a'], array_map(static fn (array $s): ?string => $s['sections'][0]['cols'][0]['blocks'][0]['title'] ?? null, $out['segments']), 'published text of each known template, unknown name empty');
    G7bDb::$metaLookups = 0;
    $embedder->embed(['id' => 7, 'content' => '<p>no code</p>', 'content_mode' => 'html'], Audience::caller());
    T::same(0, G7bDb::$metaLookups, 'a page without codes: no lookup');
});

T::case('readable boards: not asked for by a page of HTML blocks only', function (): void {
    $boards = new G7bCountingBoards(new G7bFakeBoards);
    $service = new BlockDataService(BlockRegistry::defaults(), $boards, new ExtensionContract(new G7bFakePlugins), new BlockDataCache, static fn (string $class) => new HtmlData);
    $out = $service->fill(['has_sections' => true, 'sections' => [['cols' => [['blocks' => [['type' => 'html', 'title' => 't', '_data' => ['html' => '<p>a</p>']]]]]]]], 'embed-a', 1, false, Audience::caller());
    T::same(['<p>a</p>', 0, false], [$out['sections'][0]['cols'][0]['blocks'][0]['html'], $boards->readable, $service->blocksFailed()], 'filled without a board lookup');
});

T::case('readable boards: worked out once per audience for the whole page', function (): void {
    $boards = new G7bCountingBoards(new G7bFakeBoards);
    $gallery = new G7bFakeGallery;
    $cache = new BlockDataCache;
    $contracts = new ExtensionContract(new G7bFakePlugins);
    $providers = [
        RecentData::class => new RecentData($boards), PopularData::class => new PopularData($boards), TickerData::class => new TickerData($boards),
        GalleryData::class => new GalleryData($gallery), WebzineData::class => new WebzineData($gallery, $contracts, $cache), HtmlData::class => new HtmlData,
    ];
    $service = new BlockDataService(BlockRegistry::defaults(), $boards, $contracts, $cache, static fn (string $class) => $providers[$class]);
    $view = g7b_bot_view();
    $a = $service->fill($view, 'embed-a', 1, false, Audience::caller());
    $b = $service->fill($view, 'embed-b', 1, false, Audience::caller());
    T::same(1, $boards->readable, 'two templates, same audience: readable boards once');
    T::same(g7b_post_ids($a), g7b_post_ids($b), 'same posts for both templates');
    $service->fill($view, 'embed-c', 1, false, Audience::guest());
    T::same(2, $boards->readable, 'another audience: worked out again');
});

T::case('the page embedder keeps one data service for the whole page', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Embed/PageEmbedder.php');
    T::same(1, substr_count($src, '$this->service ??= $data ?? app(BlockDataService::class);'), 'one service, made on first use');
});
