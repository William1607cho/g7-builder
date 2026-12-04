<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\IconSet;

/*
 * Icon picker: every icon field shows the icon, its name and "Change"; "Change" remembers where the field is and opens
 * one dialog (name filter, "No icon" first, the icon grid — picture only, name as accessible name and hover title,
 * the current one marked by border colour only). Picking writes the value through the parent state, closes the dialog
 * and puts focus back on "Change". Narrow screens use fewer grid columns (engine `responsive`); the add-block grid too.
 */

/** @return list<array{0: string, 1: string, 2: string}> type, field or list, '' or list name — every icon field */
function g7b_ip_fields(): array
{
    $out = [];

    foreach (BlockRegistry::defaults()->names() as $type) {
        foreach (BlockRegistry::defaults()->get($type)->fields() as $name => $field) {
            if (($field['kind'] ?? '') === 'icon') {
                $out[] = [$type, (string) $name, ''];
            }
            if (($field['item']['icon']['kind'] ?? '') === 'icon') {
                $out[] = [$type, (string) $name, (string) $name];
            }
        }
    }

    return $out;
}

/** @return array<string, mixed> */
function g7b_ip_modal(): array
{
    foreach (g7b_ts_layout()['modals'] ?? [] as $m) {
        if (($m['id'] ?? null) === AdminLayoutGenerator::ICON_MODAL) {
            return $m;
        }
    }

    return [];
}

T::case('아이콘 칸 전수 — 게시판 계열 6종 블록 아이콘 + 버튼·히어로·CTA 버튼·격자·숫자 강조·SNS 항목 아이콘, 선택 상자 0', function (): void {
    $fields = g7b_ip_fields();
    $names = array_map(static fn (array $f): string => $f[0].'.'.$f[1], $fields);
    T::same(['recent.icon', 'popular.icon', 'ticker.icon', 'html.icon', 'gallery.icon', 'webzine.icon', 'button.buttons', 'grid.items', 'hero.buttons', 'cta.buttons', 'stats.items', 'social.items'], $names, '아이콘 칸 12곳(등록부 순서)');
    $json = g7b_ts_json();
    T::same(0, substr_count($json, '"options":"{{_local.gbIcons'), '아이콘 선택 상자 0(옛 드롭다운 없음)');
    T::same(0, substr_count($json, '"value":"","label":"$t:g7-builder.admin.none"'), '「없음」 선택지 목록 0');

    foreach ($fields as [$type, $name, $list]) {
        $id = $list === '' ? "gbuilder-admin-f-{$type}-{$name}" : "gbuilder-admin-f-{$type}-{$list}-icon-{{ii + 1}}";
        $btn = g7b_ts_node(g7b_ts_layout(), $id.'-change-{{ci + 1}}-{{bi + 1}}');
        T::same(1, count($btn), "{$type}.{$name} 바꾸기 단추 하나");
        $b = $btn[0] ?? [];
        T::same('$t:g7-builder.admin.icon_pick.change', $b['text'] ?? null, "{$type}.{$name} 「바꾸기」");
        T::same('dialog', $b['props']['aria-haspopup'] ?? null, "{$type}.{$name} 대화 상자를 연다");
        $acts = $b['actions'][0]['actions'] ?? [];
        T::same(['setState', 'setState', 'openModal'], array_column($acts, 'handler'), "{$type}.{$name} 기억 → 섹션 고정 → 열기");
        $g = $acts[0]['params']['gbIcon'] ?? [];
        T::same([$list, $type, $list === '' ? -1 : '{{ii}}'], [$g['l'] ?? null, $g['k'] ?? null, $g['i'] ?? null], "{$type}.{$name} 목록 이름·블록 종류·항목 번호");
        T::same('', $acts[0]['params']['gbIconQ'] ?? null, "{$type}.{$name} 검색어 비움");
        T::same(AdminLayoutGenerator::ICON_MODAL, $acts[2]['target'] ?? null, "{$type}.{$name} 아이콘 대화 상자");
        foreach (['-name', '-none', '-unknown'] as $suffix) {
            T::same(1, count(g7b_ts_node(g7b_ts_layout(), $id.$suffix)), "{$type}.{$name} 칸 글자 {$suffix}");
        }
    }
});

T::case('필수 아이콘(기본값 있음)과 선택 아이콘 — 「아이콘 없음」 칸은 필수면 흐림 + 이유', function (): void {
    foreach (g7b_ip_fields() as [$type, $name, $list]) {
        $id = $list === '' ? "gbuilder-admin-f-{$type}-{$name}" : "gbuilder-admin-f-{$type}-{$list}-icon-{{ii + 1}}";
        $g = (g7b_ts_node(g7b_ts_layout(), $id.'-change-{{ci + 1}}-{{bi + 1}}')[0]['actions'][0]['actions'][0]['params']['gbIcon'] ?? []);
        T::same($list === '', $g['r'] ?? null, "{$type}.{$name} 필수 여부(블록 아이콘만 필수)");
    }
    $off = g7b_ts_node(g7b_ip_modal(), 'gbuilder-admin-icon-none-off')[0] ?? [];
    T::same('true', $off['props']['disabled'] ?? null, '필수 칸의 「아이콘 없음」 흐림');
    T::same('$t:g7-builder.admin.icon_pick.required', $off['props']['title'] ?? null, '이유(마우스를 올리면)');
    T::same([], $off['actions'] ?? null, '누를 것 없음');
});

