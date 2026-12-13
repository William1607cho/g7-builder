<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * 0.8.0: names and branding, header row ("Page builder" · "by William" · "Builder home" · "Presets"),
 * no "Back to list", the publish button never clipped. Display wording only — identifiers stay.
 */

/** @return array<string, mixed> */
function g7b_ub_json_file(string $path): array
{
    return (array) json_decode((string) file_get_contents(dirname(__DIR__, 2).'/'.$path), true);
}

T::case('이름 — 플러그인 목록 표시 이름·메뉴·화면 제목, 식별자 그대로', function (): void {
    $meta = g7b_ub_json_file('plugin.json');
    T::same('g7-builder', $meta['identifier'] ?? null, '식별자 그대로');
    T::same(['ko' => '윌리엄 페이지 빌더', 'en' => 'William Page Builder'], $meta['name'] ?? null, '플러그인 목록 표시 이름');
    $php = (string) file_get_contents(dirname(__DIR__, 2).'/plugin.php');
    T::true(str_contains($php, "'name' => ['ko' => '페이지 빌더', 'en' => 'Page Builder'],\n                'slug' => 'g7-builder-pages',"), '메뉴 이름(슬러그 그대로)');
    T::true(str_contains($php, "'url' => '/admin/plugins/g7-builder/pages',"), '메뉴 주소 그대로');
    // permission wording is not changed in this step
    T::true(str_contains($php, "'name' => ['ko' => '빌더 페이지 관리', 'en' => 'Manage Builder Pages'],"), '권한 표시 이름 그대로');
    T::true(str_contains($php, "'action' => 'manage',"), '권한 동작 그대로');
    $ko = g7b_ub_json_file('resources/lang/ko.json');
    $en = g7b_ub_json_file('resources/lang/en.json');
    T::same('페이지 빌더', $ko['admin']['title'] ?? null, '제목 ko');
    T::same('Page Builder', $en['admin']['title'] ?? null, '제목 en');
    T::same('by William', $ko['admin']['by'] ?? null, '작은 글씨 ko');
    T::same('by William', $en['admin']['by'] ?? null, '작은 글씨 en');
    T::same('빌더 홈', $ko['admin']['builder_home'] ?? null, '빌더 홈 ko');
    T::same('Builder home', $en['admin']['builder_home'] ?? null, '빌더 홈 en');
    T::same(false, array_key_exists('back_to_list', $ko['admin']) || array_key_exists('back_to_list', $en['admin']), '「목록으로」 문구 없앰');
});

T::case('머리 줄 — 제목 · by William · 빌더 홈 · 프리셋 · 올린 파일 순서, 목록·편집 모두 같은 노드', function (): void {
    $header = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-header');
    T::same(1, count($header), '머리 1');
    T::same(false, array_key_exists('if', $header[0]), '머리는 조건 없이 모든 화면에');
    $row = $header[0]['children'][0]['children'] ?? [];
    T::same(['H1', 'Span', 'Button', 'Button', 'Button'], array_column($row, 'name'), '부품 차례');
    T::same('gbuilder-admin-icons-toggle', $row[4]['props']['data-testid'] ?? null, '올린 파일은 프리셋 오른쪽');
    T::same('$t:g7-builder.admin.title', $row[0]['text'] ?? null, '제목');
    T::same('$t:g7-builder.admin.by', $row[1]['text'] ?? null, 'by William');
    $by = (string) ($row[1]['props']['className'] ?? '');
    T::true(str_contains($by, 'gbuilder:text-sm') && str_contains($by, 'gbuilder:text-gray-600') && str_contains($by, 'gbuilder:dark:text-gray-400'), '작은 보조 글자색(밝음·어두움)');
    T::same('gbuilder-admin-home', $row[2]['props']['data-testid'] ?? null, '빌더 홈');
    T::same('$t:g7-builder.admin.builder_home', $row[2]['text'] ?? null, '빌더 홈 문구');
    T::same('gbuilder-admin-presets-toggle', $row[3]['props']['data-testid'] ?? null, '프리셋은 빌더 홈 오른쪽');
});

