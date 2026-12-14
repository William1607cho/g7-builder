<?php

use G7BuilderDev\AdminLayoutGenerator;

/*
 * Image ↔ banner (hero): one "Image · text overlay" tile (adds an image block), "Shape" buttons at the top of the
 * image and hero forms; switching with nothing to lose edits at once, otherwise the dialog lists the fields first
 * and its confirm switches the block remembered by section · column · block. The expressions are evaluated with the
 * engine evaluator in the expression tests (eval1d2: shape cases).
 */

T::case('모양 단추 — 이미지·히어로 폼에만, 지금 모양이 눌림', function (): void {
    $l = g7b_ts_layout();
    $group = g7b_ts_node($l, 'gbuilder-admin-shape')[0] ?? [];
    T::same(g7b_open_if("{{blk.type === 'image' || blk.type === 'hero'}}"), $group['if'] ?? null, '두 종류에만');
    T::same('group', $group['props']['role'] ?? null, '묶음 역할');
    foreach (['image', 'hero'] as $to) {
        $b = g7b_ts_node($l, 'gbuilder-admin-shape-'.$to)[0] ?? [];
        T::same("{{blk.type === '{$to}'}}", $b['props']['aria-pressed'] ?? null, $to.' 눌림 = 지금 모양');
        T::same('$t:g7-builder.admin.shape_'.$to, $b['text'] ?? null, $to.' 문구');
    }
});

T::case('바꾸기 — 잃을 값이 없으면 바로(편집 표시), 있으면 확인 창(섹션·열·블록 기억)', function (): void {
    $b = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-shape-hero')[0] ?? [];
    $a = $b['actions'][0]['actions'] ?? [];
    T::same(['setState', 'setState', 'setState', 'setState', 'openModal'], array_column($a, 'handler'), '차례');
    T::same(['{{'.'(_computed?.gbTab ?? -1)'.'}}', '{{ci}}', '{{bi}}', 'hero'], [$a[1]['params']['gbShape']['s'] ?? null, $a[1]['params']['gbShape']['c'] ?? null, $a[1]['params']['gbShape']['b'] ?? null, $a[1]['params']['gbShape']['to'] ?? null], '기억: 섹션·열·블록·바꿀 모양');
    T::true(str_contains((string) ($a[2]['if'] ?? ''), ").length === 0}}") && ($a[2]['params']['dirty'] ?? null) === true && str_contains((string) ($a[2]['params']['sections'] ?? ''), "type: 'hero'"), '잃을 값 없음 → 바로 바꾸고 편집 표시');
    T::true(str_contains((string) ($a[4]['if'] ?? ''), ').length > 0}}') && ($a[4]['target'] ?? null) === AdminLayoutGenerator::SHAPE_MODAL, '잃을 값 있음 → 확인 창');
    T::true(str_contains((string) ($a[2]['if'] ?? ''), "blk.type === 'image'"), '지금 모양과 같은 단추는 아무것도 안 함');
});

T::case('확인 창 — 잃는 칸 이름(칸 이름 문구), 확인은 부모 상태에 쓰고 닫음', function (): void {
    $m = array_values(array_filter(g7b_ts_layout()['modals'] ?? [], static fn (array $x): bool => ($x['id'] ?? '') === AdminLayoutGenerator::SHAPE_MODAL))[0] ?? [];
    $json = (string) json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    foreach (['image.alt', 'image.href', 'image.radius', 'hero.eyebrow', 'hero.buttons', 'hero.bg_color'] as $f) {
        [$from, $name] = explode('.', $f);
        T::true(str_contains($json, "\$t:g7-builder.admin.field.{$from}.{$name}") && str_contains($json, ".includes('{$f}')"), '잃는 칸 표시: '.$f);
    }
    $confirm = g7b_ts_node($m, AdminLayoutGenerator::SHAPE_MODAL.'-confirm')[0] ?? [];
    $acts = $confirm['actions'][0]['actions'] ?? [];
    T::same(['setState', 'setState', 'closeModal'], array_column($acts, 'handler'), '바꾸기(모양별 하나) → 닫기');
    T::same(['$parent._local', true], [$acts[0]['params']['target'] ?? null, $acts[0]['params']['dirty'] ?? null], '부모 상태·편집 표시');
    T::true(str_contains((string) ($acts[0]['params']['sections'] ?? ''), '(_global.gbShape?.b ?? -1)'), '기억한 블록만');
});

T::case('배너 → 이미지 「배경」 — 이미지 배경이어도 주소가 비었거나 검사에서 떨어지면 잃는 칸(글자가 사라지므로)', function (): void {
    $b = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-shape-image')[0] ?? [];
    $lost = (string) ($b['actions'][0]['actions'][1]['params']['gbShape']['lost'] ?? '');
    T::true(str_contains($lost, "!(blk.props?.background === 'image' && typeof blk.props?.bg_image === 'string' && [blk.props.bg_image].some((u) => u.length > 0"), '배경 판정이 주소까지 본다(문자열만 — 서버도 문자열 아닌 값은 버림)');
    T::true(str_contains($lost, "u.startsWith('/') && !u.startsWith('//')") && str_contains($lost, "u.toLowerCase().startsWith('https://')"), '사이트 경로·https 만 남는 주소로 본다(서버 검사기 IMAGE 와 같은 형태)');
    T::true(str_contains($lost, 'c !== 38 && c !== 92'), '엔티티(&)·역슬래시가 든 주소는 의심');
    T::true(! str_contains($lost, 'http://'),'http 는 이미지 주소로 받지 않음');
});

T::case('블록 추가 — 「이미지·텍스트 오버레이」 타일 하나(히어로 타일 없음), 이미지 블록으로', function (): void {
    $l = g7b_ts_layout();
    T::same([], g7b_ts_node($l, 'gbuilder-admin-add-hero'), '히어로 타일 없음');
    $tile = g7b_ts_node($l, 'gbuilder-admin-add-image')[0] ?? [];
    T::same('$t:g7-builder.admin.add_media_tile', $tile['children'][1]['text'] ?? null, '타일 이름');
    T::true(str_contains((string) json_encode($tile['actions'] ?? []), "type: 'image'"), '이미지 블록으로 추가');
});
