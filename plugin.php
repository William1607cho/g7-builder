<?php

namespace Plugins\G7\Builder;

use App\Enums\ExtensionOwnerType;
use App\Extension\AbstractPlugin;
use App\Extension\Helpers\ExtensionMenuSyncHelper;

/**
 * 윌리엄 페이지 빌더 (g7-builder).
 *
 * 홈 화면 본문을 섹션·열·블록 구성(JSON)으로 그린다. 구성은 자체 테이블 `builder_pages`
 * (페이지 키 + 상태 초안·게시 한 줄씩)에 두고, 게시할 때 이전 게시본을 `builder_page_history`
 * 에 남긴다(페이지마다 종류 합 최근 5개).
 *
 * - 사람 화면: overlay(`resources/extensions/home.json`)가 `main_content` 앞쪽에 주입하고,
 *   데이터 소스가 공개 GET API(`/api/plugins/g7-builder/pages/home`)를 한 번 부른다.
 *   빌더 권한이 있는 로그인 사용자는 `/?draft=1` 로 초안을 미리 본다.
 * - 봇 화면: `core.seo.filter_context` 필터가 같은 게시본 서비스 결과를 같은 키에 넣는다.
 *   `draft` 쿼리가 있는 봇 요청은 `core.seo.filter_view_data` 로 noindex 를 붙인다.
 * - 관리자 화면(1b-2): 메뉴 「페이지 빌더」 → `/admin/plugins/g7-builder/pages`. 권한 `g7-builder.pages.manage`(admin 역할만).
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
            // 0.9.0: the permission tree shows the same name as the menu and the screen title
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
     * 관리자 사이드바 메뉴 — 「페이지 빌더」 1개(0.8.0: 표시 이름만 바꿈, 슬러그·주소 그대로).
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
            // 일반 페이지 변경(복원 포함) → 일반 페이지 봇 캐시 비우기
            'Plugins\\G7\\Builder\\Listeners\\PageShowCacheListener',
        ];
    }

    /**
     * 플러그인 라우트 미들웨어 — 일반 페이지 공개 조회 응답에 빌더 묶음 조각을 덧붙인다.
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
     * 켜기·끄기 때 일반 페이지 봇 캐시를 비운다 — 묶음 조각이 생기거나 사라진다.
     *
     * 코어는 이 플러그인의 activate()/deactivate() 를 먼저 부르고, 그 뒤에 상태 기록·레이아웃 확장 등록/해제·미들웨어 색인 비우기·
     * 훅 캐시 굽기를 한다. 그 사이의 봇 렌더가 옛 상태를 캐시에 남길 수 있으므로 두 번 비운다:
     *  1. 지금(커밋 뒤 — 트랜잭션 밖이면 바로)
     *  2. 요청(명령) 끝 — 앱의 terminating 콜백: 웹은 응답을 보낸 뒤, artisan 은 명령이 끝난 뒤. 코어 처리가 모두 끝난 다음이다.
     * 실패는 켜기·끄기를 막지 않고 경고 로그(사유 키·예외 클래스·코드)만 남긴다.
     * 코어 클래스만 부른다 — 끈 뒤에 도는 콜백이고, 업데이트 1회차에는 이 파일이 옛 클래스로 돌 수 있다(위 주의).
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

    /** 일반 페이지 봇 캐시를 레이아웃 단위로 비운다(코어 공개 수단). 실패는 경고 로그만. */
    private static function invalidatePageShow(string $reason): void
    {
        try {
            app(\App\Seo\Contracts\SeoCacheManagerInterface::class)->invalidateByLayout('page/show');
        } catch (\Throwable $e) {
            self::warnPageShow($reason, $e);
        }
    }

    /** 경고 로그 — 사유 키·예외 클래스 이름·코드만(메시지·추적은 남기지 않는다. 빌더 로그 한 곳과 같은 모양). */
    private static function warnPageShow(string $reason, \Throwable $e): void
    {
        try {
            $class = get_class($e);
            $at = strpos($class, '@anonymous');
            $code = $e->getCode();
            \Illuminate\Support\Facades\Log::warning('[g7-builder] '.$reason, [
                'reason' => $reason,
                'exception' => $at === false ? $class : substr($class, 0, $at + strlen('@anonymous')),
                'code' => is_int($code) ? $code : 0,
            ]);
        } catch (\Throwable) {
            // 로그를 못 남겨도 켜기·끄기를 막지 않는다(봇 캐시는 수명이 지나면 사라진다)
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
