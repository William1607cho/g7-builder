<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * 0.8.0:
 * - "add block": one dashed "+ add block" box at the end of each column opens an in-layout dialog titled
 *   "섹션 N · 열 M에 블록 추가" with the icon grid (four groups). Picking a tile appends the block at the end of
 *   that column, closes the dialog and moves focus/scroll to the new block card. The dialog closes with its
 *   "close" button, Esc and a click outside (engine Modal defaults), and keeps focus inside (engine Modal).
 * - A new section tab scrolls into view in the tab bar.
 * - Publishing home warns (does not block) when another plugin that draws home (g7-home-widgets) is active.
 * Moving focus/scroll uses the plugin handler `g7-builder.reveal` (test-id shaped targets only).
 */

const G7B_AM_MODAL = 'gbuilder_add_block_modal';

/** @return array<string, mixed> the add-block dialog */
function g7b_am_modal(): array
{
    foreach (g7b_ts_layout()['modals'] ?? [] as $m) {
        if (($m['id'] ?? null) === G7B_AM_MODAL) {
            return $m;
        }
    }

    return [];
}

/** @return array<string, mixed> one node by test id inside the tree */
function g7b_am_one(mixed $tree, string $testId): array
{
    $nodes = g7b_ts_node($tree, $testId);
    T::same(1, count($nodes), '노드 하나: '.$testId);

    return $nodes[0] ?? [];
}

T::case('열 — 블록 목록 끝에 「+ 블록 추가」 박스 하나, 열 아래 아이콘 격자 없음', function (): void {
    $layout = g7b_ts_layout();
    T::same(0, count(g7b_ts_node($layout, 'gbuilder-admin-add-block-{{ci + 1}}')), '열마다 펼친 격자 없음');
    T::same(0, count(g7b_ts_node($layout['slots'] ?? [], 'gbuilder-admin-add-text-{{ci + 1}}')), '열 안 타일 없음');
    $col = g7b_am_one($layout, 'gbuilder-admin-col-{{ci + 1}}');
    $ids = array_map(static fn (array $c): string => (string) ($c['props']['data-testid'] ?? ''), $col['children'] ?? []);
    T::same('gbuilder-admin-add-box-{{ci + 1}}', end($ids), '열의 마지막 자식 = 추가 박스');
    $box = g7b_am_one($layout, 'gbuilder-admin-add-box-{{ci + 1}}');
    T::same('Button', $box['name'] ?? null, '박스는 단추(키보드)');
    $cls = (string) ($box['props']['className'] ?? '');
    foreach (['gbuilder:border-dashed', 'gbuilder:rounded-lg', 'gbuilder:p-3'] as $c) {
        T::true(str_contains($cls, $c), '목록 「+ 템플릿 추가」와 같은 점선 꼴 '.$c);
    }
    T::same('dialog', $box['props']['aria-haspopup'] ?? null, '대화 창을 연다(읽기)');
    T::same(['+', '$t:g7-builder.admin.add_block'], array_column($box['children'] ?? [], 'text'), '「+ 블록 추가」');
});

T::case('박스 누름 — 고른 섹션·열·새 블록 번호를 전역에, 편집 중 섹션 고정, 모달 열기', function (): void {
    $seq = g7b_am_one(g7b_ts_layout(), 'gbuilder-admin-add-box-{{ci + 1}}')['actions'][0] ?? [];
    T::same(['click', 'sequence'], [$seq['type'] ?? null, $seq['handler'] ?? null], '누르면 차례 실행');
    $a = $seq['actions'] ?? [];
    T::same(['setState', 'setState', 'openModal'], array_column($a, 'handler'), '전역 → 지역 → 모달');
    T::same('global', $a[0]['params']['target'] ?? null, '전역');
    // + the new block's id, made once here (the tile gives the block this id and opens that card)
    T::same(['s' => '{{(_computed?.gbTab ?? -1)}}', 'c' => '{{ci}}', 'n' => '{{(col.blocks?.length ?? 0) + 1}}', 'id' => "{{'b' + Date.now()}}"], $a[0]['params']['gbAddCol'] ?? null, '섹션·열·새 블록 번호');
    T::same('local', $a[1]['params']['target'] ?? null, '지역');
    T::same(false, array_key_exists('dirty', $a[1]['params'] ?? []), '모달만 열면 편집 표시를 켜지 않음');
    T::true(str_contains((string) ($a[1]['params']['sections'] ?? ''), '_local.sections ?? pageDraft'), '편집 중 섹션을 지역 상태로(모달이 $parent 로 읽음)');
    T::same(G7B_AM_MODAL, $a[2]['target'] ?? null, '모달 id');
});

