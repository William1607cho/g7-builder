<?php

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;

/*
 * 0.9.0 admin: "Template settings" card on the section layout tab — the "hide the title of linked pages" switch
 * (on when the layout has no setting yet). Home has no linked page: the switch is dimmed with the reason line; the
 * reason line keeps its place for every template (only turns invisible), so the form never moves.
 * The edited value lives in `_local.gbOpts` next to `_local.sections`: every save body carries it, and every state reset
 * or reload of the sections resets / reloads it too.
 */

function g7b_to_layout(): array
{
    return (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
}

/** @return list<array<string, mixed>> */
function g7b_to_walk(mixed $tree, callable $pick): array
{
    $out = [];
    if (is_array($tree)) {
        if ($pick($tree)) {
            $out[] = $tree;
        }
        foreach ($tree as $v) {
            array_push($out, ...g7b_to_walk($v, $pick));
        }
    }

    return $out;
}

T::case('관리자 — 템플릿 설정 카드: 레이아웃 탭에만, 제목 숨기기 스위치(설정 없으면 켬)', function (): void {
    $l = g7b_to_layout();
    $card = g7b_ts_node($l, 'gbuilder-admin-template-options');
    T::same(1, count($card), '카드 하나');
    T::true(str_contains((string) ($card[0]['if'] ?? ''), AdminLayoutGenerator::TAB.' === -1'), '섹션 레이아웃 탭에서만');
    T::true(str_contains((string) ($card[0]['if'] ?? ''), "query?.view === 'edit'"), '편집 화면에서만');
    $sw = g7b_ts_node($l, 'gbuilder-admin-opt-hide-page-title');
    T::same(1, count($sw), '스위치 하나');
    T::same('Toggle', $sw[0]['name'] ?? null, '엔진 Toggle');
    T::same('{{'.AdminLayoutGenerator::OPTS.'?.hide_page_title !== false}}', $sw[0]['props']['checked'] ?? null, '설정 없음·true = 켬, false 만 끔');
    T::same('{{'.AdminLayoutGenerator::KEY." === 'home'}}", $sw[0]['props']['disabled'] ?? null, '홈에서 흐림');
    $act = $sw[0]['actions'][0] ?? [];
    T::same(['change', 'setState'], [$act['type'] ?? null, $act['handler'] ?? null], '바꾸면 상태만');
    T::same('{{({...'.AdminLayoutGenerator::OPTS.', hide_page_title: $event.target.checked === true})}}', $act['params']['gbOpts'] ?? null, '다른 설정 칸은 그대로 두고 이 칸만(괄호 — 바인딩 끝 중괄호와 겹치지 않게)');
    T::same(true, $act['params']['dirty'] ?? null, '저장 단추가 켜짐(dirty)');
    $why = g7b_ts_node($l, 'gbuilder-admin-opt-hide-page-title-off');
    T::same(1, count($why), '이유 줄 하나');
    T::same('{{'.AdminLayoutGenerator::KEY." === 'home'}}", $why[0]['props']['data-off'] ?? null, '이유 줄은 홈에서만 보임');
    T::true(str_contains((string) ($why[0]['props']['className'] ?? ''), 'gbuilder:data-[off=false]:invisible'), '홈 밖에서는 자리만 남김(배치 그대로)');
    T::same(false, isset($why[0]['if']), '이유 줄은 조건 없이 늘 자리를 차지');
    $state = g7b_to_layout()['state'];
    T::true(array_key_exists('gbOpts', $state) && $state['gbOpts'] === null, '처음 상태 null(서버 값을 읽음)');
});

T::case('관리자 — 저장 본문마다 설정 칸을 함께 보냄, 섹션 상태를 비우거나 다시 읽는 곳마다 설정 상태도', function (): void {
    $l = g7b_to_layout();
    // write bodies bind the edited sections (a data source fallback holds a literal empty list — not a body)
    $bodies = g7b_to_walk($l, static fn (array $n): bool => is_array($n['config'] ?? null) && is_string($n['config']['sections'] ?? null));
    T::true(count($bodies) >= 2, '저장 본문 2곳 이상(초안 저장·바로 저장): '.count($bodies));
    foreach ($bodies as $b) {
        T::true(is_string($b['config']['options'] ?? null) && str_contains($b['config']['options'], 'gbOpts'), '본문에 options('.substr((string) $b['config']['sections'], 0, 30).')');
    }
    $resets = g7b_to_walk($l, static fn (array $n): bool => ($n['handler'] ?? null) === 'setState' && is_array($n['params'] ?? null) && array_key_exists('sections', $n['params']) && $n['params']['sections'] === null);
    T::true(count($resets) >= 6, '섹션 비우기 '.count($resets).'곳');
    foreach ($resets as $r) {
        T::true(array_key_exists('gbOpts', $r['params']) && $r['params']['gbOpts'] === null, '섹션을 비우면 설정도 비움');
    }
    $reloads = g7b_to_walk($l, static fn (array $n): bool => ($n['handler'] ?? null) === 'setState' && ($n['params']['sections'] ?? null) === '{{result.data?.config?.sections ?? null}}');
    T::true(count($reloads) >= 2, '저장 결과로 다시 채우기 '.count($reloads).'곳');
    foreach ($reloads as $r) {
        T::same('{{result.data?.config?.options ?? null}}', $r['params']['gbOpts'] ?? null, '저장 결과의 설정으로');
    }
});

T::case('관리자 — 새 문구 한국어·영어', function (): void {
    foreach (['ko', 'en'] as $lang) {
        $j = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/lang/'.$lang.'.json'), true);
        foreach (['template_options', 'hide_page_title', 'hide_page_title_hint', 'hide_page_title_off'] as $k) {
            T::true(is_string($j['admin'][$k] ?? null) && $j['admin'][$k] !== '', "{$lang} admin.{$k}");
        }
    }
});
