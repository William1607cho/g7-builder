<?php

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Support\LayoutSketch;

/*
 * Admin side of the call-to-action band and the number highlights: add-block tiles, the colour field that always
 * has a value, the whole-number item field, field notes, layout sketch shapes and the ko/en words.
 */

T::case('새 블록 — 블록 추가 타일(CTA 띠는 배치, 숫자 강조는 글 묶음), 아이콘은 동봉 Solid', function (): void {
    T::same('flag', AdminLayoutGenerator::BLOCK_ICONS['cta'] ?? null, 'CTA 아이콘');
    T::same('chart-line', AdminLayoutGenerator::BLOCK_ICONS['stats'] ?? null, '숫자 강조 아이콘');
    T::true(in_array('cta', AdminLayoutGenerator::BLOCK_GROUPS['layout'], true), 'CTA 는 배치 묶음');
    T::true(in_array('stats', AdminLayoutGenerator::BLOCK_GROUPS['text'], true), '숫자 강조는 글 묶음');
    $icons = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/icons/icons.json'), true);
    foreach (['flag', 'chart-line'] as $n) {
        T::true(in_array($n, $icons['icons'] ?? [], true), $n.' 동봉 목록에 있음');
    }
    $layout = g7b_ts_layout();
    foreach (['cta', 'stats'] as $t) {
        T::same(1, count(g7b_ts_node($layout, 'gbuilder-admin-add-'.$t)), $t.' 타일 1개');
    }
});

