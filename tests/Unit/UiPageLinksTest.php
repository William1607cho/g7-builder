<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;

/*
 * Page linking on the admin screen: the links data source, the edit view card (picker of linkable pages not yet
 * linked, place end/start, link; linked pages with unlink or a dimmed unlink with the reason; home fixed; warnings),
 * the list box line, the notice for codes of deleted templates, and the two-way delete dialog.
 */

T::case('연결 데이터 소스 — 관리자 links API, 실패하면 빈 목록', function (): void {
    $ds = array_values(array_filter(g7b_ts_layout()['data_sources'] ?? [], static fn (array $d): bool => ($d['id'] ?? '') === 'pageLinks'))[0] ?? [];
    T::same([AdminLayoutGenerator::LINKS_API, 'GET', true], [$ds['endpoint'] ?? null, $ds['method'] ?? null, $ds['auth_required'] ?? null], '관리자 API');
    T::same(['available' => true, 'truncated' => false, 'pages' => []], $ds['fallback']['data'] ?? null, '실패 → 빈 목록');
});

T::case('편집 화면 「연결할 페이지」 — 고르기·자리·연결, 연결된 페이지와 해제, 홈은 고정, 안내 둘', function (): void {
    $l = g7b_ts_layout();
    $card = g7b_ts_node($l, 'gbuilder-admin-links')[0] ?? [];
    T::true(str_contains((string) ($card['if'] ?? ''), AdminLayoutGenerator::EDITING), '편집 화면에만');
    $json = (string) json_encode($card, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::true(str_contains($json, '$t:g7-builder.admin.links.home_fixed'), '홈은 「홈 화면(고정)」');
    T::true(str_contains($json, '$t:g7-builder.admin.links.no_published') && str_contains($json, 'pageDraft?.data?.has_published !== true'), '발행본 없으면 경고(막지 않음)');
    T::true(str_contains($json, '$t:g7-builder.admin.links.module_missing'), '페이지 모듈 없음 이유');
    $pick = g7b_ts_node($l, 'gbuilder-admin-link-pick')[0] ?? [];
    $options = (string) ($pick['props']['options'] ?? '');
    T::true(str_contains($options, 'p.linkable === true') && ! str_contains($options, '!p.codes.includes('), '고르기 목록 = 연결 가능한 페이지 전부(이미 연결된 페이지 포함)');
    T::true(str_contains($options, "{value: '-', label: '―'}"), '맨 앞은 「―」(고르지 않음)');
    // nothing picked by hand: the page this template was linked to first (the server marks it), else 「―」
    $value = (string) ($pick['props']['value'] ?? '');
    T::true(str_contains($value, '(p.first ?? []).includes(') && str_contains($value, "(_local.gbLinkPage ?? '') !== ''"), '고르지 않았으면 먼저 연결된 페이지가 골라져 보임');
    $add = g7b_ts_node($l, 'gbuilder-admin-link-add')[0] ?? [];
    $call = $add['actions'][0] ?? [];
    T::same(['apiCall', 'POST', AdminLayoutGenerator::LINKS_BASE], [$call['handler'] ?? null, $call['params']['method'] ?? null, $call['target'] ?? null], '연결 = POST 템플릿 links');
    T::same(['page_id', 'where'], array_keys($call['params']['body'] ?? []), '본문 page_id·where');
    $disabled = (string) ($add['props']['disabled'] ?? '');
    T::true(str_starts_with($disabled, '{{(pageLinks?.data?.available === false || (') && str_ends_with($disabled, " === '')}}"), '고른 페이지 없거나 모듈 없으면 흐림');
    // what is sent and what is dimmed read the same picked page as the picker shows ('-' picked by hand = none)
    $shown = substr($value, 2, (int) strpos($value, " === '' ? '-' : ") - 2);
    T::true($shown !== '' && str_contains($shown, " === '-' ? '' : ") && str_contains($disabled, $shown) && str_contains((string) ($call['params']['body']['page_id'] ?? ''), 'Number('.$shown." === '' ? '0' : "), '보내는 번호·흐림 판정 = 선택 칸이 보이는 페이지');
    T::same(['', ''], [$call['onSuccess'][0]['actions'][0]['params']['gbLinkPage'] ?? null, g7b_ts_node($l, 'gbuilder-admin-link-unlink-{{lp.id}}')[0]['actions'][0]['onSuccess'][0]['actions'][0]['params']['gbLinkPage'] ?? null], '연결·해제 뒤 고른 값 비움 → 남은 연결 기준');
    // a page that is already linked: the real button gives way to a dimmed one with the reason (hover and in words)
    $addOff = g7b_ts_node($l, 'gbuilder-admin-link-add-off')[0] ?? [];
    T::same(['true', '$t:g7-builder.admin.links.already_linked', '$t:g7-builder.admin.links.link'], [$addOff['props']['aria-disabled'] ?? null, $addOff['props']['title'] ?? null, $addOff['text'] ?? null], '이미 연결된 페이지 → 흐린 「연결」 + 이유');
    T::true(! isset($addOff['actions']), '흐린 단추는 동작 없음');
    T::true(str_contains((string) ($addOff['if'] ?? ''), '.some((p) => String(p.id) === ') && ($add['if'] ?? '') === str_replace('{{', '{{!', (string) ($addOff['if'] ?? '')), '둘 중 하나만 보임');
    $why = g7b_ts_node($l, 'gbuilder-admin-link-already')[0] ?? [];
    T::same(['$t:g7-builder.admin.links.already_linked', $addOff['if'] ?? null, 'status'], [$why['text'] ?? null, $why['if'] ?? 'x', $why['props']['role'] ?? null], '이유는 글자로도 보임(손가락 화면), 바뀌면 읽힘');
    foreach (['ko', 'en'] as $lang) {
        $words = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/lang/'.$lang.'.json'), true);
        T::true(is_string($words['admin']['links']['already_linked'] ?? null) && $words['admin']['links']['already_linked'] !== '', $lang.' 문구 already_linked');
    }
    $un = g7b_ts_node($l, 'gbuilder-admin-link-unlink-{{lp.id}}')[0] ?? [];
    T::same(['DELETE', AdminLayoutGenerator::LINKS_BASE.'/{{lp.id}}', '{{lp.can_update === true}}'], [$un['actions'][0]['params']['method'] ?? null, $un['actions'][0]['target'] ?? null, $un['if'] ?? null], '해제 = DELETE, 고칠 수 있을 때');
    $off = g7b_ts_node($l, 'gbuilder-admin-link-unlink-off-{{lp.id}}')[0] ?? [];
    T::same(['{{lp.can_update !== true}}', '$t:g7-builder.admin.links.unlink_forbidden'], [$off['if'] ?? null, $off['props']['title'] ?? null], '못 고치면 흐림 + 이유');
    T::same('pageLinks', $call['onSuccess'][0]['actions'][2]['params']['dataSourceId'] ?? null, '성공 → 연결 목록 다시');
    $err = $call['onError'][0]['actions'] ?? [];
    T::same(['', 'pageLinks'], [$err[0]['params']['gbLinkPage'] ?? null, $err[2]['params']['dataSourceId'] ?? null], '거부 → 고른 페이지 비움 + 연결 목록 다시');
    $reset = (string) json_encode(g7b_ts_node($l, 'gbuilder-admin-box-edit-{{b.key}}')[0]['actions'] ?? [], JSON_UNESCAPED_UNICODE);
    T::true(str_contains($reset, '"gbLinkPage":""') && str_contains($reset, '"gbLinkWhere":"end"'), '템플릿 바꾸면 고른 페이지·자리 비움');
    T::true(str_contains($reset, '"renameKey":null,"renameLabel":""'), 'and the open "change display name" box closes (it would rename the template left behind)');
    T::true(str_contains(AdminLayoutGenerator::LINKS_BASE, '{{'.AdminLayoutGenerator::KEY.'}}'), '템플릿 키는 모양 확인한 주소 키');
});

T::case('목록 — 상자 「연결된 페이지」 줄, 지워진 템플릿 코드 안내', function (): void {
    $l = g7b_ts_layout();
    $slot = g7b_ts_node($l, 'gbuilder-admin-box-links-{{b.key}}')[0] ?? [];
    T::same(['$t:g7-builder.admin.links.box_home', '$t:g7-builder.admin.links.box_none'], [$slot['children'][0]['text'] ?? null, $slot['children'][1]['text'] ?? null], '홈 / 없음');
    T::true(str_contains((string) ($slot['children'][3]['text'] ?? ''), 'links.more|count='), '여러 개면 「외 N개」');
    $notice = g7b_ts_node($l, 'gbuilder-admin-orphan-codes')[0] ?? [];
    T::true(str_starts_with((string) ($notice['text'] ?? ''), '$t:g7-builder.admin.links.orphans|count='), '지워진 템플릿 코드가 남은 페이지 N개');
});

T::case('템플릿 삭제 — 「코드도 지움 / 템플릿만 지움」, 못 지운 페이지 이름 안내', function (): void {
    $m = array_values(array_filter(g7b_ts_layout()['modals'] ?? [], static fn (array $x): bool => ($x['id'] ?? '') === AdminLayoutGenerator::BUNDLE_DELETE_MODAL))[0] ?? [];
    $codes = g7b_ts_node($m, AdminLayoutGenerator::BUNDLE_DELETE_MODAL.'-confirm-codes')[0] ?? [];
    $only = g7b_ts_node($m, AdminLayoutGenerator::BUNDLE_DELETE_MODAL.'-confirm')[0] ?? [];
    T::same(['$t:g7-builder.admin.modal.delete_with_codes', '$t:g7-builder.admin.modal.delete_only'], [$codes['text'] ?? null, $only['text'] ?? null], '두 갈래');
    T::true(str_ends_with((string) ($codes['actions'][0]['target'] ?? ''), '?codes=1') && ! str_contains((string) ($only['actions'][0]['target'] ?? ''), 'codes'), '코드도 지움 = ?codes=1');
    $warn = array_values(array_filter($codes['actions'][0]['onSuccess'][0]['actions'] ?? [], static fn (array $a): bool => ($a['params']['type'] ?? '') === 'warning'))[0] ?? [];
    T::same('{{(result.data?.codes_left?.length ?? 0) > 0}}', $warn['if'] ?? null, '못 지운 페이지가 있을 때만');
    T::true(str_contains((string) ($warn['params']['message'] ?? ''), 'codes_left|names='), '이름 안내');
    $ifs = array_map(static fn (array $a): string => (string) ($a['if'] ?? ''), $codes['actions'][0]['onSuccess'][0]['actions'] ?? []);
    T::true(in_array('{{result.data?.codes_module_missing === true}}', $ifs, true) && in_array('{{result.data?.codes_truncated === true}}', $ifs, true), '모듈 없음·상한 넘음 경고');
    // the order itself is run for real in tests/Feature (template delete before unlink)
});

T::case('연결 칸 — 페이지가 상한을 넘으면 안내', function (): void {
    $json = (string) json_encode(g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-links')[0] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::true(str_contains($json, '$t:g7-builder.admin.links.truncated') && str_contains($json, 'pageLinks?.data?.truncated === true'), '상한 안내');
});
