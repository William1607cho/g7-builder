<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\IconSet;

/*
 * 0.8.0 step 2 (part B): "add block" is an icon grid — bundled Font Awesome Free 6.4.0 Solid icon above the block
 * name, grouped (text · boards · media · layout). One icon list file (`resources/icons/icons.json`) stays the source;
 * four icons were added from the 6.4.0 package (spacer, button, grid, hero). Keyboard: every tile is a button.
 */

T::case('080b 아이콘 원본 — 목록 65종(4종 더함), 사본·표시·라이선스 그대로', function (): void {
    $root = dirname(__DIR__, 2);
    $list = g7b_ub_json_file('resources/icons/icons.json');
    T::same(['package' => '@fortawesome/fontawesome-free', 'version' => '6.4.0', 'set' => 'solid'], $list['source'] ?? null, '원본 판');
    $names = $list['icons'] ?? [];
    T::same(65, count($names), '65종');
    T::same(['arrows-up-down', 'hand-pointer', 'table-cells-large', 'panorama'], array_slice($names, 61), '끝에 4종');
    foreach (array_slice($names, 61) as $n) {
        $svg = (string) @file_get_contents($root.'/resources/icons/fa-solid/'.$n.'.svg');
        T::true(str_contains($svg, 'Font Awesome Free 6.4.0') && str_contains($svg, 'License - https://fontawesome.com/license/free'), $n.' 사본·저작자 주석');
    }
    T::same($names, IconSet::names(), '블록 제목 아이콘 허용 목록도 같은 원본(함께 늘어남)');
    T::true(is_file($root.'/resources/icons/FA-LICENSE.txt'), 'FA-LICENSE.txt');
    $notice = (string) file_get_contents($root.'/resources/icons/NOTICE.md');
    T::true(str_contains($notice, 'CC BY 4.0') && str_contains($notice, '65종'), 'NOTICE: CC BY 4.0·65종');
});

T::case('080b 블록 아이콘·묶음 — 12종 모두 아이콘 하나·묶음 하나, 아이콘은 동봉 목록 안', function (): void {
    $types = BlockRegistry::defaults()->names();
    $icons = AdminLayoutGenerator::BLOCK_ICONS;
    T::same($types, array_keys($icons), '블록 차례 = 등록부');
    foreach ($icons as $type => $icon) {
        T::true(in_array($icon, IconSet::names(), true), $type.' 아이콘 동봉: '.$icon);
    }
    T::same(['spacer' => 'arrows-up-down', 'button' => 'hand-pointer', 'grid' => 'table-cells-large', 'hero' => 'panorama'], array_intersect_key($icons, array_flip(['spacer', 'button', 'grid', 'hero'])), '더한 4종 배정');
    $groups = AdminLayoutGenerator::BLOCK_GROUPS;
    T::same(['text', 'board', 'media', 'layout'], array_keys($groups), '묶음 차례(글·게시판·미디어·배치)');
    $all = array_merge(...array_values($groups));
    sort($all);
    // hero has no tile: the "Image · text overlay" tile adds an image block and the form switches its shape
    $sorted = array_values(array_diff($types, ['hero']));
    sort($sorted);
    T::same($sorted, $all, '모든 블록이 정확히 한 묶음에(히어로는 이미지 타일로)');
});

// 0.8.0 step 3: the grid moved into the add-block dialog (one grid; tile test ids no longer carry the column)
T::case('080b 블록 추가 격자 — 묶음별 아이콘 단추(아이콘 위·이름 아래), 옛 선택 상자 없음', function (): void {
    $json = g7b_ts_json();
    T::same(0, substr_count($json, 'admin.add_block_placeholder'), '옛 선택 상자 자리표시 없음');
    $area = g7b_uc_one('gbuilder-admin-add-block-grid');
    T::same('Div', $area['name'] ?? null, '격자 감싸개');
    $groups = $area['children'] ?? [];
    T::same(4, count($groups), '묶음 4');
    foreach (array_keys(AdminLayoutGenerator::BLOCK_GROUPS) as $i => $g) {
        $grp = $groups[$i] ?? [];
        T::same('group', $grp['props']['role'] ?? null, $g.' 묶음 역할');
        T::same('$t:g7-builder.admin.block_group.'.$g, $grp['props']['aria-label'] ?? null, $g.' 묶음 이름(읽기)');
        T::same('$t:g7-builder.admin.block_group.'.$g, $grp['children'][0]['text'] ?? null, $g.' 묶음 이름(보임)');
    }
    foreach (array_diff_key(AdminLayoutGenerator::BLOCK_ICONS, ['hero' => true]) as $type => $icon) {
        $tile = g7b_uc_one('gbuilder-admin-add-'.$type);
        T::same('Button', $tile['name'] ?? null, $type.' 단추(키보드 초점·Enter)');
        T::true(str_contains((string) ($tile['props']['className'] ?? ''), 'gbuilder:flex-col'), $type.' 아이콘 위·이름 아래');
        T::true(str_contains((string) ($tile['props']['className'] ?? ''), 'gbuilder:focus-visible:ring-2'), $type.' 초점 표시');
        T::same(['g7-builder.Icon', 'Span'], array_column($tile['children'] ?? [], 'name'), $type.' 아이콘 + 이름');
        T::same($icon, $tile['children'][0]['props']['name'] ?? null, $type.' 아이콘 이름');
        T::same($type === 'image' ? '$t:g7-builder.admin.add_media_tile' : '$t:g7-builder.admin.block_type.'.$type, $tile['children'][1]['text'] ?? null, $type.' 블록 이름(이미지는 「이미지·텍스트 오버레이」)');
        // browser: "HTML 직접 입력" broke inside a word — Korean names wrap between words
        T::true(str_contains((string) ($tile['children'][1]['props']['className'] ?? ''), 'gbuilder:break-keep'), $type.' 이름은 낱말 단위 줄바꿈');
        // 0.8.0 step 3: a sequence (add → close dialog → focus) — the add step is checked in UiAddBlockModalTest
        $act = $tile['actions'][0]['actions'][0] ?? [];
        T::same(['setState', true], [$act['handler'] ?? null, $act['params']['dirty'] ?? null], $type.' 누르면 열 끝에 더함·편집 표시');
        T::true(str_contains((string) ($act['params']['sections'] ?? ''), "type: '{$type}'"), $type.' 종류');
    }
});

T::case('080b 블록 묶음 문구 — ko·en', function (): void {
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin']['block_group'] ?? [];
    $en = g7b_ub_json_file('resources/lang/en.json')['admin']['block_group'] ?? [];
    T::same(['text' => '글', 'board' => '게시판', 'media' => '미디어', 'layout' => '배치'], $ko, 'ko');
    T::same(['text', 'board', 'media', 'layout'], array_keys($en), 'en 키');
});