T::case('빌더 홈 — 목록으로(보던 템플릿 선택), 프리셋 접기, 저장 안 한 편집이면 막힘(옛 「목록으로」와 같음)', function (): void {
    $home = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-home')[0] ?? [];
    $act = $home['actions'][0] ?? [];
    T::same('click', $act['type'] ?? null, '누르기');
    T::same('sequence', $act['handler'] ?? null, '차례 실행');
    $steps = $act['actions'] ?? [];
    T::same(['setState', 'navigate'], array_column($steps, 'handler'), '접기 → 이동');
    T::same(false, $steps[0]['params']['showPresets'] ?? null, '프리셋 칸 접음');
    T::same(false, $steps[0]['params']['showMore'] ?? null, '더보기 접음');
    $nav = $steps[1]['params'] ?? [];
    T::same('/admin/plugins/g7-builder/pages', $nav['path'] ?? null, '빌더 주소');
    T::same(true, $nav['replace'] ?? null, 'replace');
    T::same(['template' => '{{'.AdminLayoutGenerator::KEY.'}}'], $nav['query'] ?? null, '보던 템플릿(모양 확인 식) 선택, view 없음');
    T::same('{{'.AdminLayoutGenerator::EDITING.' && _local.dirty === true}}', $home['props']['disabled'] ?? null, '편집 중 저장 안 한 변경이면 막힘');
});

T::case('편집 머리 — 「목록으로」 없음, 발행 단추는 줄어들지 않고 오른쪽 끝(좁으면 다음 줄)', function (): void {
    $json = g7b_ts_json();
    T::same(0, substr_count($json, 'gbuilder-admin-back"'), '목록으로 단추 없음');
    T::same(0, substr_count($json, 'admin.back_to_list'), '목록으로 문구 없음');
    $head = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-edit-header')[0] ?? [];
    T::true(str_contains((string) ($head['props']['className'] ?? ''), 'gbuilder:flex-wrap'), '머리 줄바꿈');
    $left = (string) ($head['children'][0]['props']['className'] ?? '');
    T::true(str_contains($left, 'gbuilder:min-w-0') && str_contains($left, 'gbuilder:flex-1'), '이름 쪽이 줄어듦');
    $right = $head['children'][1] ?? [];
    $rc = (string) ($right['props']['className'] ?? '');
    T::true(str_contains($rc, 'gbuilder:ml-auto') && str_contains($rc, 'gbuilder:shrink-0'), '발행 쪽은 오른쪽 끝·줄지 않음');
    $pub = g7b_ts_node($right, 'gbuilder-admin-publish')[0] ?? [];
    T::true(str_contains((string) ($pub['props']['className'] ?? ''), 'gbuilder:whitespace-nowrap'), '발행 단추 글자 한 줄');
    T::same('{{_local.dirty === true}}', $pub['props']['disabled'] ?? null, '발행 막힘 조건 그대로');
});

T::case('README 머리 — 윌리엄 페이지 빌더 / William Page Builder', function (): void {
    $readme = (string) file_get_contents(dirname(__DIR__, 2).'/README.md');
    T::true(str_starts_with($readme, "# 윌리엄 페이지 빌더 (g7-builder)\n"), '한국어 머리');
    T::true(str_contains($readme, "## English summary\nWilliam Page Builder "), '영어 요약 머리');
});

T::case('README, CHANGELOG and plugin.json tell the same version', function (): void {
    $root = dirname(__DIR__, 2);
    $version = (string) json_decode((string) file_get_contents($root.'/plugin.json'), true)['version'];
    $readme = (string) file_get_contents($root.'/README.md');
    foreach (['지금 판은 **'.$version.'**', '/tags/v'.$version.'.zip', 'g7-builder-'.$version.'/', 'g7-builder-'.$version.'.zip', 'This is version **'.$version.'**'] as $text) {
        T::true(str_contains($readme, $text), 'README: '.$text);
    }
    // an `Unreleased` entry on top is the next release in the making; the newest released entry tells the version
    preg_match('/^## \[(?!Unreleased\])([^\]]+)\]/m', (string) file_get_contents($root.'/CHANGELOG.md'), $m);
    T::same($version, $m[1] ?? null, 'the newest released CHANGELOG entry');
    T::same(false, array_key_exists('version', (array) json_decode((string) file_get_contents($root.'/composer.json'), true)), 'no second version in composer.json');
});
