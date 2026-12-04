<?php

/*
 * 0.9.0 admin screen: the section "Width" field offers full width (window), wide and content width in every template
 * (the 0.8.0 dimmed "full" outside home and its notice are gone), without a help line. The list guide explains the three widths. The permission tree name is "Page Builder".
 */

T::case('폭 칸 — 선택지 셋(전체 폭·와이드·본문 폭), 어느 템플릿에서도 흐림 없음, 도움말 줄 없음', function (): void {
    $width = g7b_uc_one('gbuilder-admin-f-section-width');
    $opts = $width['props']['options'] ?? [];
    T::same(['full', 'outer', 'content'], array_column($opts, 'value'), '선택지 순서(넓은 것부터)');
    foreach ($opts as $o) {
        T::same(false, array_key_exists('disabled', $o), '흐림 없음: '.$o['value']);
        T::same('$t:g7-builder.admin.option.section.width.'.$o['value'], $o['label'] ?? null, '이름 키: '.$o['value']);
    }
    T::same([], g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-width-home-only'), '0.8.0 「홈만」 안내 노드 없음');
    // the three widths are explained in the list guide only (no help line under the field)
    T::same([], g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-width-help'), '폭 칸 도움말 없음');
    T::same(false, str_contains(json_encode(g7b_ts_layout(), JSON_UNESCAPED_UNICODE), 'admin.width_help'), '도움말 번역 키 참조 없음');
});

T::case('언어 파일 — 새 문구 있음, 옛 「홈만」 문구 없음(ko·en)', function (): void {
    foreach (['ko', 'en'] as $lang) {
        $a = g7b_ub_json_file('resources/lang/'.$lang.'.json')['admin'];
        T::same(false, array_key_exists('width_help', $a), $lang.' width_help 지움');
        T::same(false, array_key_exists('width_home_only', $a), $lang.' width_home_only 지움');
        T::true(is_string($a['guide']['item7'] ?? null) && $a['guide']['item7'] !== '', $lang.' 설명서 7번(세 폭)');
    }
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin'];
    foreach (['전체 폭', '와이드', '본문 폭'] as $w) {
        T::true(str_contains($ko['guide']['item7'], $w), '설명서 7번에 세 폭 이름: '.$w);
    }
});

T::case('목록 설명서 — 7줄(세 폭 설명 포함)', function (): void {
    $guide = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-guide')[0] ?? [];
    $ol = $guide['children'][1] ?? [];
    T::same(array_map(static fn (int $n): string => '$t:g7-builder.admin.guide.item'.$n, range(1, 7)), array_column($ol['children'] ?? [], 'text'), '7줄');
});

T::case('권한 묶음 이름 — 「페이지 빌더」(en Page Builder), 식별자·배정 역할 그대로', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/plugin.php');
    T::true(str_contains($src, "'name' => ['ko' => '페이지 빌더', 'en' => 'Page Builder'],"), '묶음 이름');
    $i = strpos($src, "'identifier' => 'pages',");
    $a = $i === false ? false : strpos($src, "'action' => 'manage',", $i);
    $r = $a === false ? false : strpos($src, "'roles' => ['admin'],", $a);
    $between = ($i !== false && $r !== false) ? substr($src, $i + 1, $r - $i) : '';
    T::true($r !== false && substr_count($between, "'identifier' =>") === 0 && substr_count($between, "'action' =>") === 1, '식별자 g7-builder.pages.manage·기본 역할 admin 그대로(한 권한 항목 안)');
    T::same(false, str_contains($src, "'name' => ['ko' => '빌더', 'en' => 'Builder'],"), '옛 이름 없음');
});
