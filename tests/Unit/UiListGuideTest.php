<?php

/*
 * Admin screen touch-ups before the 0.8.0 release: the linked page address is a real link (new tab, site path from
 * the slug only), a short text guide under the template boxes (always open), and the section "Vertical padding" label.
 * Screen data and stored layouts do not change.
 */

T::case('연결된 페이지 주소 — 새 창 링크, 슬러그로 만든 사이트 경로만', function (): void {
    $l = g7b_ts_layout();
    $a = g7b_ts_node($l, 'gbuilder-admin-link-open-{{lp.id}}')[0] ?? [];
    T::same('A', $a['name'] ?? null, '링크 노드');
    T::same("{{'/page/' + encodeURIComponent(String(lp.slug ?? ''))}}", $a['props']['href'] ?? null, '주소 = /page/ + 인코딩한 슬러그');
    T::same(['_blank', 'noopener noreferrer'], [$a['props']['target'] ?? null, $a['props']['rel'] ?? null], '새 창·opener 끊음');
    T::same("{{'/page/' + lp.slug}}", $a['text'] ?? null, '보이는 글자는 그대로');
    T::true(str_contains((string) ($a['props']['className'] ?? ''), 'gbuilder:underline') && str_contains((string) ($a['props']['className'] ?? ''), 'gbuilder:dark:text-blue-300'), '링크 꼴(밑줄·어두움 색)');
    $row = g7b_ts_node($l, 'gbuilder-admin-link-row-{{lp.id}}')[0] ?? [];
    T::same('lp', $row['iteration']['item_var'] ?? null, '연결된 페이지마다 한 줄(없으면 줄도 링크도 없음)');
});

T::case('목록 설명서 — 상자 목록·템플릿 추가 뒤 맨 끝, 늘 펼침, 글만 7줄(0.9.0 세 폭 줄 추가)', function (): void {
    $l = g7b_ts_layout();
    $list = g7b_ts_node($l, 'gbuilder-admin-list')[0] ?? [];
    $kids = $list['children'] ?? [];
    $last = end($kids) ?: [];
    T::same('gbuilder-admin-guide', $last['props']['data-testid'] ?? null, '목록 화면 마지막(푸터 바로 위)');
    T::true(! isset($last['if']), '접지 않음(조건 없음)');
    $ol = $last['children'][1] ?? [];
    T::same('Ol', $ol['name'] ?? null, '번호 목록');
    T::true(str_contains((string) ($ol['props']['className'] ?? ''), 'gbuilder:break-keep'), '한글은 낱말 단위로 줄바꿈(375폭)');
    T::same(array_map(static fn (int $n): string => '$t:g7-builder.admin.guide.item'.$n, range(1, 7)), array_column($ol['children'] ?? [], 'text'), '7줄');
    $json = (string) json_encode($last, JSON_UNESCAPED_UNICODE);
    T::true(! str_contains($json, '"Img"') && ! str_contains($json, '"Svg"'), '그림 없음');
});

T::case('배너 배경 칸 — 배경 종류에 맞는 칸만 보임(빌더 색 → 배경색, 이미지 → 주소), 덮개는 설정 표 안에서 이미지일 때만 쓰임, 저장 칸 선언은 그대로', function (): void {
    $l = g7b_ts_layout();
    // + only while the block card is open
    $want = [
        'gbuilder-admin-f-hero-bg_color' => g7b_open_if("{{blk.type === 'hero' && (blk.props?.background ?? 'none') === 'color'}}"),
        'gbuilder-admin-f-hero-bg_image' => g7b_open_if("{{blk.type === 'hero' && (blk.props?.background ?? 'none') === 'image'}}"),
    ];
    $json = (string) json_encode($l, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    foreach ($want as $testid => $if) {
        T::true(str_contains($json, json_encode($if, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) && str_contains($json, '"'.$testid.'"'), $testid.' 조건');
    }
    $overlay = g7b_ts_node($l, 'gbuilder-admin-f-hero-overlay');
    T::same([1, "{{!((blk.props?.background ?? 'none') === 'image')}}", null], [count($overlay), $overlay[0]['props']['disabled'] ?? null, $overlay[0]['if'] ?? null], '덮개: 이미지 배경이 아니면 흐림(숨기지 않음)');
    $fields = (new Plugins\G7\Builder\Schema\Blocks\HeroBlock())->fields();
    T::same(['image', ''], [$fields['bg_image']['kind'], $fields['bg_image']['default']], '주소 칸 종류·기본값 그대로');
    T::same(['none', 'color', 'image'], $fields['background']['values'], '배경 종류 그대로');
});

T::case('설명서·맨 위 안내·여백 문구 — 한국어·영어', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['ko', 'en'] as $lang) {
        $j = json_decode((string) file_get_contents($root.'/resources/lang/'.$lang.'.json'), true);
        foreach (['title', 'item1', 'item2', 'item3', 'item4', 'item5', 'item6', 'item7'] as $k) {
            T::true(is_string($j['admin']['guide'][$k] ?? null) && $j['admin']['guide'][$k] !== '', $lang.' guide.'.$k);
        }
        T::true(str_contains($j['admin']['guide']['item2'], '[빌더페이지내용:'), $lang.' 본문 코드 꼴');
    }
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true);
    $en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true);
    T::same('상하 여백', $ko['admin']['field']['section']['padding'] ?? null, '섹션 여백 라벨(한국어)');
    T::same('Vertical padding', $en['admin']['field']['section']['padding'] ?? null, '섹션 여백 라벨(영어)');
    T::true(str_contains($ko['admin']['guide']['item6'], '저장하지 않은 내용') && str_contains($ko['admin']['mode_locked'], '저장하지 않은 내용'), '설명서 6번 = 흐릴 때 보이는 줄과 같은 말');
    T::true(str_contains($ko['admin']['guide']['item6'], $ko['admin']['discard']) && str_contains($ko['admin']['guide']['item6'], $ko['admin']['builder_home']), '단추 이름 그대로');
    T::true(str_contains($ko['admin']['description'], $ko['admin']['mode_draft'] ?? '초안 편집') && ! str_contains($ko['admin']['description'], '초안을 저장해 미리보기로 확인하고 발행하세요'), '맨 위 안내 새 문구');
});
