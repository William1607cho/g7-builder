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

T::case('새 블록 — SNS 타일(배치, users)·약식 그림(버튼)·블록 칸(표시 방식·새 창)', function (): void {
    T::same('users', AdminLayoutGenerator::BLOCK_ICONS['social'] ?? null, 'SNS 아이콘');
    T::true(in_array('social', AdminLayoutGenerator::BLOCK_GROUPS['layout'], true), 'SNS 는 배치 묶음');
    $s = LayoutSketch::of(['sections' => [['columns' => [['width' => 1, 'blocks' => [['type' => 'social']]]]]]]);
    T::same([LayoutSketch::KINDS['button']], array_column($s['cells'], 'k'), 'SNS = 버튼 모양');
    $layout = g7b_ts_layout();
    $display = g7b_ts_node($layout, 'gbuilder-admin-f-social-display');
    T::same(['Select', ['icon', 'icon_label']], [$display[0]['name'] ?? null, array_column($display[0]['props']['options'] ?? [], 'value')], '표시 방식 선택(아이콘만·아이콘+이름)');
});

T::case('새 블록 — SNS 세부 설정 5개: 보이지 않는 표 두 줄(윗줄 칸 이름, 아랫줄 드롭다운), 넓으면 5칸 · 좁으면 3칸 + 2칸', function (): void {
    $layout = g7b_ts_layout();
    $names = ['display', 'new_tab', 'size', 'shape', 'align'];
    $wrap = g7b_ts_node($layout, 'gbuilder-admin-set-social');
    T::same(1, count($wrap), '설정 묶음 1개');
    T::same(g7b_open_if("{{blk.type === 'social'}}"), $wrap[0]['if'] ?? null, 'SNS 블록에서만');
    T::true(str_contains((string) ($wrap[0]['props']['className'] ?? ''), 'gbuilder:@container'), '폭 기준은 묶음 자체(화면 폭이 아님 — 옆 메뉴에 따라 칸 폭이 달라진다)');
    $grid = $wrap[0]['children'][0] ?? [];
    $gc = (string) ($grid['props']['className'] ?? '');
    T::true(str_contains($gc, 'gbuilder:grid ') && str_contains($gc, 'gbuilder:grid-cols-[repeat(3,minmax(auto,16rem))]') && str_contains($gc, 'gbuilder:@[800px]:grid-cols-[repeat(5,minmax(auto,16rem))] '), '좁으면 3열, 묶음 폭 800px 부터 5열(열 폭은 내용에 맞춤 — 긴 값 하나 때문에 줄이 바뀌지 않게, 16rem 까지)');
    T::same(1, count($wrap[0]['children']), '묶음 안은 격자 하나');
    $kids = $grid['children'] ?? [];
    foreach ($kids as $k) {
        T::same(false, isset($k['children']), '격자의 자식은 모두 잎(깊이 상한)');
    }
    T::same(['Label', 'Select', 'Label', 'Select', 'Label', 'Select', 'Label', 'Select', 'Label', 'Select', 'Span'], array_column($kids, 'name'), '칸 이름 → 드롭다운 순서로 다섯 쌍(키보드는 왼쪽 → 오른쪽), 숨은 설명은 맨 끝(쌍의 자리 1~10 을 밀지 않게)');
    $pairs = array_slice($kids, 0, 10);
    // lines are set from the grid by child place — the dropdown's own classes do not reach its outer box
    $gt = array_flip(explode(' ', $gc));
    foreach ([
        'gbuilder:[&>:nth-child(odd)]:order-1', 'gbuilder:[&>:nth-child(even)]:order-2',
        'gbuilder:[&>:nth-child(n+7):nth-child(odd)]:order-3', 'gbuilder:[&>:nth-child(n+7):nth-child(even)]:order-4',
        'gbuilder:@[800px]:[&>:nth-child(n+7):nth-child(odd):nth-child(n)]:order-1', 'gbuilder:@[800px]:[&>:nth-child(n+7):nth-child(even):nth-child(n)]:order-2',
        // the second narrow table's first dropdown starts its own line (not the empty third column beside the two names)
        'gbuilder:[&>:nth-child(8)]:col-start-1', 'gbuilder:@[800px]:[&>:nth-child(8):nth-child(n)]:col-start-auto',
    ] as $rule) {
        T::true(isset($gt[$rule]), '줄 자리 규칙 '.$rule);
    }
    // the build has its whitespace taken out — compared without whitespace
    $css = (string) preg_replace('/\s+/', '', (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css'));
    T::same([1, 1, 1], [substr_count($css, '>:nth-child(n+7):nth-child(odd){'), substr_count($css, ':nth-child(n+7):nth-child(even):nth-child(n){'), min(1, substr_count($css, 'grid-template-columns:repeat(3,minmax(auto,16rem))'))], '줄 자리 규칙이 빌드된 CSS 에 있음(3열 규칙은 3칸 표의 넓은 폭에도 있어 한 번 이상)');
    T::true(str_contains($css, '>:nth-child(8){') && str_contains($css, '>:nth-child(8):nth-child(n){') && str_contains($css, 'grid-column-start:auto'), '둘째 묶음 줄 시작 규칙(좁음 고정·넓음 풀림)이 CSS 에 있음');
    T::true(str_contains($css, '@container(width>=800px){grid-template-columns:repeat(5,minmax(auto,16rem))'), '묶음 폭 800px 부터 5열 규칙이 CSS 에 있음');
    T::true(str_contains($css, '.gbuilder\\:sr-only{') && str_contains($css, '.gbuilder\\:h-11{') && str_contains($css, '.gbuilder\\:\\@container{'), '숨은 설명·단추 높이·컨테이너 클래스가 CSS 에 있음');
    foreach ($names as $i => $n) {
        $label = $pairs[2 * $i];
        $select = $pairs[2 * $i + 1];
        T::same(['$t:g7-builder.admin.field.social.'.$n, 'gbuilder-admin-f-social-'.$n], [$label['text'] ?? null, $select['props']['data-testid'] ?? null], $n.' 칸 이름·드롭다운');
        $id = "{{'gb-set-social-{$n}-' + ci + '-' + bi}}";
        // the mail hint is read as part of the name too (name, hint, value): the dropdown's description sits on a box without focus
        $named = $n === 'new_tab' ? "{{'gb-set-social-new_tab-' + ci + '-' + bi + ' gb-set-social-new_tab-desc-' + ci + '-' + bi}}" : $id;
        T::same([$id, $named], [$label['props']['id'] ?? null, $select['props']['aria-labelledby'] ?? null], $n.' 드롭다운 이름 = 칸 이름(label 연결)');
        T::same(0, preg_match('/(^|[ :])order-\d/', (string) ($label['props']['className'] ?? '').' '.(string) ($select['props']['className'] ?? '')), $n.' 부품 자신에는 줄 자리 클래스 없음');
        T::same(0, count(g7b_ts_node($layout, 'gbuilder-admin-f-social-'.$n)) - 1, $n.' 드롭다운은 하나(옛 세로 칸 없음)');
    }
    T::same(0, count(g7b_ts_find($wrap, 'name', 'Toggle')), '스위치 없음');
    $tab = g7b_ts_node($layout, 'gbuilder-admin-f-social-new_tab')[0] ?? [];
    T::same([['on', 'off'], "{{blk.props?.new_tab === false ? 'off' : 'on'}}"], [array_column($tab['props']['options'] ?? [], 'value'), $tab['props']['value'] ?? null], '「링크 열기」 드롭다운: 새 창 / 같은 창(값이 없으면 새 창)');
    T::true(str_contains(json_encode($tab['actions'] ?? []), "new_tab: \$event.target.value !== 'off'"), '저장 값은 그대로 참·거짓');
    T::same(true, BlockRegistry::defaults()->get('social')->fields()['new_tab']['default'], '기본값 새 창 그대로');
    // a long choice wraps inside its dropdown instead of being cut with "…" (the admin dropdown cuts its value by default)
    foreach ($pairs as $k => $node) {
        if ($k % 2 === 1) {
            $c = ' '.(string) ($node['props']['className'] ?? '').' ';
            T::true(str_contains($c, ' gbuilder:[&>span]:whitespace-normal ') && str_contains($c, ' gbuilder:[&>span]:text-clip '), ($node['props']['data-testid'] ?? '').' 값이 길면 줄을 바꿈(말줄임 없음)');
        }
    }
    // ($css has no whitespace)
    T::true(preg_match('/\.gbuilder\\\\:\\\\\[\\\\&\\\\>span\\\\\]\\\\:whitespace-normal\{&>span\{white-space:normal/', $css) === 1
        && preg_match('/\.gbuilder\\\\:\\\\\[\\\\&\\\\>span\\\\\]\\\\:text-clip\{&>span\{text-overflow:clip/', $css) === 1, '줄 바꿈 규칙이 빌드된 CSS 에 있음(값 span 선택자까지)');
    T::same('bool', BlockRegistry::defaults()->get('social')->fields()['new_tab']['kind'], '저장 형식 그대로');
    // the mail note moved from a line of its own to the name's hover text and the dropdown's description
    T::same(0, count(g7b_ts_node($layout, 'gbuilder-admin-note-social-new_tab')), '메일 링크 안내 줄 없음');
    $tabLabel = $pairs[2];
    $desc = g7b_ts_node($layout, 'gbuilder-admin-f-social-new_tab-desc')[0] ?? [];
    $descId = "{{'gb-set-social-new_tab-desc-' + ci + '-' + bi}}";
    T::same(['$t:g7-builder.admin.social_new_tab_note', '$t:g7-builder.admin.social_new_tab_note', $descId, $descId], [$tabLabel['props']['title'] ?? null, $desc['text'] ?? null, $desc['props']['id'] ?? null, $tab['props']['aria-describedby'] ?? null], '안내는 칸 이름의 title 과 드롭다운 설명으로');
    T::true(str_contains((string) ($desc['props']['className'] ?? ''), 'gbuilder:sr-only'), '설명 글자는 화면에 보이지 않음');
    // the choice itself says that mail links stay in the same window — visible without a mouse (touch, keyboard)
    foreach (['ko' => ['링크 열기', '새 창(메일은 같은 창)', '같은 창'], 'en' => ['Open links in', 'New window (mail: same window)', 'Same window']] as $lang => [$name, $on, $off]) {
        $l = json_decode((string) file_get_contents(dirname(__DIR__, 2)."/resources/lang/{$lang}.json"), true)['admin'] ?? [];
        T::same([$name, ['on' => $on, 'off' => $off]], [$l['field']['social']['new_tab'] ?? null, $l['option']['social']['new_tab'] ?? null], $lang.' 「링크 열기」 문구');
    }
    // other blocks keep their one-field-per-line form
    $faq = g7b_ts_node($layout, 'gbuilder-admin-f-faq-mode');
    T::same(1, count($faq), '다른 블록의 칸은 그대로');
    // a block with only one such field keeps it on a line of its own
    T::same(0, count(g7b_ts_node($layout, 'gbuilder-admin-set-recent')) + count(g7b_ts_node($layout, 'gbuilder-admin-set-ticker')) + count(g7b_ts_node($layout, 'gbuilder-admin-set-gallery')) + count(g7b_ts_node($layout, 'gbuilder-admin-set-webzine')), '칸이 개수 하나뿐인 게시판 블록에는 설정 묶음 없음');
});

T::case('새 블록 — SNS 「항목 추가」 단추: 두 줄 높이(44px)·글자 18px, 다른 목록의 단추는 그대로', function (): void {
    $layout = g7b_ts_layout();
    $c = ' '.(string) (g7b_ts_node($layout, 'gbuilder-admin-f-social-items-add')[0]['props']['className'] ?? '').' ';
    T::true(str_contains($c, ' gbuilder:h-11 ') && str_contains($c, ' gbuilder:text-lg '), '높이 44px(22px 의 2배)·글자 18px(12px 의 1.5배)');
    T::same(false, str_contains($c, ' gbuilder:text-xs ') || str_contains($c, ' gbuilder:py-0.5 '), '작은 단추 크기 클래스와 섞이지 않음');
    T::true(str_contains($c, ' gbuilder:disabled:opacity-40 ') && str_contains($c, ' gbuilder:justify-center '), '흐림·가운데 글자');
    $other = ' '.(string) (g7b_ts_node($layout, 'gbuilder-admin-f-faq-items-add')[0]['props']['className'] ?? '').' ';
    T::true(str_contains($other, ' gbuilder:text-xs ') && ! str_contains($other, ' gbuilder:h-11 '), '다른 목록의 「항목 추가」는 그대로');
});

T::case('새 블록 — SNS 항목 한 줄: 아이콘 칸 + 이름·링크 두 줄 + 위·아래·삭제, 없앤 칸(고르기·기본 아이콘·항목별 새 창)', function (): void {
    $layout = g7b_ts_layout();
    $id = 'gbuilder-admin-f-social-items';
    $row = g7b_ts_node($layout, $id.'-item-{{ii + 1}}');
    T::same(1, count($row), '항목 줄');
    T::true(str_contains((string) ($row[0]['props']['className'] ?? ''), 'gbuilder:grid '), '항목 줄은 격자(감싸개를 더 두지 않음)');
    foreach ($row[0]['children'] ?? [] as $leaf) {
        T::same(false, isset($leaf['children']), '항목 줄의 자식은 모두 잎: '.($leaf['props']['data-testid'] ?? $leaf['name']));
    }
    $name = g7b_ts_node($row, $id.'-label-{{ii + 1}}');
    T::same(['Input', 40, '$t:g7-builder.admin.social_name_ph', '$t:g7-builder.admin.social_name_ph'], [$name[0]['name'] ?? null, $name[0]['props']['maxLength'] ?? null, $name[0]['props']['placeholder'] ?? null, $name[0]['props']['aria-label'] ?? null], '이름 입력(40자, 안내는 칸 안 자리표시)');
    $href = g7b_ts_node($row, $id.'-href-{{ii + 1}}');
    T::same(['Input', '$t:g7-builder.admin.social_link_ph', '$t:g7-builder.admin.social_link_label'], [$href[0]['name'] ?? null, $href[0]['props']['placeholder'] ?? null, $href[0]['props']['aria-label'] ?? null], '링크 입력(안내는 칸 안 자리표시)');
    T::same(0, count(array_filter($row[0]['children'], static fn (array $n): bool => str_starts_with((string) ($n['text'] ?? ''), '$t:g7-builder.admin.item.social.'))), '칸 이름 글자는 줄에 없음');
    foreach (['-image-{{ii + 1}}', '-icon-{{ii + 1}}', '-new_tab-{{ii + 1}}'] as $gone) {
        T::same(0, count(g7b_ts_node($layout, $id.$gone)), '없앤 칸 '.$gone);
    }
    T::same(0, count(g7b_ts_find($row, 'name', 'Select')) + count(g7b_ts_find($row, 'name', 'Toggle')) + count(g7b_ts_find($row, 'name', 'FileInput')), '줄에 선택 상자·스위치·옛 파일 부품 없음');
    T::same(false, in_array('FileInput', AdminLayoutGenerator::ALLOWED_COMPONENTS['basic'], true), '옛 파일 부품은 허용 목록에서도 뺌');
    // other lists keep the row they had
    $faq = g7b_ts_node($layout, 'gbuilder-admin-f-faq-items-item-{{ii + 1}}');
    T::true(str_contains((string) ($faq[0]['props']['className'] ?? ''), 'gbuilder:flex '), '다른 목록의 항목 줄은 그대로');
});

T::case('새 블록 — SNS 아이콘 칸: 누르면 파일 고르기(PNG·WebP·JPG) → 바로 올림, 진행 표시·한 줄 오류, 바꾸기·지우기', function (): void {
    $layout = g7b_ts_layout();
    $id = 'gbuilder-admin-f-social-items-image-{{ii + 1}}';
    $key = "(blk.id + ':' + ii)";
    $busyNow = '(_local.gbIconBusy ?? null) !== null';
    $up = g7b_ts_node($layout, $id.'-upload-{{ci + 1}}-{{bi + 1}}');
    T::same(1, count($up), '파일 입력 1개(시험 id 에 열·블록 자리 — 한 화면에 SNS 블록이 둘이어도 겹치지 않음)');
    $p = $up[0]['props'] ?? [];
    T::same(['Input', 'file', '.png,.webp,.jpg,.jpeg', '$t:g7-builder.admin.icon_upload_hint'], [$up[0]['name'] ?? null, $p['type'] ?? null, $p['accept'] ?? null, $p['title'] ?? null], '칸 = 파일 입력(형식·크기 안내는 title)');
    T::same("{{String(it.image ?? '') === '' ? '\$t:g7-builder.admin.icon_upload' : '\$t:g7-builder.admin.icon_replace'}}", $p['aria-label'] ?? null, '이름: 비었으면 「아이콘 올리기」, 있으면 「아이콘 바꾸기」');
    T::true(str_contains((string) ($p['className'] ?? ''), 'gbuilder:opacity-0') && str_contains((string) $p['className'], 'gbuilder:size-14') && str_contains((string) $p['className'], 'gbuilder:peer/up'), '56px 칸 전체가 눌리는 투명 입력');
    T::same("{{!({$busyNow})}}", $up[0]['if'] ?? null, '올리는 동안에는 모든 칸의 입력을 뺐다가 다시 그림(한 번에 하나, 같은 파일을 다시 골라도 올라가게)');
    $seq = $up[0]['actions'][0] ?? [];
    T::same(['change', 'sequence', '{{($event.target.files ?? []).length > 0}}'], [$seq['type'] ?? null, $seq['handler'] ?? null, $seq['if'] ?? null], '파일을 골랐을 때만');
    [$busy, $start, $call] = $seq['actions'] ?? [[], [], []];
    T::same(['setState', "{{{$key}}}", true], [$busy['handler'] ?? null, $busy['params']['gbIconBusy'] ?? null, array_key_exists('gbIconErr', $busy['params'] ?? []) && $busy['params']['gbIconErr'] === null], '먼저 진행 표시를 켜고 앞 오류를 지움');
    T::same(['handler' => 'g7-builder.uploadStart', 'params' => ['kind' => 'Icon', 'file' => '{{$event.target.files[0]}}']], $start, 'then the picked file is noted');
    T::same(['apiCall', '/api/plugins/g7-builder/admin/icons', 'multipart/form-data', 'POST', '{{$event.target.files[0]}}'], [$call['handler'] ?? null, $call['target'] ?? null, $call['params']['contentType'] ?? null, $call['params']['method'] ?? null, $call['params']['body']['icon'] ?? null], '고른 파일을 바로 올림(파일을 지역 상태에 두지 않음, 올리는 길은 그대로)');
    T::same(['g7-builder.setIcon', 'g7-builder.uploadDone', 'refetchDataSource', 'g7-builder.reveal'], array_column($call['onSuccess'] ?? [], 'handler'), '성공: 그 항목에 주소 넣기 → 진행 표시 끔 → 목록 다시 읽기 → 칸으로 초점');
    $focus = ['testid' => "{{'gbuilder-admin-f-social-items-image-' + (ii + 1) + '-upload-' + (ci + 1) + '-' + (bi + 1)}}", 'focus' => true, 'idle' => true];
    T::same([$focus, $focus], [$call['onSuccess'][3]['params'] ?? null, $call['onError'][1]['params'] ?? null], '다시 그려진 칸으로 초점(다른 곳에 초점이 있으면 건드리지 않음)');
    $js = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/main.js');
    $dist = (string) file_get_contents(dirname(__DIR__, 2).'/dist/js/plugin.iife.js');
    T::true(str_contains($js, "params.idle === true && active && active !== document.body") && str_contains($dist, 'params.idle === true && active'), '초점 핸들러: 초점이 어디에도 없을 때만(원본·생성물)');
    $ok = $call['onSuccess'][0]['params'] ?? [];
    T::same(['{{blk.id}}', '{{ii}}', '{{response.data.url}}'], [$ok['block'] ?? null, $ok['at'] ?? null, $ok['url'] ?? null], '주소는 블록 id·항목 자리로 지금 편집 중인 값에 넣음');
    T::same(false, str_contains(json_encode($call['onSuccess'] ?? []), 'image: response.data.url'), '올리기 전 화면 상태로 구성 전체를 덮어쓰지 않음(올리는 사이의 편집을 되돌리지 않게)');
    T::same('{{$event.target.files[0]}}', $ok['file'] ?? null, 'the answer carries its picked file');
    T::same(['kind' => 'Icon', 'key' => "{{{$key}}}", 'file' => '{{$event.target.files[0]}}'], $call['onSuccess'][1]['params'] ?? null, 'the end of this upload: its own mark only');
    foreach ([$js, $dist] as $src) {
        T::true(str_contains($src, "registerHandler(ID + '.setIcon', setIcon") && str_contains($src, 'state.getLocal()') && str_contains($src, "b.id !== p.block || b.type !== 'social'") && str_contains($src, '!ICON_URL.test(p.url)'), '핸들러: 지금 상태에서 그 SNS 블록의 그 항목만, 올린 아이콘 주소 꼴만');
        T::same([3, 2, 1], [substr_count($src, 'state.setLocal('), substr_count($src, 'state.setLocal({ sections: next, dirty: true })'), substr_count($src, 'state.setLocal(next)')], 'handlers write in three places: icon and image (the layout and the unsaved mark), the end of an upload');
        T::true(str_contains($src, "if ((state.getLocal() || {})['gb' + p.kind + 'Busy'] !== p.key) {") && str_contains($src, "registerHandler(ID + '.uploadDone', uploadDone"), 'the end of an upload acts only while the mark is its own');
    }
    T::true(in_array('g7-builder.setIcon', AdminLayoutGenerator::ALLOWED_HANDLERS, true), '허용 핸들러 목록');
    T::true(in_array('g7-builder.uploadStart', AdminLayoutGenerator::ALLOWED_HANDLERS, true), 'the start handler is allowed');
    foreach ([$js, $dist] as $src) {
        T::true(str_contains($src, "registerHandler(ID + '.uploadStart', uploadStart") && str_contains($src, "if (!latest(p.kind, p.file)) {"), 'only the answer of the file picked last goes on (source and bundle)');
    }
    // another layout loaded while a file is on its way (mode, template, discard, restore, preset, publish): the upload mark
    // goes with it, and the handler writes only while the mark is still this item's
    foreach ([$js, $dist] as $src) {
        T::true(str_contains($src, "if (local.gbIconBusy !== p.block + ':' + at) {"), '핸들러: 이 항목의 올리기 표식이 남아 있을 때만 씀');
    }
    $resets = array_values(array_filter(g7b_ts_find($layout, 'handler', 'setState'), static fn (array $a): bool => is_array($a['params'] ?? null) && array_key_exists('sections', $a['params']) && $a['params']['sections'] === null));
    T::true(count($resets) >= 6, '구성을 다시 읽는 곳(모드·템플릿·버리기·되돌리기·프리셋·발행 등) '.count($resets).'곳');
    foreach ($resets as $r) {
        $prm = $r['params'];
        $marks = ['gbIconBusy' => null, 'gbIconErr' => null, 'gbImgBusy' => null, 'gbImgErr' => null];
        T::same($marks, array_intersect_key($prm, $marks), '구성을 다시 읽을 때 올리기 표식·오류 줄도 치움(아이콘·이미지)');
    }
    T::same(['g7-builder.uploadDone', 'g7-builder.reveal'], array_column($call['onError'] ?? [], 'handler'), '실패: 알림창이 아니라 줄 아래 오류');
    T::same(['kind' => 'Icon', 'key' => "{{{$key}}}", 'file' => '{{$event.target.files[0]}}', 'msg' => '{{error.message}}'], $call['onError'][0]['params'] ?? null, '오류 = 서버가 준 사유(형식·크기·픽셀 상한)');
    $err = g7b_ts_node($layout, $id.'-error');
    T::same(['P', "{{_local.gbIconErr?.at === {$key}}}", 'alert', '{{_local.gbIconErr?.msg}}'], [$err[0]['name'] ?? null, $err[0]['if'] ?? null, $err[0]['props']['role'] ?? null, $err[0]['text'] ?? null], '오류 한 줄(그 항목에만)');
    T::true(str_contains((string) ($err[0]['props']['className'] ?? ''), 'gbuilder:col-span-full'), '오류는 줄 아래 전체 폭');
    $prog = g7b_ts_node($layout, $id.'-busy');
    T::same(["{{_local.gbIconBusy === {$key}}}", 'status', '$t:g7-builder.admin.icon_uploading'], [$prog[0]['if'] ?? null, $prog[0]['props']['role'] ?? null, $prog[0]['text'] ?? null], '올리는 중 표시');
    $prev = g7b_ts_node($layout, $id.'-preview');
    T::same(['Img', "{{String(it.image ?? '') !== ''}}", '{{it.image}}', ''], [$prev[0]['name'] ?? null, $prev[0]['if'] ?? null, $prev[0]['props']['src'] ?? null, $prev[0]['props']['alt'] ?? null], '올린 뒤에는 칸 안에 그 아이콘');
    $plus = g7b_ts_node($layout, $id.'-frame');
    T::same(["{{String(it.image ?? '') === '' ? '＋' : ''}}", 'true'], [$plus[0]['text'] ?? null, $plus[0]['props']['aria-hidden'] ?? null], '비었으면 가운데 ＋(장식)');
    T::true(str_contains((string) ($plus[0]['props']['className'] ?? ''), 'gbuilder:peer-focus-visible/up:ring-2'), '키보드 초점 표시');
    $rep = g7b_ts_node($layout, $id.'-replace');
    T::same(["{{String(it.image ?? '') !== ''}}", '$t:g7-builder.admin.icon_replace_short', 'true'], [$rep[0]['if'] ?? null, $rep[0]['text'] ?? null, $rep[0]['props']['aria-hidden'] ?? null], '「바꾸기」 글자(칸을 누르는 것과 같은 동작이라 장식)');
    $clr = g7b_ts_node($layout, $id.'-clear');
    T::same(['Button', "{{String(it.image ?? '') !== ''}}", '$t:g7-builder.admin.icon_clear', '$t:g7-builder.admin.icon_clear_label'], [$clr[0]['name'] ?? null, $clr[0]['if'] ?? null, $clr[0]['text'] ?? null, $clr[0]['props']['aria-label'] ?? null], '「지우기」 단추');
    T::same('$t:g7-builder.admin.icon_clear_label', $clr[0]['props']['title'] ?? null, '파일이 남는다는 안내는 마우스 설명(title)에도');
    $steps = $clr[0]['actions'][0]['actions'] ?? [];
    T::same(['click', 'sequence', ['setState', 'g7-builder.reveal']], [$clr[0]['actions'][0]['type'] ?? null, $clr[0]['actions'][0]['handler'] ?? null, array_column($steps, 'handler')], '지우기: 항목 값 비움 → 칸으로 초점(단추가 사라지므로)');
    $set = $steps[0]['params'] ?? [];
    T::true(str_contains((string) ($set['sections'] ?? ''), "image: ''") && ($set['dirty'] ?? null) === true && array_key_exists('gbIconErr', $set) && $set['gbIconErr'] === null, '지우기는 항목의 연결만 푼다(남은 오류 줄도 치움)');
    T::same($focus, $steps[1]['params'] ?? null, '지운 뒤 초점은 그 칸');
    T::same(0, count(g7b_ts_find($clr, 'handler', 'apiCall')) + count(g7b_ts_find($clr, 'handler', 'openModal')), '지우기는 파일을 지우지 않음(서버 호출·확인 창 없음)');
    foreach ([$rep[0], $clr[0]] as $n) {
        $c = (string) ($n['props']['className'] ?? '');
        T::true(str_contains($c, 'gbuilder:opacity-0') && str_contains($c, 'gbuilder:peer-hover/up:opacity-100') && str_contains($c, 'gbuilder:peer-focus-visible/up:opacity-100'), '마우스를 올리거나 초점이 가면 보임');
    }
    $cc = (string) $clr[0]['props']['className'];
    T::true(str_contains($cc, 'gbuilder:focus-visible:opacity-100') && str_contains($cc, 'gbuilder:hover:opacity-100'), '지우기 단추는 자기에게 초점·마우스가 와도 보임');
    T::true(str_contains($cc, 'gbuilder:any-pointer-coarse:opacity-100') && str_contains($cc, 'gbuilder:h-6 '), '손가락을 쓸 수 있는 화면에서는 「지우기」가 늘 보임, 높이 24px');
    T::same(false, str_contains((string) $rep[0]['props']['className'], 'coarse'), '「바꾸기」 덮개는 터치 화면에서 늘 켜지지 않음(아이콘을 가리지 않게)');
});

T::case('새 블록 — SNS 항목 단추: 위·아래·삭제(쓸 수 없으면 흐림 + 이유), 항목 추가, 한 줄 도움말', function (): void {
    $layout = g7b_ts_layout();
    $id = 'gbuilder-admin-f-social-items';
    $list = '(blk.props?.items ?? [])';
    $want = [
        'up' => ['↑', '{{ii === 0}}', 'move_up', 'list_first'],
        'down' => ['↓', "{{ii >= {$list}.length - 1}}", 'move_down', 'list_last'],
        'remove' => ['$t:g7-builder.admin.remove', "{{{$list}.length <= 1}}", 'remove', 'list_min'],
    ];
    $busy = '(_local.gbIconBusy ?? null) !== null';
    $L = '$t:g7-builder.admin.';
    foreach ($want as $k => [$text, $off, $label, $why]) {
        $b = g7b_ts_node($layout, "{$id}-{$k}-{{ii + 1}}");
        $cond = substr($off, 2, -2);
        T::same(['Button', $text, "{{{$cond} || {$busy}}}"], [$b[0]['name'] ?? null, $b[0]['text'] ?? null, $b[0]['props']['disabled'] ?? null], $k.' 단추(아이콘을 올리는 동안에도 흐림 — 항목 자리가 바뀌지 않게)');
        T::same("{{{$busy} ? '{$L}list_busy' : ({$cond} ? '{$L}{$why}' : '{$L}{$label}')}}", $b[0]['props']['title'] ?? null, $k.' 흐릴 때 이유(title)');
        T::same("{{{$busy} ? '{$L}{$label}_off.list_busy' : ({$cond} ? '{$L}{$label}_off.{$why}' : '{$L}{$label}')}}", $b[0]['props']['aria-label'] ?? null, $k.' 이름에도 이유');
        T::true(str_contains((string) ($b[0]['props']['className'] ?? ''), 'gbuilder:disabled:opacity-40'), $k.' 흐림');
        $prm = $b[0]['actions'][0]['params'] ?? [];
        T::true(array_key_exists('gbIconErr', $prm) && $prm['gbIconErr'] === null, $k.' 항목이 움직이면 남은 오류 줄을 치움(자리로 묶여 있어 다른 항목 아래에 붙지 않게)');
    }
    $add = g7b_ts_node($layout, $id.'-add');
    T::same(['$t:g7-builder.admin.list_add', "{{{$list}.length >= 12 || {$busy}}}", "{{{$busy} ? '{$L}list_busy' : ({$list}.length >= 12 ? '{$L}list_max' : '')}}"], [$add[0]['text'] ?? null, $add[0]['props']['disabled'] ?? null, $add[0]['props']['title'] ?? null], '항목 추가(12개거나 올리는 중이면 흐림 + 이유)');
    T::true(array_key_exists('gbIconErr', $add[0]['actions'][0]['params'] ?? []), '항목 추가도 남은 오류 줄을 치움');
    T::same('$t:g7-builder.admin.social_link_label', g7b_ts_node($layout, $id.'-href-{{ii + 1}}')[0]['props']['aria-label'] ?? null, '링크 입력의 이름은 「링크(…)」');
    T::true(str_contains(json_encode($add[0]['actions'] ?? [], JSON_UNESCAPED_UNICODE), "{label: \\\"\\\", href: \\\"\\\", image: \\\"\\\"}"), '새 항목은 세 칸');
    foreach (['ko', 'en'] as $lang) {
        $l = json_decode((string) file_get_contents(dirname(__DIR__, 2)."/resources/lang/{$lang}.json"), true)['admin'] ?? [];
        T::same(false, str_contains((string) ($l['list_range_social_items'] ?? "\n"), "\n") || mb_strlen((string) $l['list_range_social_items']) > 90, $lang.' 도움말은 한 줄');
        foreach (['social_name_ph', 'social_link_ph', 'icon_upload', 'icon_replace', 'icon_replace_short', 'icon_clear', 'icon_clear_label', 'icon_uploading', 'icon_upload_hint', 'list_first', 'list_last', 'list_min', 'list_max', 'list_busy', 'social_link_label', 'social_new_tab_note'] as $k) {
            T::true(is_string($l[$k] ?? null) && $l[$k] !== '', $lang.' '.$k);
        }
        foreach (['move_up_off', 'move_down_off', 'remove_off'] as $k) {
            T::true(is_array($l[$k] ?? null) && is_string($l[$k]['list_busy'] ?? null) && count($l[$k]) === 2, $lang.' '.$k);
        }
        T::same(['items', 'display', 'new_tab', 'size', 'shape', 'align'], array_keys($l['field']['social'] ?? []), $lang.' 블록 칸 이름');
        T::same(['icon', 'icon_label'], array_keys($l['option']['social']['display'] ?? []), $lang.' 표시 방식 선택지');
        T::same(false, isset($l['item']['social']) || isset($l['uploaded_icon_pick']), $lang.' 없앤 문구(항목 칸 이름·고르기)');
        T::true(str_contains((string) $l['icon_upload_hint'], '256') && str_contains((string) $l['icon_upload_hint'], '512') && str_contains((string) $l['icon_upload_hint'], 'PNG'), $lang.' 형식·크기 안내');
    }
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
    T::same(g7b_open_if("{{blk.type === 'cta'}}"), $cta[0]['if'] ?? null, 'CTA 블록에서만');
    T::same('$t:g7-builder.admin.cta_bg_note', $cta[0]['text'] ?? null, 'CTA 색 안내 문구 키');
    $st = g7b_ts_node($layout, 'gbuilder-admin-note-stats-animate');
    T::same(g7b_open_if("{{blk.type === 'stats'}}"), $st[0]['if'] ?? null, '숫자 움직임 안내');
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