T::case('블록 추가 모달 — 제목 「섹션 N · 열 M」, 격자 4묶음, 닫기 단추, Esc·바깥 누르기 기본값', function (): void {
    $m = g7b_am_modal();
    T::same('Modal', $m['name'] ?? null, '엔진 모달(레이아웃 안)');
    T::same('$t:g7-builder.admin.modal.add_block_title|section={{(_global.gbAddCol?.s ?? 0) + 1}}|column={{(_global.gbAddCol?.c ?? 0) + 1}}', $m['props']['title'] ?? null, '제목에 섹션·열');
    foreach (['closeOnEscape', 'closeOnBackdropClick', 'closeOnOverlayClick'] as $k) {
        T::same(false, array_key_exists($k, $m['props'] ?? []), $k.' 기본값(참) 그대로');
    }
    $grid = g7b_am_one($m, 'gbuilder-admin-add-block-grid');
    T::same(4, count($grid['children'] ?? []), '묶음 4');
    foreach (array_keys(AdminLayoutGenerator::BLOCK_GROUPS) as $i => $g) {
        T::same('group', $grid['children'][$i]['props']['role'] ?? null, $g.' 묶음 역할');
    }
    $close = g7b_am_one($m, 'gbuilder-admin-add-block-close');
    T::same('$t:g7-builder.admin.modal.close', $close['text'] ?? null, '「닫기」');
    T::same(['closeModal', G7B_AM_MODAL], [$close['actions'][0]['handler'] ?? null, $close['actions'][0]['target'] ?? null], '닫기 → 모달 닫기');
});

T::case('타일 — 부모 지역 섹션의 그 열 끝에 더하고 편집 표시, 모달 닫고, 새 블록 카드로 초점·스크롤', function (): void {
    $m = g7b_am_modal();
    // hero has no tile of its own — "Image · text overlay" adds an image block (UiShapeSwitchTest)
    foreach (array_diff_key(AdminLayoutGenerator::BLOCK_ICONS, ['hero' => true]) as $type => $icon) {
        $tile = g7b_am_one($m, 'gbuilder-admin-add-'.$type);
        T::same('Button', $tile['name'] ?? null, $type.' 단추');
        T::same(['g7-builder.Icon', 'Span'], array_column($tile['children'] ?? [], 'name'), $type.' 아이콘 위·이름 아래');
        $seq = $tile['actions'][0] ?? [];
        T::same(['click', 'sequence'], [$seq['type'] ?? null, $seq['handler'] ?? null], $type.' 차례 실행');
        $a = $seq['actions'] ?? [];
        T::same(['setState', 'closeModal', 'g7-builder.reveal'], array_column($a, 'handler'), $type.' 더하기 → 닫기 → 초점');
        T::same('$parent._local', $a[0]['params']['target'] ?? null, $type.' 부모 지역 상태(모달 닫기 전)');
        T::same(true, $a[0]['params']['dirty'] ?? null, $type.' 편집 표시');
        $sec = (string) ($a[0]['params']['sections'] ?? '');
        T::true(str_contains($sec, "type: '{$type}'"), $type.' 종류');
        T::true(str_contains($sec, '$parent._local?.sections') && str_contains($sec, '_global.gbAddCol'), $type.' 부모 섹션·전역 열');
        T::same(G7B_AM_MODAL, $a[1]['target'] ?? null, $type.' 모달 닫기');
        T::same(['testid' => 'gbuilder-admin-blk-{{(_global.gbAddCol?.c ?? 0) + 1}}-{{_global.gbAddCol?.n ?? 0}}', 'focus' => true], $a[2]['params'] ?? null, $type.' 새 블록 카드');
    }
});

T::case('섹션 추가 — 새 탭이 보이는 자리로(탭 줄 가로 스크롤, 초점은 옮기지 않음)', function (): void {
    $seq = g7b_am_one(g7b_ts_layout(), 'gbuilder-admin-add-section')['actions'][0] ?? [];
    $a = $seq['actions'] ?? [];
    T::same(['setState', 'navigate', 'g7-builder.reveal'], array_column($a, 'handler'), '섹션 더하기 → 주소 → 탭 보이기');
    T::same(['testid' => 'gbuilder-admin-tab-{{(_local.sections ?? pageDraft?.data?.config?.sections ?? []).length}}', 'focus' => false], $a[2]['params'] ?? null, '새 탭(마지막 번호)');
});

