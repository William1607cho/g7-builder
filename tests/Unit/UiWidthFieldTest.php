<?php

/*
 * 0.9.0 admin screen: the section "Width" field offers full width (window), wide and content width in every template
 * (the 0.8.0 dimmed "full" outside home and its notice are gone), with a one-line help; "Inner content width" is usable
 * only while the width is full — dimmed (not hidden) with the reason otherwise, so the form layout never moves.
 * The list guide explains the three widths. The permission tree name is "Page Builder".
 */

T::case('폭 칸 — 선택지 셋(전체 폭·와이드·본문 폭), 어느 템플릿에서도 흐림 없음, 도움말', function (): void {
    $width = g7b_uc_one('gbuilder-admin-f-section-width');
    $opts = $width['props']['options'] ?? [];
    T::same(['full', 'outer', 'content'], array_column($opts, 'value'), '선택지 순서(넓은 것부터)');
    foreach ($opts as $o) {
        T::same(false, array_key_exists('disabled', $o), '흐림 없음: '.$o['value']);
        T::same('$t:g7-builder.admin.option.section.width.'.$o['value'], $o['label'] ?? null, '이름 키: '.$o['value']);
    }
    T::same([], g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-width-home-only'), '0.8.0 「홈만」 안내 노드 없음');
    $help = g7b_uc_one('gbuilder-admin-width-help');
    T::same('$t:g7-builder.admin.width_help', $help['text'] ?? null, '세 폭 도움말');
    T::same(false, isset($help['if']), '도움말은 늘 보임');
});

T::case('안쪽 내용 폭 — 폭이 전체 폭일 때만 쓸 수 있음, 아니면 흐림 + 이유(숨기지 않음)', function (): void {
    $inner = g7b_uc_one('gbuilder-admin-f-section-inner_width');
    $off = (string) ($inner['props']['disabled'] ?? '');
    T::true(str_contains($off, 'settings?.width') && str_contains($off, "!== 'full'"), '흐림 조건 = 폭이 전체 폭이 아님');
    T::same(['outer', 'content', 'full'], array_column($inner['props']['options'] ?? [], 'value'), '선택지(와이드 기본)');
    T::same(false, isset($inner['if']), '칸은 숨기지 않음(배치 그대로)');
    $why = g7b_uc_one('gbuilder-admin-inner-width-off');
    T::same('$t:g7-builder.admin.inner_width_off', $why['text'] ?? null, '이유 문구');
    // the reason line always keeps its place (no `if`) and only turns invisible — the form height never changes
    T::same(false, isset($why['if']), '이유 줄은 늘 자리를 차지(배치 불변)');
    T::same(AdminLayoutGeneratorProbe::muted().' gbuilder:data-[off=false]:invisible', $why['props']['className'] ?? null, '쓸 수 있을 때는 글자만 숨김(invisible)');
    T::same($off, $why['props']['data-off'] ?? null, '흐림 조건과 같은 표식');
    // the reason sits in the same field box as the select
    $box = g7b_wf_parent_of(g7b_ts_layout(), 'gbuilder-admin-f-section-inner_width');
    T::true(in_array('gbuilder-admin-inner-width-off', array_map(static fn (array $c): ?string => $c['props']['data-testid'] ?? null, $box['children'] ?? []), true), '이유 줄은 안쪽 내용 폭 칸 안');
});

/** the node whose direct children include the given test id */
function g7b_wf_parent_of(mixed $tree, string $testId): array
{
    if (! is_array($tree)) {
        return [];
    }
    foreach ($tree['children'] ?? [] as $child) {
        if (is_array($child) && ($child['props']['data-testid'] ?? null) === $testId) {
            return $tree;
        }
    }
    foreach ($tree as $v) {
        $found = is_array($v) ? g7b_wf_parent_of($v, $testId) : [];
        if ($found !== []) {
            return $found;
        }
    }

    return [];
}

final class AdminLayoutGeneratorProbe
{
    public static function muted(): string
    {
        return (string) (new ReflectionClassConstant(G7BuilderDev\AdminLayoutGenerator::class, 'C_MUTED'))->getValue();
    }
}

T::case('언어 파일 — 새 문구 있음, 옛 「홈만」 문구 없음(ko·en)', function (): void {
    foreach (['ko', 'en'] as $lang) {
        $a = g7b_ub_json_file('resources/lang/'.$lang.'.json')['admin'];
        foreach (['width_help', 'inner_width_off'] as $k) {
            T::true(is_string($a[$k] ?? null) && $a[$k] !== '', $lang.' '.$k);
        }
        T::same(false, array_key_exists('width_home_only', $a), $lang.' width_home_only 지움');
        T::true(is_string($a['guide']['item7'] ?? null) && $a['guide']['item7'] !== '', $lang.' 설명서 7번(세 폭)');
    }
    $ko = g7b_ub_json_file('resources/lang/ko.json')['admin'];
    foreach (['전체 폭', '와이드', '본문 폭'] as $w) {
        T::true(str_contains($ko['width_help'], $w) && str_contains($ko['guide']['item7'], $w), '세 폭 이름: '.$w);
    }
    T::true(str_contains($ko['inner_width_off'], '전체 폭'), '이유에 「전체 폭」');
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
