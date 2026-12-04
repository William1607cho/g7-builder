<?php

use G7BuilderDev\AdminLayoutGenerator;

/*
 * 0.9.0: the edit view says which edit mode is on, right above the edit header (whose height differs by mode) —"Direct edit: Save goes to visitors at
 * once" / "Draft edit: Save draft does not change what visitors see; publish does". Both lines sit in the same grid
 * cell and the one not in use only turns invisible, so the banner keeps one height and switching mode never moves
 * the form. The save button names differ by mode ("Save draft" / "Save").
 */

const G7B_MB_MODE = "(_computed?.gbMode ?? 'draft')";

T::case('지금 방식 띠 — 편집 머리 바로 위(머리 높이가 방식마다 달라도 띠 자리는 같음), 편집 화면에서만', function (): void {
    $page = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin')[0] ?? [];
    $kids = array_map(static fn (array $c): ?string => $c['props']['data-testid'] ?? null, $page['children'] ?? []);
    $head = array_search('gbuilder-admin-edit-header', $kids, true);
    T::true($head !== false, '편집 머리 있음');
    T::same('gbuilder-admin-mode-now', $kids[$head - 1] ?? null, '편집 머리 바로 앞');
    $box = g7b_ts_node($page, 'gbuilder-admin-mode-now')[0] ?? [];
    T::same('{{'.AdminLayoutGenerator::EDITING.'}}', $box['if'] ?? null, '조건은 편집 화면인지뿐(방식으로 생겼다 사라지지 않음)');
    T::same('{{'.G7B_MB_MODE.'}}', $box['props']['data-mode'] ?? null, '띠 색은 지금 방식 표식으로');
    T::same('note', $box['props']['role'] ?? null, '안내 역할');
});

T::case('지금 방식 띠 — 두 문구가 한 칸에 겹치고 안 쓰는 쪽은 글자만 숨김(배치 불변)', function (): void {
    foreach (['direct', 'draft'] as $mode) {
        $line = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-mode-now-'.$mode)[0] ?? [];
        T::same('$t:g7-builder.admin.mode_now_'.$mode, $line['text'] ?? null, $mode.' 문구 키');
        T::same(false, isset($line['if']), $mode.' 줄은 늘 자리를 차지');
        T::same('{{'.G7B_MB_MODE." !== '{$mode}'}}", $line['props']['data-off'] ?? null, $mode.' 숨김 조건');
        $cls = (string) ($line['props']['className'] ?? '');
        T::true(str_contains($cls, 'gbuilder:[grid-area:1/1]') && str_contains($cls, 'gbuilder:data-[off=true]:invisible'), $mode.' 같은 칸·글자만 숨김');
    }
    $box = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-mode-now')[0] ?? [];
    T::true(str_contains((string) ($box['props']['className'] ?? ''), 'gbuilder:grid '), '띠는 격자(두 줄 겹침)');
});

T::case('지금 방식 띠 — 방식마다 색이 다르고 글자 대비가 높은 짝(밝음·어두움)', function (): void {
    $cls = (string) ((g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-mode-now')[0] ?? [])['props']['className'] ?? '');
    foreach ([
        'gbuilder:border-blue-600', 'gbuilder:bg-blue-50', 'gbuilder:text-blue-900',
        'gbuilder:data-[mode=draft]:border-amber-600', 'gbuilder:data-[mode=draft]:bg-amber-50', 'gbuilder:data-[mode=draft]:text-amber-900',
        'gbuilder:dark:bg-gray-900', 'gbuilder:dark:text-blue-200', 'gbuilder:dark:data-[mode=draft]:text-amber-200',
    ] as $c) {
        T::true(str_contains($cls, $c), '색 클래스: '.$c);
    }
});

T::case('지금 방식 문구 — 단추 이름과 같은 낱말(ko·en), 저장 단추는 방식마다 이름이 다름', function (): void {
    foreach (['ko', 'en'] as $lang) {
        $a = g7b_ub_json_file('resources/lang/'.$lang.'.json')['admin'];
        foreach (['mode_now_direct', 'mode_now_draft'] as $k) {
            T::true(is_string($a[$k] ?? null) && $a[$k] !== '', $lang.' '.$k);
        }
        T::true($a['save'] !== $a['save_direct'], $lang.' 저장 단추 이름이 방식마다 다름');
        T::true(str_contains($a['mode_now_direct'], $a['mode_direct']) && str_contains($a['mode_now_direct'], $a['save_direct']), $lang.' 바로 편집 문구에 방식·단추 이름');
        T::true(str_contains($a['mode_now_draft'], $a['mode_draft']) && str_contains($a['mode_now_draft'], $a['save']) && str_contains($a['mode_now_draft'], $a['publish_template']), $lang.' 초안 편집 문구에 방식·단추·발행 이름');
    }
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin'];
    T::same('초안 저장', $ko['save'], '초안 편집 저장 단추 = 「초안 저장」');
});
