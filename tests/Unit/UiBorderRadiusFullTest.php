<?php

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\SectionSettings;

/*
 * 0.9.0 admin: the section "corner radius" (block border group) is not used in a full-width section (blocks are square
 * there) — dimmed with the reason while the width is full. The value is kept. The reason line always keeps its place
 * and only turns invisible otherwise, so switching the width never moves the form.
 */

T::case('관리자 — 섹션 설정 「모서리 둥글기」: 전체 폭이면 흐림 + 이유(자리 고정), 테두리 색 없을 때 흐림은 그대로', function (): void {
    $l = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $sel = g7b_ts_node($l, 'gbuilder-admin-f-section-border_radius');
    T::same(1, count($sel), '둥글기 선택 하나');
    $off = (string) ($sel[0]['props']['disabled'] ?? '');
    T::true(str_contains($off, "settings?.border_color ?? '') === ''"), '색 없음 → 흐림(그대로)');
    T::true(str_contains($off, "settings?.width ?? '') === 'full'"), '전체 폭 → 흐림');
    $why = g7b_ts_node($l, 'gbuilder-admin-border-radius-full-off');
    T::same(1, count($why), '이유 줄 하나');
    T::true(str_contains((string) ($why[0]['props']['data-off'] ?? ''), "settings?.width ?? '') === 'full'"), '이유 줄은 전체 폭에서만 보임');
    T::true(str_contains((string) ($why[0]['props']['className'] ?? ''), 'gbuilder:data-[off=false]:invisible'), '그 밖에서는 자리만(폭을 바꿔도 배치 그대로)');
    T::same(false, isset($why[0]['if']), '조건 없이 늘 자리를 차지');
    foreach (['border_width', 'border_style'] as $f) {
        $other = g7b_ts_node($l, 'gbuilder-admin-f-section-'.$f)[0]['props']['disabled'] ?? '';
        T::same(false, str_contains((string) $other, "'full'"), $f.' — 전체 폭과 무관(그대로)');
    }
    T::same(['width', 'full'], SectionSettings::fields()['border_radius']['off_if'] ?? null, '선언: 폭이 full 이면 쓰지 않음');
});

T::case('관리자 — 둥글기 이유 문구 한국어·영어', function (): void {
    foreach (['ko', 'en'] as $lang) {
        $j = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/lang/'.$lang.'.json'), true);
        T::true(is_string($j['admin']['border_radius_full_off'] ?? null) && $j['admin']['border_radius_full_off'] !== '', "{$lang} admin.border_radius_full_off");
    }
});