T::case('아이콘 대화 상자 — 제목에 대상, 검색 칸 맨 위, 결과 0 안내, 「아이콘 없음」 첫 칸, 격자, 닫기', function (): void {
    $m = g7b_ip_modal();
    T::same('Modal', $m['name'] ?? null, '엔진 Modal(Esc·바깥·초점 가둠 기본)');
    T::true(str_starts_with((string) ($m['props']['title'] ?? ''), '$t:g7-builder.admin.modal.icon_title|block={{'), '제목 「아이콘 고르기 · 블록 이름」');
    $body = $m['children'][0]['children'] ?? [];
    T::same('gbuilder-admin-icon-search', $body[0]['props']['data-testid'] ?? null, '맨 위 검색 칸');
    T::same('search', $body[0]['props']['type'] ?? null, '검색 입력');
    T::same('$t:g7-builder.admin.icon_pick.search', $body[0]['props']['aria-label'] ?? null, '검색 칸 이름');
    T::same('$t:g7-builder.admin.icon_pick.no_result', $body[1]['text'] ?? null, '결과 0 안내 한 줄');
    $grid = g7b_ts_node($m, 'gbuilder-admin-icon-grid')[0] ?? [];
    $cells = $grid['children'] ?? [];
    T::same(['gbuilder-admin-icon-none', 'gbuilder-admin-icon-none-off', 'gbuilder-admin-icon-{{ic.value}}'], array_map(static fn (array $c): ?string => $c['props']['data-testid'] ?? null, $cells), '첫 칸 「아이콘 없음」(필수면 흐린 것), 그다음 아이콘');
    T::same('gbuilder-admin-icon-close', g7b_ts_node($m, 'gbuilder-admin-icon-close')[0]['props']['data-testid'] ?? null, '닫기 단추');
    T::same(65, count(IconSet::names()), '아이콘 65종');
});

T::case('아이콘 칸 — 그림만(이름 글자 없음), 이름은 aria-label·title, 현재는 테두리 색만(굵기 같음)', function (): void {
    $tile = g7b_ts_node(g7b_ip_modal(), 'gbuilder-admin-icon-{{ic.value}}')[0] ?? [];
    T::same('{{ic.label}}', $tile['props']['aria-label'] ?? null, '이름 = aria-label');
    T::same('{{ic.label}}', $tile['props']['title'] ?? null, '이름 = 마우스 올림 표시');
    T::same(['g7-builder.Icon'], array_column($tile['children'] ?? [], 'name'), '그림 하나만(글자 없음)');
    T::true(! isset($tile['text']), '칸 글자 없음');
    $cls = (string) ($tile['props']['className'] ?? '');
    preg_match_all("/'(gbuilder:[^']*)'/", $cls, $m);
    T::same(2, count($m[1]), '켬·끔 두 클래스');
    $on = preg_split('/\s+/', $m[1][0] ?? '') ?: [];
    $off = preg_split('/\s+/', $m[1][1] ?? '') ?: [];
    $diff = array_values(array_merge(array_diff($on, $off), array_diff($off, $on)));
    sort($diff);
    T::same(['gbuilder:border-blue-600', 'gbuilder:border-gray-200', 'gbuilder:dark:border-blue-400', 'gbuilder:dark:border-gray-600'], $diff, '켬·끔 차이는 테두리 색뿐(배치 불변)');
    $acts = $tile['actions'][0]['actions'] ?? [];
    T::same(['setState', 'closeModal', 'g7-builder.reveal'], array_column($acts, 'handler'), '고르면: 부모에 씀 → 닫음 → 초점');
    T::same('$parent._local', $acts[0]['params']['target'] ?? null, '부모 상태(엔진 모달 규칙)');
    T::same(true, $acts[0]['params']['dirty'] ?? null, '편집 표시');
    T::same(true, $acts[2]['params']['focus'] ?? null, '초점 = 「바꾸기」');
    T::same("{{_global.gbIcon?.t ?? ''}}", $acts[2]['params']['testid'] ?? null, '기억한 단추로');
});

T::case('좁은 폭 — 아이콘 격자·블록 추가 격자 열 수를 엔진 responsive 로 줄임, 대화 상자 안 스크롤', function (): void {
    $grid = g7b_ts_node(g7b_ip_modal(), 'gbuilder-admin-icon-grid')[0] ?? [];
    T::true(str_contains((string) ($grid['props']['className'] ?? ''), 'gbuilder:grid-cols-8'), '넓은 폭 8열');
    T::true(str_contains((string) ($grid['responsive']['0-639']['props']['className'] ?? ''), 'gbuilder:grid-cols-5'), '좁은 폭 5열');
    $json = g7b_ts_json();
    T::same(0, preg_match_all('/gbuilder:(?:sm|md|lg|xl|2xl|max-sm|max-md):/', $json), 'Tailwind 폭 접두 0');
    T::true(str_contains($json, 'gbuilder:max-h-[60vh] gbuilder:overflow-y-auto'), '격자는 대화 상자 안에서 스크롤');
    $groups = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-add-block-grid')[0]['children'] ?? [];
    T::same(4, count($groups), '블록 추가 묶음 4');
    foreach ($groups as $g) {
        T::true(str_contains((string) ($g['children'][1]['responsive']['0-639']['props']['className'] ?? ''), 'gbuilder:grid-cols-3'), '블록 추가 좁은 폭 3열');
    }
});
