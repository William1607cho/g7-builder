<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SectionSettings;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * 0.9.0: a "Full width" section spans the window and so does every block in it — there is no inner content width
 * field any more. Layouts saved with the retired `inner_width` field still read without errors or notes; the value is
 * not read (and not written back by the sanitizer).
 */

/** @return array{config: array<string, mixed>, notes: list<string>, view: array<string, mixed>} */
function g7b_fe_read(array $settings, string $type = 'text', array $props = ['title' => 'T']): array
{
    $doc = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => $settings, 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => $type, 'props' => $props]]]]],
    ]];
    $result = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::true($result->ok, '정제 통과');

    return [
        'config' => $result->config,
        'notes' => $result->notes,
        'view' => (new PageViewBuilder(BlockRegistry::defaults()))->build($result->config, 1, true)['sections'][0],
    ];
}

T::case('전체 폭 — 안쪽 내용 폭 칸 없음(칸 선언·선택 칸·관리자 칸·언어 키·프리셋)', function (): void {
    T::same(false, array_key_exists('inner_width', SectionSettings::fields()), '칸 선언에 없음');
    T::same(false, in_array('inner_width', SectionSettings::OPTIONAL, true), '선택 칸 목록에 없음');
    T::same(false, defined(SectionSettings::class.'::INNER_CLASS') || defined(SectionSettings::class.'::INNER_WIDTHS'), '안쪽 폭 상수 없음');
    $root = dirname(__DIR__, 2);
    $admin = (string) file_get_contents($root.'/resources/layouts/admin/builder_page.json');
    T::same(false, str_contains($admin, 'gbuilder-admin-f-section-inner_width'), '관리자 칸 없음');
    T::same(false, str_contains($admin, 'gbuilder-admin-inner-width-off'), '흐림 이유 줄 없음');
    foreach (['ko', 'en'] as $lang) {
        $json = (string) file_get_contents($root.'/resources/lang/'.$lang.'.json');
        T::same(false, str_contains($json, '"inner_width'), $lang.' 언어 키 없음');
    }
    foreach (glob($root.'/resources/presets/*.json') ?: [] as $preset) {
        T::same(false, str_contains((string) file_get_contents($preset), 'inner_width'), '프리셋에 없음: '.basename($preset));
    }
});

T::case('전체 폭 — 저장된 안쪽 폭 값은 오류·안내 없이 읽히고, 값은 쓰지 않음(늘 끝까지)', function (): void {
    $plain = g7b_fe_read(['width' => 'full']);
    foreach (['outer', 'content', 'full', 'zzz'] as $in) {
        $old = g7b_fe_read(['width' => 'full', 'inner_width' => $in]);
        T::same([], $old['notes'], '안내 없음: '.$in);
        T::same(false, array_key_exists('inner_width', $old['config']['sections'][0]['settings']), '정제 결과에 남기지 않음: '.$in);
        T::same('full', $old['config']['sections'][0]['settings']['width'], '폭 그대로: '.$in);
        T::same($plain['view'], $old['view'], '화면 데이터 = 칸 없는 전체 폭(바이트 같음): '.$in);
    }
    $content = g7b_fe_read(['width' => 'content', 'inner_width' => 'full']);
    T::same([], $content['notes'], '본문 폭 섹션의 옛 값도 안내 없음');
});

T::case('전체 폭 — 열 격자에 안쪽 여백 클래스 없음(배경 있어도 블록이 창 끝까지)', function (): void {
    foreach (['', '#123456'] as $bg) {
        $v = g7b_fe_read(['width' => 'full', 'background' => $bg])['view'];
        foreach (['grid_class', 'grid_mobile_class'] as $k) {
            T::same(false, str_contains($v[$k], 'gbuilder-in'), $k.' 안쪽 폭 클래스 없음(배경 '.($bg ?: '없음').')');
            T::same(0, preg_match('/gbuilder:(p|px|ps|pe|pl|pr)-/', $v[$k]), $k.' 옆 여백 없음(배경 '.($bg ?: '없음').')');
            T::same(false, str_contains($v[$k], 'rounded'), $k.' 둥근 모서리 없음');
        }
    }
    $band = g7b_fe_read(['width' => 'full', 'background' => '#123456'])['view'];
    T::true(str_contains($band['grid_class'], 'gbuilder:py-4') && str_contains($band['grid_class'], 'gbuilder:bg-[color:var(--gbuilder-accent,transparent)]'), '배경 띠(위아래 여백·창 끝까지 배경)');
});

T::case('전체 폭 — CSS 에 안쪽 폭 규칙 없음(원본·빌드)', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $file) {
        $css = (string) file_get_contents($root.'/'.$file);
        T::same(0, preg_match('/\.gbuilder-in(-[a-z]+)?\s*\{/', $css), $file.' — .gbuilder-in 규칙 없음');
        T::same(false, str_contains($css, '--gbuilder-iw'), $file.' — 안쪽 폭 변수 없음');
    }
});
