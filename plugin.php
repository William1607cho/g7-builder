<?php

namespace Plugins\G7\Builder;

use App\Enums\ExtensionOwnerType;
use App\Extension\AbstractPlugin;
use App\Extension\Helpers\ExtensionMenuSyncHelper;

/**
 * William Page Builder (g7-builder).
 *
 * Draws the home page body and reusable templates from a layout of sections, columns and blocks (JSON). Layouts live in
 * the plugin's own table `builder_pages` (one row per page key and state: draft, published); publishing keeps the
 * layout before in `builder_page_history` (the latest 5 per page across kinds).
 *
 * - Home, visitor screen: an overlay (`resources/extensions/home.json`) is put at the top of `main_content`, and its
 *   data source calls the public GET API (`/api/plugins/g7-builder/pages/home`) once. A signed-in user with the builder
 *   permission previews the draft at `/?draft=1`.
 * - Templates in a general page: a page body may hold template codes. The route middleware
 *   `Http\Middleware\PageEmbedExtension` adds the published template sections to the page module's public page response,
 *   and the page-show overlay (`resources/extensions/page-show.json`) draws them in place.
 * - Bot screen: the `core.seo.filter_context` filter puts the same published screen data under the same key. A bot
 *   request with a `draft` query gets noindex through `core.seo.filter_view_data`.
 * - Admin screen: the menu "Page Builder" → `/admin/plugins/g7-builder/pages`. Permission `g7-builder.pages.manage`
 *   (admin role only).
 * - Uploaded icons and images are kept in the plugin's own storage area (`storage/app/plugins/g7-builder/`).
 *
 * Note: on the first run of an update this file may run with the classes of the version before. So this file calls no
 * constant or method of a class new in this version, and names listeners and middleware by class name strings only. The
 * permission identifier is written as a string too (it must equal `Support\BuilderPermission::MANAGE`).
 */
class Plugin extends AbstractPlugin
{
    /**
     * Plugin metadata.
     *
     * @return array<string, mixed>
     */
    public function getMetadata(): array
    {
        return [
            'author' => 'William Cho',
            'license' => 'MIT',
            'keywords' => ['home', 'builder', 'layout'],
        ];
    }

