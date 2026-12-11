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
use Plugins\G7\Builder\Console\Commands\PageImportCommand;
use Plugins\G7\Builder\Console\Commands\PagePublishCommand;
use Plugins\G7\Builder\Console\Commands\UploadOrphansCommand;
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
use Plugins\G7\Builder\Support\UploadOrphans;

/**
 * g7-builder service provider.
 *
 * The core `PluginServiceProvider` finds and registers `src/Providers/*ServiceProvider.php` by convention. Routes
 * (`src/routes/api.php`) and migrations are automatic by convention too. Registered here: the block registry, the store
 * and invalidation contracts, the artisan commands, the response header listener and the named rate limiters.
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
        // leftover uploaded files (the upload-orphans command)
        UploadOrphans::class,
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
        // the block data cache sets its scope (page, revision, draft) per request, so it is scoped to the request
        $this->app->scoped(BlockDataCache::class);
        $this->app->scoped(ExtensionContract::class);
        // board and gallery sources behind interfaces (tests of the bot path's guest basis put fakes in)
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
                // publish a draft from the command line
                PagePublishCommand::class,
                // delete a template (report only by default)
                PageDeleteCommand::class,
                // leftover uploaded files (report only by default; --apply takes away kinds 1–3)
                UploadOrphansCommand::class,
            ]);
        }
    }

    public function boot(): void
    {
        parent::boot();

        // a no-store header on every answer of the builder API path (authentication, permission and rate limit errors and
        // route-mismatch 404 too). The end-of-request event does not depend on route middleware order (header of
        // {@see NoStoreResponse}). Decided by the decoded path OR the matched route (encoded variants of an address too).
        $this->app['events']->listen(RequestHandled::class, static function (RequestHandled $event): void {
            if (NoStoreResponse::isPublicFile($event->request, $event->response)) {
                NoStoreResponse::applyPublicFile($event->response);
            } elseif (NoStoreResponse::forRequest($event->request)) {
                NoStoreResponse::apply($event->response);
            }
        });

        // Rate limits of their own for the icon routes (an unnamed throttle shares its counter with other unnamed ones)
        // each limiter's key has its own short prefix (ic · u · i · iu · mc; the limiter name already keeps
        // the counters apart, the prefix only keeps the key shapes alike)
        RateLimiter::for(self::ICON_READ_LIMIT, static fn (Request $r): Limit => Limit::perMinute(600)->by('ic'.(string) $r->ip()));
        RateLimiter::for(self::ICON_UPLOAD_LIMIT, static fn (Request $r): Limit => Limit::perMinute(30)->by('u'.(string) ($r->user()?->getAuthIdentifier() ?? $r->ip())));
        // Images: a page may hold many pictures, so reading is wider than for icons; uploading is the same as for icons
        // (several pictures picked one after another must go through), counted apart from them
        RateLimiter::for(self::IMAGE_READ_LIMIT, static fn (Request $r): Limit => Limit::perMinute(1200)->by('i'.(string) $r->ip()));
        RateLimiter::for(self::IMAGE_UPLOAD_LIMIT, static fn (Request $r): Limit => Limit::perMinute(30)->by('iu'.(string) ($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for(self::MEDIA_CHECK_LIMIT, static fn (Request $r): Limit => Limit::perMinute(120)->by('mc'.(string) ($r->user()?->getAuthIdentifier() ?? $r->ip())));
    }
}
