<?php

namespace Plugins\G7\Builder;

use App\Enums\ExtensionOwnerType;
use App\Extension\AbstractPlugin;
use App\Extension\Helpers\ExtensionMenuSyncHelper;

/**
 * 빌더 (g7-builder).
 *
 * 홈 화면 본문을 섹션·열·블록 구성(JSON)으로 그린다. 구성은 자체 테이블 `builder_pages`
 * (페이지 키 + 상태 초안·게시 한 줄씩)에 두고, 게시할 때 이전 게시본을 `builder_page_history`
 * 에 남긴다(페이지마다 최근 10개).
 *
 * - 사람 화면: overlay(`resources/extensions/home.json`)가 `main_content` 앞쪽에 주입하고,
 *   데이터 소스가 공개 GET API(`/api/plugins/g7-builder/pages/home`)를 한 번 부른다.
 *   빌더 권한이 있는 로그인 사용자는 `/?draft=1` 로 초안을 미리 본다.
 * - 봇 화면: `core.seo.filter_context` 필터가 같은 게시본 서비스 결과를 같은 키에 넣는다.
 *   `draft` 쿼리가 있는 봇 요청은 `core.seo.filter_view_data` 로 noindex 를 붙인다.
 * - 관리자 화면(1b-2): 메뉴 「빌더」 → `/admin/plugins/g7-builder/pages`. 권한 `g7-builder.pages.manage`(admin 역할만).
 *
 * 주의(11/10 교훈): 업데이트 1회차에는 이 파일이 옛 클래스로 실행될 수 있다. 그래서 이 파일은
 * 이번 판에 새로 만든 클래스의 상수·메서드를 부르지 않고, 리스너는 클래스 이름 문자열로만 적는다.
 * 권한 식별자도 문자열로 적는다(`Support\BuilderPermission::MANAGE` 와 같아야 한다).
 */
class Plugin extends AbstractPlugin
{
    /**
     * 플러그인 메타데이터.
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
     * 플러그인 권한 — 편집·게시·초안 미리보기 공통 1개, 기본 부여 역할은 admin 하나.
     *
     * @return array<string, mixed>
     */
    public function getPermissions(): array
    {
        return [
            'name' => ['ko' => '빌더', 'en' => 'Builder'],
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
     * 관리자 사이드바 메뉴 — 「빌더」 1개.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAdminMenus(): array
    {
        return [
            [
                'name' => ['ko' => '빌더', 'en' => 'Builder'],
                'slug' => 'g7-builder-pages',
                'url' => '/admin/plugins/g7-builder/pages',
                'icon' => 'fas fa-table-columns',
                'order' => 65,
            ],
        ];
    }

    /**
     * 훅 리스너 — 봇 홈 컨텍스트 주입, 초안 쿼리 봇 요청 noindex, 블록 데이터 캐시 세대 올리기(1c).
     *
     * 클래스 이름은 문자열로 적는다(위 주의).
     *
     * @return array<int, class-string>
     */
    public function getHookListeners(): array
    {
        return [
            'Plugins\\G7\\Builder\\Listeners\\SeoHomeContextListener',
            'Plugins\\G7\\Builder\\Listeners\\SeoDraftNoindexListener',
            'Plugins\\G7\\Builder\\Listeners\\BlockDataGenerationListener',
            // 2b: 일반 페이지 변경(복원 포함) → 일반 페이지 봇 캐시 비우기
            'Plugins\\G7\\Builder\\Listeners\\PageShowCacheListener',
        ];
    }

    /**
     * 플러그인 라우트 미들웨어(2b) — 일반 페이지 공개 조회 응답에 빌더 묶음 조각을 덧붙인다.
     *
     * 코어 게이트가 라우트 이름을 `targets` 와 대조하므로 다른 응답에는 실행되지 않는다. 클래스 이름은 문자열로 적는다(위 주의).
     * 본문에 코드가 없는 페이지의 응답은 건드리지 않는다(`Http\Middleware\PageEmbedExtension` 머리말).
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
     * 활성화 — 관리자 메뉴 등록(easy-topmenu·home-widgets 와 같은 방식).
     *
     * 설치·업데이트 때는 PluginManager 가 선언형 동기화로 등록하지만, 비활성화 후 재활성화할
     * 때는 그 경로를 타지 않으므로 여기서도 동기화한다(멱등).
     *
     * @return bool 활성화 성공 여부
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
     * 2b(설계 D-15 D): 켜기·끄기 때 일반 페이지 봇 캐시를 비운다 — 묶음 조각이 생기거나 사라진다(코어는 끌 때 SEO 캐시를 비우지 않는다).
     * 커밋 뒤에 비우고, 실패는 켜기·끄기를 막지 않는다. 코어 클래스만 부른다(위 주의 — 이번 판 새 클래스는 부르지 않는다).
     */
    private static function forgetPageShowCache(): void
    {
        try {
            \Illuminate\Support\Facades\DB::afterCommit(static function (): void {
                try {
                    app(\App\Seo\Contracts\SeoCacheManagerInterface::class)->invalidateByLayout('page/show');
                } catch (\Throwable) {
                    // 봇 캐시는 수명이 지나면 사라진다 — 켜기·끄기를 막지 않는다
                }
            });
        } catch (\Throwable) {
            // 위와 같음
        }
    }

    /**
     * 비활성화 — 관리자 메뉴 제거.
     *
     * @return bool 비활성화 성공 여부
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
     * 제거 — 데이터를 지우지 않는다(7.2.0 방식).
     *
     * 표 삭제는 「데이터도 함께 삭제」를 고른 제거에서 코어가 마이그레이션을 되돌릴 때만 일어난다
     * (`PluginManager::uninstall` → `rollbackMigrations`, 각 마이그레이션의 `down()`).
     *
     * @return bool 성공 여부
     */
    public function uninstall(): bool
    {
        return true;
    }

    /**
     * 「데이터도 함께 삭제」를 고른 제거에서만 불린다(7.2.0+).
     *
     * 표는 이 메서드보다 먼저 코어가 마이그레이션 `down()` 으로 지운다. 이 메서드는 코어 트랜잭션 안에서
     * 불리므로 DDL(표 삭제)을 하지 않고, 남은 데이터 캐시 포인터만 지운다.
     *
     * @param  mixed  ...$rest  상위 서명이 바뀌어도 받아 넘긴다
     * @return void 반환값 없음
     */
    public function uninstallData(mixed ...$rest): void
    {
        try {
            \Illuminate\Support\Facades\Cache::forget('gbuilder:page:home:current');
        } catch (\Throwable) {
            // 캐시 정리 실패는 제거를 막지 않는다(포인터는 TTL 로 사라진다).
        }

        parent::uninstallData(...$rest);
    }
}