    /**
     * Plugin permission — one for editing, publishing and draft preview; granted to the admin role by default.
     *
     * @return array<string, mixed>
     */
    public function getPermissions(): array
    {
        return [
            // the permission tree shows the same name as the menu and the screen title
            'name' => ['ko' => '페이지 빌더', 'en' => 'Page Builder'],
            'description' => [
                'ko' => '빌더 플러그인이 제공하는 권한',
                'en' => 'Permissions provided by the Builder plugin',
            ],
            'categories' => [
                [
                    'identifier' => 'pages',
                    'name' => ['ko' => '빌더 페이지', 'en' => 'Builder Pages'],
                    'description' => [
                        'ko' => '빌더 페이지 구성의 편집·게시',
                        'en' => 'Edit and publish builder page layouts',
                    ],
                    'permissions' => [
                        [
                            'action' => 'manage',
                            'name' => ['ko' => '빌더 페이지 관리', 'en' => 'Manage Builder Pages'],
                            'description' => [
                                'ko' => '빌더 관리 화면 진입, 초안 저장·게시·버리기, 이력 되돌리기, 초안 미리보기(?draft=1)',
                                'en' => 'Open the builder screen, save/publish/discard drafts, restore history and preview drafts (?draft=1)',
                            ],
                            'type' => 'admin',
                            'roles' => ['admin'],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Admin sidebar menu — one entry "Page Builder".
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAdminMenus(): array
    {
        return [
            [
                'name' => ['ko' => '페이지 빌더', 'en' => 'Page Builder'],
                'slug' => 'g7-builder-pages',
                'url' => '/admin/plugins/g7-builder/pages',
                'icon' => 'fas fa-table-columns',
                'order' => 65,
            ],
        ];
    }

    /**
     * Hook listeners — bot home context, noindex for bot requests with a draft query, block data cache generation,
     * general page bot cache clearing, and the page save filters for template codes.
     *
     * Class names are written as strings (see the note above).
     *
     * @return array<int, class-string>
     */
    public function getHookListeners(): array
    {
        return [
            'Plugins\\G7\\Builder\\Listeners\\SeoHomeContextListener',
            'Plugins\\G7\\Builder\\Listeners\\SeoDraftNoindexListener',
            'Plugins\\G7\\Builder\\Listeners\\BlockDataGenerationListener',
            // a general page changed (restores too) → clear the general page bot cache
            'Plugins\\G7\\Builder\\Listeners\\PageShowCacheListener',
            // a page body saved with a new template code → only for the builder permission
            'Plugins\\G7\\Builder\\Listeners\\TemplateCodeGuardListener',
        ];
    }

    /**
     * Plugin route middleware — adds the builder template pieces to the page module's public page response.
     *
     * The core gate compares the route name with `targets`, so it runs for no other response. The class name is written
     * as a string (see the note above). The response of a page without codes in its body is left as it is (header of
     * `Http\Middleware\PageEmbedExtension`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMiddleware(): array
    {
        return [
            [
                'class' => 'Plugins\\G7\\Builder\\Http\\Middleware\\PageEmbedExtension',
                'groups' => ['api'],
                'timing' => 'after_core',
                'targets' => [
                    'api.modules.sirsoft-page.pages.show',
                ],
            ],
        ];
    }

    /**
     * Activate — register the admin menu (the same way as easy-topmenu and home-widgets).
     *
     * Install and update register it through the PluginManager's declarative sync, but activating again after a
     * deactivation does not go that way, so it is synced here too (idempotent).
     *
     * @return bool whether activation succeeded
     */
    public function activate(): bool
    {
        $helper = app(ExtensionMenuSyncHelper::class);

        foreach ($this->getAdminMenus() as $menuData) {
            $helper->syncMenuRecursive(
                $menuData,
                ExtensionOwnerType::Plugin,
                $this->getIdentifier(),
            );
        }

        self::forgetPageShowCache();

        return true;
    }

    /**
     * Turning the plugin on or off clears the general page bot cache — template pieces appear or go away.
     *
     * The core calls this plugin's activate()/deactivate() first, then records the state, registers or removes layout
     * extensions, clears the middleware index and bakes the hook cache. A bot render in between may leave the old state
     * in the cache, so it is cleared twice:
     *  1. now (after commit — at once outside a transaction)
     *  2. at the end of the request (command) — the app's terminating callback: after the response is sent on the web,
     *     after the command finishes in artisan. That is after all the core's work.
     * A failure does not stop turning on or off; only a warning log (reason key, exception class, code) is kept.
     * Only core classes are called — the callback runs after the plugin is off, and on the first run of an update this
     * file may run with the classes of the version before (see the note above).
     * Note: the core also clears the whole SEO cache in its plugin `after_*` hooks; this is an extra, narrower clear.
     */
    private static function forgetPageShowCache(): void
    {
        try {
            \Illuminate\Support\Facades\DB::afterCommit(static function (): void {
                self::invalidatePageShow('page show cache toggle invalidation failed');
            });
        } catch (\Throwable $e) {
            self::warnPageShow('page show cache toggle invalidation failed', $e);
        }

        try {
            app()->terminating(static function (): void {
                self::invalidatePageShow('page show cache toggle end invalidation failed');
            });
        } catch (\Throwable $e) {
            self::warnPageShow('page show cache toggle end invalidation failed', $e);
        }
    }

    /** Clears the general page bot cache by layout (the core's public means). A failure only logs a warning. */
    private static function invalidatePageShow(string $reason): void
    {
        try {
            app(\App\Seo\Contracts\SeoCacheManagerInterface::class)->invalidateByLayout('page/show');
        } catch (\Throwable $e) {
            self::warnPageShow($reason, $e);
        }
    }

    /**
     * Warning log — reason key, exception class name and code only (no message or trace). The same shape as the
     * builder's own warning log (an integer code, or a short letters-and-digits code such as a SQLSTATE, else 0),
     * written out here because this file may run with the classes of the version before (see the note above).
     */
    private static function warnPageShow(string $reason, \Throwable $e): void
    {
        try {
            $class = get_class($e);
            $at = strpos($class, '@anonymous');
            $code = $e->getCode();
            \Illuminate\Support\Facades\Log::warning('[g7-builder] '.$reason, [
                'reason' => $reason,
                'exception' => $at === false ? $class : substr($class, 0, $at + strlen('@anonymous')),
                'code' => is_int($code) ? $code : (is_string($code) && preg_match('/^[A-Za-z0-9]{1,10}$/', $code) === 1 ? $code : 0),
            ]);
        } catch (\Throwable) {
            // a log that cannot be written does not stop turning on or off (the bot cache expires anyway)
        }
    }

    /**
     * Deactivate — remove the admin menu.
     *
     * @return bool whether deactivation succeeded
     */
    public function deactivate(): bool
    {
        app(ExtensionMenuSyncHelper::class)->cleanupStaleMenus(
            ExtensionOwnerType::Plugin,
            $this->getIdentifier(),
            currentSlugs: [],
        );

        self::forgetPageShowCache();

        return true;
    }

    /**
     * Install — moves the cache generations on, so a reinstall never reads screen data or block data an earlier install
     * left in the cache. A failure there does not stop the install.
     *
     * @return bool success
     */
    public function install(): bool
    {
        self::nextCacheGenerations();

        return parent::install();
    }

    /**
     * Uninstall — keeps the data (the 7.2.0 way).
     *
     * Tables are dropped only when an uninstall chose "delete data too" and the core rolls the migrations back
     * (`PluginManager::uninstall` → `rollbackMigrations`, each migration's `down()`).
     *
     * @return bool success
     */
    public function uninstall(): bool
    {
        return true;
    }

    /**
     * Called only by an uninstall that chose "delete data too" (7.2.0+).
     *
     * The core drops the tables with the migrations' `down()` before this method. This method runs inside the core's
     * transaction, so it runs no DDL (no table drop). It moves the cache generations on: every screen data
     * pointer and data key and every block data key the deleted data left behind is no longer read (they expire with
     * their TTL).
     *
     * @param  mixed  ...$rest  passed on even if the parent signature changes
     * @return void nothing
     */
    public function uninstallData(mixed ...$rest): void
    {
        self::nextCacheGenerations();

        parent::uninstallData(...$rest);
    }

    /**
     * Moves the screen data cache's install generation (`View\PageCache::GENERATION_KEY`) and the block data cache's
     * generation (`Data\BlockDataCache::GENERATION_KEY`) one on. The keys are written as strings (see the note above).
     * A cache that cannot be written does not stop the install or uninstall.
     */
    private static function nextCacheGenerations(): void
    {
        foreach (['gbuilder:page:gen', 'gbuilder:data:gen'] as $key) {
            try {
                $value = \Illuminate\Support\Facades\Cache::get($key, 0);
                $now = is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : 0;
                \Illuminate\Support\Facades\Cache::forever($key, $now + 1);
            } catch (\Throwable) {
                // the old keys then expire with their TTL
            }
        }
    }
}