T::case('새 블록 — FAQ 타일(글 묶음, circle-info)·문구·약식 그림(목록)', function (): void {
    T::same('circle-info', AdminLayoutGenerator::BLOCK_ICONS['faq'] ?? null, 'FAQ 아이콘');
    T::true(in_array('faq', AdminLayoutGenerator::BLOCK_GROUPS['text'], true), 'FAQ 는 글 묶음');
    T::same(1, count(g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-add-faq')), 'FAQ 타일 1개');
    $s = LayoutSketch::of(['sections' => [['columns' => [['width' => 1, 'blocks' => [['type' => 'faq']]]]]]]);
    T::same([LayoutSketch::KINDS['list']], array_column($s['cells'], 'k'), 'FAQ = 목록 모양');
    $root = dirname(__DIR__, 2);
    foreach (['ko', 'en'] as $lang) {
        $l = json_decode((string) file_get_contents($root."/resources/lang/{$lang}.json"), true)['admin'] ?? [];
        T::true(is_string($l['block_type']['faq'] ?? null), $lang.' 이름');
        foreach (['items', 'mode', 'open_first', 'style'] as $f) {
            T::true(is_string($l['field']['faq'][$f] ?? null), $lang.' field.faq.'.$f);
        }
        T::true(is_string($l['item']['faq']['q'] ?? null) && is_string($l['item']['faq']['a'] ?? null), $lang.' 항목 질문·답');
        T::same(['multi', 'single'], array_keys($l['option']['faq']['mode'] ?? []), $lang.' 펼침 선택지');
        T::same(['line', 'card'], array_keys($l['option']['faq']['style'] ?? []), $lang.' 모양 선택지');
        T::true(is_string($l['list_range_faq_items'] ?? null), $lang.' 범위 안내');
    }
});

T::case('새 블록 — SNS 타일(배치, users)·약식 그림(버튼)·항목 칸(링크·아이콘 올리기·고르기)', function (): void {
    T::same('users', AdminLayoutGenerator::BLOCK_ICONS['social'] ?? null, 'SNS 아이콘');
    T::true(in_array('social', AdminLayoutGenerator::BLOCK_GROUPS['layout'], true), 'SNS 는 배치 묶음');
    $s = LayoutSketch::of(['sections' => [['columns' => [['width' => 1, 'blocks' => [['type' => 'social']]]]]]]);
    T::same([LayoutSketch::KINDS['button']], array_column($s['cells'], 'k'), 'SNS = 버튼 모양');
    $layout = g7b_ts_layout();
    $href = g7b_ts_node($layout, 'gbuilder-admin-f-social-items-href-{{ii + 1}}');
    T::same(1, count($href), '링크 입력');
    $up = g7b_ts_node($layout, 'gbuilder-admin-f-social-items-image-{{ii + 1}}-upload');
    T::same(['FileInput', '.png,.webp,.jpg,.jpeg'], [$up[0]['name'] ?? null, $up[0]['props']['accept'] ?? null], '아이콘 올리기(PNG·WebP·JPG)');
    $call = $up[0]['actions'][0] ?? [];
    T::same(['change', 'apiCall', 'multipart/form-data', 'POST'], [$call['type'] ?? null, $call['handler'] ?? null, $call['params']['contentType'] ?? null, $call['params']['method'] ?? null], '고르면 바로 올림(파일을 지역 상태에 두지 않음)');
    T::same('{{$event.target.value}}', $call['params']['body']['icon'] ?? null, '본문은 고른 파일');
    T::same(['setState', 'refetchDataSource'], array_column($call['onSuccess'] ?? [], 'handler'), '성공하면 그 항목에 주소 넣고 목록 다시 읽기');
    T::true(str_contains((string) ($call['onSuccess'][0]['params']['sections'] ?? ''), 'response.data.url'), '항목 값 = 받은 주소');
    $pick = g7b_ts_node($layout, 'gbuilder-admin-f-social-items-image-{{ii + 1}}');
    T::same('Select', $pick[0]['name'] ?? null, '올린 아이콘에서 고르기');
    T::true(str_contains((string) ($pick[0]['props']['options'] ?? ''), 'gbuilderIcons'), '선택지 = 올린 아이콘 목록');
    T::same(1, count(g7b_ts_node($layout, 'gbuilder-admin-f-social-items-image-{{ii + 1}}-preview')), '고른 아이콘 미리보기');
});

T::case('새 블록 — 「올린 아이콘」 목록: 쓰임 3가지, 쓰이면 지우기 흐림 + 이유, 이력만이면 경고 확인 뒤 지우기', function (): void {
    $layout = g7b_ts_layout();
    $ds = array_values(array_filter($layout['data_sources'] ?? [], static fn (array $d): bool => ($d['id'] ?? '') === 'gbuilderIcons'));
    T::same(['/api/plugins/g7-builder/admin/icons', true], [$ds[0]['endpoint'] ?? null, $ds[0]['auth_required'] ?? null], '목록 데이터');
    $toggle = g7b_ts_node($layout, 'gbuilder-admin-icons-toggle');
    T::same(1, count($toggle), '머리 단추');
    $panel = g7b_ts_node($layout, 'gbuilder-admin-icons');
    T::same('{{_local.showIcons === true}}', $panel[0]['if'] ?? null, '펼쳤을 때만');
    $del = g7b_ts_node($layout, 'gbuilder-admin-icon-delete-{{ic.name}}');
    T::same("{{ic.usage === 'current'}}", $del[0]['props']['disabled'] ?? null, '쓰이는 아이콘은 지우기 흐림');
    foreach (['current', 'history', 'unused'] as $u) {
        T::same(1, count(g7b_ts_node($layout, 'gbuilder-admin-icon-usage-'.$u.'-{{ic.name}}')), '쓰임 표시 '.$u);
    }
    T::same(1, count(g7b_ts_node($layout, 'gbuilder-admin-icon-reason-{{ic.name}}')), '흐린 이유');
    $modal = array_values(array_filter($layout['modals'] ?? [], static fn (array $m): bool => ($m['id'] ?? '') === 'gbuilder_icon_delete_modal'));
    T::same(1, count($modal), '지우기 확인 창');
    T::true(str_contains(json_encode($modal[0], JSON_UNESCAPED_SLASHES), 'icon_delete_history_warn'), '이력에서만 쓰이면 경고 문구');
});

T::case('새 블록 — CTA 색 칸은 늘 값이 있음(「색 없음」 단추 없음), 다른 색 칸은 그대로', function (): void {
    $layout = g7b_ts_layout();
    T::same(1, count(g7b_ts_node($layout, 'gbuilder-admin-f-cta-bg')), 'CTA 색 입력');
    T::same(0, count(g7b_ts_node($layout, 'gbuilder-admin-f-cta-bg-none')), 'CTA 「색 없음」 없음');
    T::same(1, count(g7b_ts_node($layout, 'gbuilder-admin-f-hero-bg_color-none')), '히어로 「색 없음」 그대로');
    T::true(BlockRegistry::defaults()->get('cta')->fields()['bg']['required'] ?? false, '칸 선언 표식');
});

T::case('새 블록 — 숫자 항목 칸은 숫자 입력(0~999,999,999, 정수로 맞춤)', function (): void {
    $n = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-f-stats-items-value-{{ii + 1}}');
    T::same(1, count($n), '항목 숫자 입력 1개(반복 안)');
    $p = $n[0]['props'] ?? [];
    T::same(['number', 0, 999999999, 1], [$p['type'] ?? null, $p['min'] ?? null, $p['max'] ?? null, $p['step'] ?? null], '숫자 입력 범위');
    $expr = json_encode($n[0]['actions'] ?? []);
    T::true(str_contains($expr, 'Math.round') && str_contains($expr, '999999999'), '정수·상한으로 맞춤');
});

T::case('새 블록 — 칸 안내(CTA 색·숫자 움직임)는 그 블록에서만', function (): void {
    $layout = g7b_ts_layout();
    $cta = g7b_ts_node($layout, 'gbuilder-admin-note-cta-bg');
    T::same(1, count($cta), 'CTA 색 안내');
    T::same("{{blk.type === 'cta'}}", $cta[0]['if'] ?? null, 'CTA 블록에서만');
    T::same('$t:g7-builder.admin.cta_bg_note', $cta[0]['text'] ?? null, 'CTA 색 안내 문구 키');
    $st = g7b_ts_node($layout, 'gbuilder-admin-note-stats-animate');
    T::same("{{blk.type === 'stats'}}", $st[0]['if'] ?? null, '숫자 움직임 안내');
});

T::case('새 블록 — 약식 그림은 기존 모양에 대응(CTA=그림, 숫자 강조=카드)', function (): void {
    $s = LayoutSketch::of(['sections' => [['columns' => [['width' => 1, 'blocks' => [['type' => 'cta'], ['type' => 'stats']]]]]]]);
    T::same([LayoutSketch::KINDS['picture'], LayoutSketch::KINDS['cards']], array_column($s['cells'], 'k'), '대응');
    T::same(7, count(LayoutSketch::KINDS), '모양 수 그대로(6 + 빈칸)');
});

T::case('새 블록 — ko·en 문구(블록 이름·칸·항목·선택지·범위·안내)', function (): void {
    $root = dirname(__DIR__, 2);
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true)['admin'] ?? [];
    $en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true)['admin'] ?? [];
    T::same(['CTA 띠', '숫자 강조'], [$ko['block_type']['cta'] ?? null, $ko['block_type']['stats'] ?? null], 'ko 이름');
    foreach ([$ko, $en] as $i => $l) {
        $tag = $i === 0 ? 'ko ' : 'en ';
        foreach (['bg', 'title', 'body', 'buttons', 'align', 'inner', 'padding'] as $f) {
            T::true(is_string($l['field']['cta'][$f] ?? null), $tag.'field.cta.'.$f);
        }
        foreach (['items', 'cols', 'cols_mobile', 'style', 'animate'] as $f) {
            T::true(is_string($l['field']['stats'][$f] ?? null), $tag.'field.stats.'.$f);
        }
        foreach (['value', 'prefix', 'suffix', 'label', 'icon'] as $f) {
            T::true(is_string($l['item']['stats'][$f] ?? null), $tag.'item.stats.'.$f);
        }
        foreach (['label', 'href', 'new_tab', 'style', 'size', 'icon', 'icon_pos'] as $f) {
            T::true(is_string($l['item']['cta'][$f] ?? null), $tag.'item.cta.'.$f);
        }
        T::same(['content', 'outer', 'full'], array_keys($l['option']['cta']['inner'] ?? []), $tag.'안쪽 폭 선택지');
        foreach (['list_range_cta_buttons', 'list_range_stats_items', 'cta_bg_note', 'stats_animate_note'] as $k) {
            T::true(is_string($l[$k] ?? null) && $l[$k] !== '', $tag.$k);
        }
    }
});
