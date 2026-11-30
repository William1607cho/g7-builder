<?php

use G7BuilderDev\AdminLayoutGenerator;

/*
 * Preset slots on the admin screen: the slot list data source, "Overwrite preset N" ×4 in the "More" menu (dimmed
 * while there are unsaved edits or no sections), the two dialogs (number + current name; back to default names the
 * default), the cards (overwritten: "Default: <name>" + "Back to default"; home source: "Home"), apply by slot number.
 */

T::case('슬롯 데이터 소스 — 관리자 presets API, 실패하면 기본값 4장', function (): void {
    $ds = array_values(array_filter(g7b_ts_layout()['data_sources'] ?? [], static fn (array $d): bool => ($d['id'] ?? '') === 'presetSlots'))[0] ?? [];
    T::same([AdminLayoutGenerator::PRESETS_API, 'GET', true], [$ds['endpoint'] ?? null, $ds['method'] ?? null, $ds['auth_required'] ?? null], '관리자 API');
    T::same([[1, false], [2, false], [3, false], [4, false]], array_map(static fn (array $c): array => [$c['slot'], $c['modified']], $ds['fallback']['data'] ?? []), '기본값 4장');
    T::same($ds['fallback']['data'] ?? null, g7b_ts_layout()['state']['gbPresets'] ?? null, '처음 상태도 같은 4장');
});

T::case('더보기 — 「이 구성을 프리셋 N번에 덮어쓰기」 4개, 저장 안 한 변경·섹션 0 이면 흐림, 확인 창 하나', function (): void {
    $l = g7b_ts_layout();
    foreach ([1, 2, 3, 4] as $n) {
        $b = g7b_ts_node($l, 'gbuilder-admin-slot-overwrite-'.$n)[0] ?? [];
        T::same('$t:g7-builder.admin.slot_overwrite|slot='.$n, $b['text'] ?? null, $n.'번 문구');
        T::true(str_contains((string) ($b['props']['disabled'] ?? ''), '_local.dirty === true') && str_contains((string) ($b['props']['disabled'] ?? ''), '.length ?? 0) === 0'), $n.'번 — 변경·빈 구성이면 흐림');
        $set = $b['actions'][0]['actions'][2]['params']['gbuilderSlot'] ?? [];
        T::same($n, $set['slot'] ?? null, $n.'번 — 번호는 단추에 고정');
        T::same(AdminLayoutGenerator::SLOT_MODAL, $b['actions'][0]['actions'][3]['target'] ?? null, $n.'번 — 확인 창');
    }
});

T::case('확인 창 — 덮어쓰기 PUT(템플릿 키·편집 방식), 기본값으로 DELETE, 번호·지금 이름, 슬롯 목록 다시', function (): void {
    $modals = g7b_ts_layout()['modals'] ?? [];
    $by = static fn (string $id): array => array_values(array_filter($modals, static fn (array $m): bool => ($m['id'] ?? '') === $id))[0] ?? [];
    $over = (string) json_encode($by(AdminLayoutGenerator::SLOT_MODAL), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $reset = (string) json_encode($by(AdminLayoutGenerator::SLOT_RESET_MODAL), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::true(str_contains($over, '"method":"PUT"') && str_contains($over, AdminLayoutGenerator::PRESETS_API.'/{{_global.gbuilderSlot?.slot ?? 0}}'), '덮어쓰기 = PUT presets/번호');
    T::true(str_contains($over, '"page":"{{'.AdminLayoutGenerator::KEY.'}}"') && str_contains($over, '"mode":"{{'.AdminLayoutGenerator::MODE.'}}"'), '본문 = 템플릿 키 + 편집 방식');
    T::true(str_contains($over, 'modal.slot_target|slot=') && str_contains($over, 'modal.slot_target_home|slot='), '번호·지금 이름(홈이면 「홈」)');
    T::true(str_contains($reset, '"method":"DELETE"') && str_contains($reset, '|default={{_global.gbuilderSlot?.default_name'), '되돌리기 = DELETE, 기본값 이름');
    foreach ([$over, $reset] as $json) {
        T::true(str_contains($json, '"dataSourceId":"presetSlots"'), '슬롯 목록 다시');
    }
});

T::case('프리셋 카드 — 덮어쓴 슬롯만 「기본값: 이름」·「기본값으로 되돌리기」, 적용은 슬롯 번호로', function (): void {
    $l = g7b_ts_layout();
    $json = (string) json_encode(g7b_ts_node($l, 'gbuilder-admin-presets')[0] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::true(str_contains($json, '"source":"{{'.AdminLayoutGenerator::SLOT_CARDS.'}}"'), '카드 = 슬롯 목록');
    T::true(str_contains($json, 'slot_default_is|name={{pc.default_name}}') && str_contains($json, '"if":"{{pc.modified === true}}"'), '덮어쓴 슬롯만 기본값 이름');
    $reset = g7b_ts_node($l, 'gbuilder-admin-slot-reset-{{pc.slot}}')[0] ?? [];
    T::same('{{pc.modified === true}}', $reset['if'] ?? null, '되돌리기 단추는 덮어쓴 슬롯만');
    T::true(str_contains((string) ($reset['props']['className'] ?? ''), 'gbuilder:self-start'), '되돌리기 단추는 제 폭(카드 폭으로 늘지 않음)');
    $menu = g7b_ts_node($l, 'gbuilder-admin-more-menu')[0] ?? [];
    $narrow = (string) ($menu['responsive']['0-639']['props']['className'] ?? '');
    T::true(str_contains((string) ($menu['props']['className'] ?? ''), 'gbuilder:right-0') && str_contains($narrow, 'gbuilder:left-0') && ! str_contains($narrow, 'gbuilder:right-0'), '더보기 메뉴 — 넓으면 오른쪽, 좁으면 왼쪽 맞춤');
    T::true(str_contains($json, '$t:g7-builder.admin.bundles.home_label'), '홈에서 온 슬롯 이름 「홈」');
    T::true(str_contains($json, '"id":"{{String(pc.slot)}}"'), '적용 = 슬롯 번호');
    $apply = g7b_ts_node($l, 'gbuilder-admin-preset-apply-{{pc.id}}')[0] ?? [];
    T::true(str_contains((string) ($apply['props']['disabled'] ?? ''), 'pc.fallback === true'), '슬롯 목록이 오기 전(대체 카드)에는 적용 흐림');
    T::same([true, true, true, true], array_column(g7b_ts_layout()['state']['gbPresets'] ?? [], 'fallback'), '대체 카드 표시');
});
