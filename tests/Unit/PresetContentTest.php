<?php

use App\Contracts\Repositories\PluginRepositoryInterface;
use Illuminate\Support\Facades\Cache;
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
use Plugins\G7\Builder\Data\GallerySource;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PresetPageService;

/*
 * Contents of the four presets: the screen holds up with zero board posts, boards are slug or "all" only, and each
 * preset has one h1.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';

final class G7bEmptyBoards implements BoardSource
{
    public function readableBoards(Audience $audience): array
    {
        return [['id' => 1, 'slug' => 'notice', 'name' => '공지'], ['id' => 2, 'slug' => 'free', 'name' => '자유']];
    }

    public function recentOfBoard(int $boardId): array
    {
        return [];
    }

    public function popular(string $period, int $limit): array
    {
        return [];
    }

    public function categoriesOf(array $ids): array
    {
        return [];
    }
}

final class G7bEmptyGallery implements GallerySource
{
    public function ofBoard(array $board, Audience $audience): array
    {
        return [];
    }
}

final class G7bNoPlugins implements PluginRepositoryInterface
{
    public function findActiveByIdentifier(string $identifier): mixed
    {
        return null;
    }
}

function g7b_preset_fill(string $id): array
{
    Cache::$store = [];
    $registry = new PresetRegistry(dirname(__DIR__, 2));
    $svc = new PresetPageService($registry, new PageSanitizer(BlockRegistry::defaults()), new PageViewBuilder(BlockRegistry::defaults()));
    $boards = new G7bEmptyBoards;
    $gallery = new G7bEmptyGallery;
    $cache = new BlockDataCache(static fn (): bool => false);
    $contracts = new ExtensionContract(new G7bNoPlugins);
    $providers = [
        RecentData::class => new RecentData($boards), PopularData::class => new PopularData($boards), TickerData::class => new TickerData($boards),
        GalleryData::class => new GalleryData($gallery), WebzineData::class => new WebzineData($gallery, $contracts, $cache), HtmlData::class => new HtmlData,
    ];
    $data = new BlockDataService(BlockRegistry::defaults(), $boards, $contracts, $cache, static fn (string $c) => $providers[$c]);

    return $data->fill((array) $svc->view($id), 'home', 0, false, Audience::guest(), (string) $registry->cacheTag($id));
}

T::case('4-4 프리셋 4종 — 게시판 글 0 이어도 그려진다(목록은 빈 목록 + 빈 문구, _data 없음)', function (): void {
    foreach (PresetRegistry::IDS as $id) {
        $v = g7b_preset_fill($id);
        T::same(true, $v['has_sections'], "{$id}: 섹션 있음");
        $h1 = 0;
        foreach ($v['sections'] as $s) {
            foreach ($s['cols'] as $c) {
                foreach ($c['blocks'] as $b) {
                    T::same(false, array_key_exists('_data', $b), "{$id} {$b['id']}: _data 지움");
                    if (($b['list'] ?? false) === true) {
                        T::same([], $b['items'] ?? null, "{$id} {$b['id']}: 빈 목록");
                        T::true(($b['empty_text'] ?? '') !== '', "{$id} {$b['id']}: 빈 목록 문구");
                    }
                    if ($b['type'] === 'hero' && ($b['is_h1'] ?? false) === true && ($b['has_title'] ?? false) === true) {
                        $h1++;
                    }
                }
            }
        }
        T::same(1, $h1, "{$id}: h1 하나");
    }
});

T::case('4-4 프리셋 데이터 캐시 칸 — <id>@<해시>, 키 종류는 없음 + 4개', function (): void {
    $tag = (string) (new PresetRegistry(dirname(__DIR__, 2)))->cacheTag('landing');
    $c = new BlockDataCache(static fn (): bool => false);
    $c->scope('home', 0, false, $tag, Audience::guest());
    T::true(str_contains($c->key('recent:1:20'), ':home:0:'.$tag.':p:g:recent:1:20'), '키 = 페이지·판·preset(id@해시)·draft·만든 쪽');
    $c->scope('home', 0, false);
    T::true(str_contains($c->key('recent:1:20'), ':home:0:-:p:g:'), 'preset 없으면 -');
    $tags = array_map(static fn (string $id): ?string => (new PresetRegistry(dirname(__DIR__, 2)))->cacheTag($id), [...PresetRegistry::IDS, 'LANDING', '../landing', 'x']);
    T::same(4, count(array_unique(array_filter($tags))), '허용 목록 밖은 칸 없음(종류 4 + 없음)');
});
