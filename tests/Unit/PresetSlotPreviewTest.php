<?php

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Listeners\SeoHomeContextListener;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Support\PreviewGate;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\PageViewBuilder;
use Plugins\G7\Builder\View\PresetPageService;
use Plugins\G7\Builder\View\PublishedPageService;

/*
 * `?preset=1`–`4`: the bundled default for everyone (same body and cache tag as its string id); an overwritten slot
 * only for the builder permission (`preset: "N"`, tag `slotN@<hash>`, marked modified → private, no-store); bots never.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

function g7b_sp_service(): PresetPageService
{
    return new PresetPageService(new PresetRegistry(dirname(__DIR__, 2)), new PageSanitizer(BlockRegistry::defaults()), new PageViewBuilder(BlockRegistry::defaults()), new PresetSlots);
}

function g7b_sp_cfg(string $title): array
{
    return (new PageSanitizer(BlockRegistry::defaults()))->sanitize(['_meta' => ['version' => 1], 'sections' => [
        ['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => $title]]]]]],
    ]])->config;
}

T::case('판정 — 문자열 1~4 는 프리셋 갈래(draft 무시), 그 밖 숫자 꼴은 없는 것과 같다', function (): void {
    $can = static fn (object $u): bool => true;
    foreach (['1', '2', '3', '4'] as $n) {
        T::same(['preset' => $n, 'draft' => false], PreviewGate::decide($n, '1', (object) ['id' => 1], $can), $n.' → 프리셋만');
    }
    foreach (['0', '5', '01', ' 1', '1 ', '+1', '1.0', ['1']] as $bad) {
        T::same(null, PreviewGate::decide($bad, null, null, $can)['preset'], '거부: '.json_encode($bad));
    }
    T::same('2', PreviewGate::decide(PreviewGate::rawQuery('preset=2', 'preset'), null, null, $can)['preset'], '쿼리 원문 2');
    T::same(null, PreviewGate::decide(PreviewGate::rawQuery('preset=2%20', 'preset'), null, null, $can)['preset'], '2%20 거부');
});

T::case('기본값 슬롯 = 같은 문자열 id 응답(본문·캐시 표식 그대로), 누구에게나', function (): void {
    G7bDb::reset();
    $svc = g7b_sp_service();
    foreach (PresetSlots::DEFAULTS as $n => $id) {
        foreach ([false, true] as $priv) {
            $slot = $svc->resolve((string) $n, $priv);
            $file = $svc->resolve($id, $priv);
            T::same([$file['view'], $file['tag'], false], [$slot['view'] ?? null, $slot['tag'] ?? null, $slot['modified'] ?? null], $n.'번 = '.$id.($priv ? '(권한자)' : ''));
        }
    }
});

T::case('덮어쓴 슬롯 — 빌더 권한자만 그 구성(preset "N"·slotN 표식·modified), 그 밖은 같은 번호 기본값', function (): void {
    G7bDb::reset();
    (new PresetSlots)->save(2, g7b_sp_cfg('덮어쓴 2번'), '소개', 'embed-about', 1, 1);
    $svc = g7b_sp_service();
    $mine = $svc->resolve('2', true);
    T::same([true, '2'], [$mine['modified'], $mine['view']['preset'] ?? null], '권한자 — 덮어쓴 구성');
    T::true(str_starts_with($mine['tag'], 'slot2@') && $mine['tag'] !== $svc->resolve('magazine')['tag'], '캐시 표식이 기본값과 다름');
    T::same(1, substr_count((string) json_encode($mine['view'], JSON_UNESCAPED_UNICODE), '덮어쓴 2번'), '내용');
    $guest = $svc->resolve('2', false);
    T::same([false, $svc->resolve('magazine')['view'], $svc->resolve('magazine')['tag']], [$guest['modified'], $guest['view'], $guest['tag']], '권한 없음 — 2번 기본값(매거진형)');
    T::same($svc->resolve('magazine', true), $svc->resolve('magazine', true), '문자열 id 는 권한자도 늘 파일');
    T::same(false, $svc->resolve('magazine', true)['modified'], '문자열 id 는 덮어쓴 슬롯을 보지 않음');
});

T::case('덮어쓴 슬롯이 정제에 실패하면 같은 번호의 기본값(게시본으로 빠지지 않음)', function (): void {
    G7bDb::reset();
    G7bDb::insert('builder_pages', ['page_key' => 'preset-2', 'status' => 'preset', 'schema_version' => 1, 'revision' => 0,
        'config' => json_encode(['label' => 'x', 'from' => 'home', 'page' => ['sections' => 'broken']]), 'updated_by' => null, 'created_at' => null, 'updated_at' => null]);
    $svc = g7b_sp_service();
    $r = $svc->resolve('2', true);
    T::same([false, $svc->resolve('magazine')['tag']], [$r['modified'] ?? null, $r['tag'] ?? null], '권한자에게도 2번 기본값');
});

T::case('봇 화면 — ?preset=2 는 덮어쓴 슬롯이 있어도 기본값', function (): void {
    G7bDb::reset();
    (new PresetSlots)->save(2, g7b_sp_cfg('봇에게 안 보임'), '소개', 'embed-about', 1, 1);
    G7bRequest::$params = ['preset' => '2'];
    G7bRequest::$qs = 'preset=2';
    $GLOBALS['g7b_app'][PresetPageService::class] = g7b_sp_service();
    $GLOBALS['g7b_app'][PublishedPageService::class] = new class {
        public function view(string $page): array
        {
            return PageViewBuilder::empty();
        }
    };
    $GLOBALS['g7b_app'][BlockDataService::class] = new class {
        public function fill(array $view, string $page, int $rev, bool $draft, Audience $aud, string $preset = '-'): array
        {
            $GLOBALS['g7b_sp_tag'] = $preset;

            return BlockDataService::strip($view);
        }

        public function blocksFailed(): bool
        {
            return false;
        }
    };
    $ctx = (new SeoHomeContextListener)->fill([], ['layoutName' => 'home']);
    unset($GLOBALS['g7b_app'][PresetPageService::class], $GLOBALS['g7b_app'][PublishedPageService::class], $GLOBALS['g7b_app'][BlockDataService::class]);
    G7bRequest::$params = [];
    G7bRequest::$qs = null;
    $data = $ctx[SeoHomeContextListener::CONTEXT_KEY]['data'] ?? [];
    T::same(['magazine', (string) (new PresetRegistry(dirname(__DIR__, 2)))->cacheTag('magazine')], [$data['preset'] ?? null, $GLOBALS['g7b_sp_tag'] ?? null], '봇 = 2번 기본값(매거진형)');
    T::same(0, substr_count((string) json_encode($data, JSON_UNESCAPED_UNICODE), '봇에게 안 보임'), '덮어쓴 내용 0');
});
