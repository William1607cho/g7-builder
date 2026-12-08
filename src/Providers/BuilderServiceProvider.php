<?php

namespace Plugins\G7\Builder\Providers;

use App\Extension\BasePluginServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Plugins\G7\Builder\Http\Middleware\NoStoreResponse;
use Plugins\G7\Builder\Console\Commands\PageClearCommand;
use Plugins\G7\Builder\Console\Commands\PageDeleteCommand;
use Plugins\G7\Builder\Console\Commands\PageExportCommand;
use Plugins\G7\Builder\Console\Commands\ImportHomeWidgetsCommand;
use Plugins\G7\Builder\Console\Commands\PageImportCommand;
use Plugins\G7\Builder\Console\Commands\PagePublishCommand;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Data\BoardGallerySource;
use Plugins\G7\Builder\Data\BoardPostsSource;
use Plugins\G7\Builder\Data\BoardSource;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Data\GallerySource;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Store\PageRepository;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\CorePageGateway;
use Plugins\G7\Builder\Support\IconFiles;
use Plugins\G7\Builder\Support\IconStore;
use Plugins\G7\Builder\Support\ImageFiles;
use Plugins\G7\Builder\Support\ImageStore;
use Plugins\G7\Builder\Support\Invalidator;
use Plugins\G7\Builder\Support\PageGateway;
use Plugins\G7\Builder\Support\PageInvalidator;

/**
 * g7-builder 서비스 프로바이더.
 *
 * 코어 `PluginServiceProvider` 가 `src/Providers/*ServiceProvider.php` 를 자동 발견해 등록한다.
 * 라우트(`src/routes/api.php`)와 마이그레이션도 규약대로 자동이다. 여기서는 블록 등록부, 저장소·무효화 계약,
 * artisan 명령만 더 등록한다.
 */
class BuilderServiceProvider extends BasePluginServiceProvider
{
    protected string $pluginIdentifier = 'g7-builder';

    /** named rate limiters of the icon routes (`throttle:<name>` in the route file) */
    public const ICON_READ_LIMIT = 'g7-builder-icons';

    public const ICON_UPLOAD_LIMIT = 'g7-builder-icon-upload';

    /**
     * Services that get the plugin's own storage (core plugin storage — `storage/app/plugins/g7-builder/`).
     *
     * @var array<class-string>
     */
    protected array $storageServices = [
        IconStore::class,
        ImageStore::class,
    ];

    /** named rate limiters of the image routes */
    public const IMAGE_READ_LIMIT = 'g7-builder-images';

    public const IMAGE_UPLOAD_LIMIT = 'g7-builder-image-upload';

    /** Reading a media address for the admin form: a string check, asked whenever such a field is left */
    public const MEDIA_CHECK_LIMIT = 'g7-builder-media-check';

    public function register(): void
    {
        parent::register();

        $this->app->singleton(BlockRegistry::class, static fn (): BlockRegistry => BlockRegistry::defaults());
        // 블록 데이터 캐시는 요청마다 범위(페이지·판·초안)를 정하므로 요청 단위로 묶는다(1c).
        $this->app->scoped(BlockDataCache::class);
        $this->app->scoped(ExtensionContract::class);
        // 1d-1: 게시판·갤러리 원천은 인터페이스로 받는다(봇 경로 비회원 강제 시험에서 가짜를 넣으려고).
        $this->app->bind(BoardSource::class, BoardPostsSource::class);
        $this->app->bind(GallerySource::class, BoardGallerySource::class);
        $this->app->bind(PageRepository::class, PageStore::class);
        $this->app->bind(Invalidator::class, PageInvalidator::class);
        // page linking: the core page module behind a contract (a fake in unit tests); module check once per request
        $this->app->scoped(PageGateway::class, CorePageGateway::class);
        // preset slots: rows read once per request
        $this->app->scoped(PresetSlots::class);
        // uploaded icons: whether a file is still there (restoring history drops addresses of deleted icons)
        $this->app->bind(IconFiles::class, IconStore::class);
        // uploaded images: the same for references to images deleted since
        $this->app->bind(ImageFiles::class, ImageStore::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                PageImportCommand::class,
                PageExportCommand::class,
                PageClearCommand::class,
                // 1e: home-widgets 구성 가져오기·리허설용 게시
                ImportHomeWidgetsCommand::class,
                PagePublishCommand::class,
                // 블록 묶음 지우기(기본 보고만)
                PageDeleteCommand::class,
            ]);
        }
    }

    public function boot(): void
    {
        parent::boot();

        // 1d-1(4-2): 빌더 API 경로의 모든 응답(인증·권한·한도 오류와 라우트 불일치 404 포함)에 캐시 금지 헤더.
        // 요청 처리 끝 이벤트라 라우트 미들웨어 정렬과 무관하다({@see NoStoreResponse} 머리말).
        // 1d-2(4-2): 판정은 디코딩된 경로 OR 매칭된 라우트(인코딩 변형 주소에도 붙는다).
        $this->app['events']->listen(RequestHandled::class, static function (RequestHandled $event): void {
            if (NoStoreResponse::isIconFile($event->request, $event->response)) {
                NoStoreResponse::applyIcon($event->response);
            } elseif (NoStoreResponse::forRequest($event->request)) {
                NoStoreResponse::apply($event->response);
            }
        });

        // Rate limits of their own for the icon routes (an unnamed throttle shares its counter with other unnamed ones)
        RateLimiter::for(self::ICON_READ_LIMIT, static fn (Request $r): Limit => Limit::perMinute(600)->by((string) $r->ip()));
        RateLimiter::for(self::ICON_UPLOAD_LIMIT, static fn (Request $r): Limit => Limit::perMinute(30)->by('u'.(string) ($r->user()?->getAuthIdentifier() ?? $r->ip())));
        // Images: a page may hold many pictures, so reading is wider than for icons; uploading is the same as for icons
        // (several pictures picked one after another must go through), counted apart from them
        RateLimiter::for(self::IMAGE_READ_LIMIT, static fn (Request $r): Limit => Limit::perMinute(1200)->by('i'.(string) $r->ip()));
        RateLimiter::for(self::IMAGE_UPLOAD_LIMIT, static fn (Request $r): Limit => Limit::perMinute(30)->by('iu'.(string) ($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for(self::MEDIA_CHECK_LIMIT, static fn (Request $r): Limit => Limit::perMinute(120)->by('mc'.(string) ($r->user()?->getAuthIdentifier() ?? $r->ip())));
    }
}