T::case('홈 발행 안내 — 홈 화면을 그리는 다른 플러그인이 켜져 있으면 한 줄(막지 않음), 목록 모르면 없음', function (): void {
    $m = [];
    foreach (g7b_ts_layout()['modals'] ?? [] as $x) {
        if (($x['id'] ?? null) === 'gbuilder_publish_modal') {
            $m = $x;
        }
    }
    $p = g7b_am_one($m, 'gbuilder-admin-publish-hw-notice');
    T::same('$t:g7-builder.admin.modal.home_widgets_notice', $p['text'] ?? null, '안내 문구');
    T::same('{{'.AdminLayoutGenerator::KEY." === 'home' && (_global.activePlugins?.includes('g7-home-widgets') ?? false)}}", $p['if'] ?? null, '홈(주소 키 식) + 활성 목록에 홈 위젯(모르면 거짓)');
    $confirm = g7b_am_one($m, 'gbuilder_publish_modal-confirm');
    T::same('apiCall', $confirm['actions'][0]['handler'] ?? null, '확인 단추는 그대로(막지 않음)');
});

T::case('문구 — ko·en', function (): void {
    $root = dirname(__DIR__, 2);
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true)['admin']['modal'] ?? [];
    $en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true)['admin']['modal'] ?? [];
    T::same('섹션 {{section}} · 열 {{column}}에 블록 추가', $ko['add_block_title'] ?? null, 'ko 제목');
    T::same('닫기', $ko['close'] ?? null, 'ko 닫기');
    T::same('다른 플러그인(홈 화면 설정)이 홈을 그리고 있어 방문자 화면에 보이지 않을 수 있습니다.', $ko['home_widgets_notice'] ?? null, 'ko 안내');
    foreach (['add_block_title', 'close', 'home_widgets_notice'] as $k) {
        T::true(is_string($en[$k] ?? null) && $en[$k] !== '', 'en '.$k);
    }
});

T::case('초점·스크롤 핸들러 — 허용 목록·원본 JS 등록, testid 꼴만 받음', function (): void {
    T::true(in_array('g7-builder.reveal', AdminLayoutGenerator::ALLOWED_HANDLERS, true), '허용 핸들러');
    $js = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/main.js');
    T::true(str_contains($js, "ID + '.reveal'"), '원본 등록');
    T::true(str_contains($js, '/^gbuilder-admin-[a-z0-9{}-]+$/') === false && str_contains($js, 'REVEAL_RULE = /^gbuilder-admin-[a-z0-9-]{1,80}$/'), 'testid 꼴 규칙');
    $dist = (string) file_get_contents(dirname(__DIR__, 2).'/dist/js/plugin.iife.js');
    T::true(str_contains($dist, "ID + '.reveal'"), '배포 JS 에도');
    // browser: the engine Modal gives focus back to the opener when it unmounts — focus must wait until no dialog is open
    T::true(str_contains($js, "document.querySelector('[aria-modal=\"true\"]')"), '열린 모달이 있으면 초점 옮기기를 기다림');
    T::true(str_contains($js, 'MAX_FRAMES = 60'), '최대 60프레임');
    // browser: after a tab move the tab bar is redrawn — scroll the element looked up again after a short settle
    // 1.1.0: counted inside reveal itself — the leave handler (section name box) looks the element up once on its own
    $revealFn = (string) strstr((string) strstr($js, 'function reveal(action)'), 'function leave(action)', true);
    $leaveFn = (string) strstr((string) strstr($js, 'function leave(action)'), '/*', true);
    T::true(str_contains($js, 'SETTLE_MS = 50') && substr_count($revealFn, "document.querySelector('[data-testid=\"' + id + '\"]')") === 2, '잠깐 뒤 요소를 다시 찾아 스크롤·초점');
    T::same(1, substr_count($leaveFn, "document.querySelector('[data-testid=\"' + id + '\"]')"), 'leave 는 한 번 찾아 초점만 뺌');
});

T::case('새 블록 카드에 초점이 갈 자리 — 카드는 testid 를 가진 Div(핸들러가 tabindex -1 을 붙임)', function (): void {
    $card = g7b_am_one(g7b_ts_layout(), 'gbuilder-admin-blk-{{ci + 1}}-{{bi + 1}}');
    T::same('Div', $card['name'] ?? null, '카드');
});
