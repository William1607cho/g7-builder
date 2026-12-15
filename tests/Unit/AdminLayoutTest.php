<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutChecks;
use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\SectionSettings;

/** 생성기 --check 와 같은 대조: 생성 결과 = 커밋된 파일, 구조 검사 통과 */
function g7b_admin_layout(): array
{
    return (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
}

T::case('관리자 화면 생성기 — 생성 결과가 커밋된 파일과 같다(--check)', function (): void {
    $root = dirname(__DIR__, 2);
    $encoded = AdminLayoutGenerator::encode(g7b_admin_layout());
    $file = $root.'/resources/layouts/admin/'.AdminLayoutGenerator::LAYOUT_NAME.'.json';

    T::true(is_file($file), '생성물 파일 있음');
    T::same(hash('sha256', $encoded), hash('sha256', (string) file_get_contents($file)), '생성 결과 sha256 = 커밋본');
});

T::case('관리자 화면 생성기 — 구조 검사(깊이·id·부품·핸들러·번역·접두·스타일)', function (): void {
    $root = dirname(__DIR__, 2);
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true);
    $en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true);
    $r = AdminLayoutChecks::run(g7b_admin_layout(), $ko, $en);

    T::same([], $r['problems'], '문제 0건');
    T::true($r['stats']['max_depth'] < 10, '깊이 10 미만');

    $bad = g7b_admin_layout();
    $bad['slots']['content'][0]['children'][] = ['type' => 'basic', 'name' => 'Iframe', 'props' => ['className' => 'p-2', 'style' => ['color' => 'red']], 'actions' => [['handler' => 'g7-other.x']], 'text' => '$t:g7-builder.admin.nope'];
    $problems = AdminLayoutChecks::run($bad, $ko, $en)['problems'];
    T::true(in_array('허용 밖 부품: basic/Iframe', $problems, true), '음성 시험 — 허용 밖 부품');
    T::true(in_array('접두 없는 클래스: p-2', $problems, true), '음성 시험 — 접두 없는 클래스');
    T::true(in_array('허용 밖 핸들러: g7-other.x', $problems, true), '음성 시험 — 허용 밖 핸들러');
    T::true(in_array('번역 키 없음(ko): admin.nope', $problems, true), '음성 시험 — 번역 키');
    T::true(in_array('style 속성: Iframe', $problems, true), '음성 시험 — style 속성');
});

T::case('관리자 화면 생성기 — 칸 선언에서 입력 부품을 만든다', function (): void {
    $json = json_encode(g7b_admin_layout(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $lists = 0;
    foreach (BlockRegistry::defaults()->names() as $type) {
        foreach (BlockRegistry::defaults()->get($type)->fields() as $name => $field) {
            if (($field['kind'] ?? '') === 'list') {
                // 1d-1 반복 항목: 칸 하나에 「항목 추가」 하나, 항목 줄은 iteration 하나
                $lists++;
                T::same(1, substr_count((string) $json, '"data-testid":"gbuilder-admin-f-'.$type.'-'.$name.'-add"'), "블록 {$type}.{$name} 항목 추가 1개");
                T::same(1, substr_count((string) $json, '"data-testid":"gbuilder-admin-f-'.$type.'-'.$name.'-item-{{ii + 1}}"'), "블록 {$type}.{$name} 항목 줄 1개");

                continue;
            }
            if (($field['kind'] ?? '') === 'icon') {
                // icon fields: a "Change" button that opens the icon dialog (no select box)
                T::same(1, substr_count((string) $json, '"data-testid":"gbuilder-admin-f-'.$type.'-'.$name.'-change-{{ci + 1}}-{{bi + 1}}"'), "블록 {$type}.{$name} 바꾸기 단추 1개");

                continue;
            }
            if (($field['kind'] ?? '') === 'upload_image') {
                // an uploaded image: one cell with the upload box, the block's address field and the nine place buttons
                T::same(1, substr_count((string) $json, '"data-testid":"gbuilder-admin-f-'.$type.'-'.$name.'-cell"'), "블록 {$type}.{$name} 이미지 칸 1개");
                T::same(9, preg_match_all('/"data-testid":"gbuilder-admin-f-'.$type.'-'.$name.'-focus-[1-9]"/', (string) $json), "블록 {$type}.{$name} 자르기 기준 단추 9개");
                T::same(1, substr_count((string) $json, '"data-testid":"gbuilder-admin-f-'.$type.'-'.$field['address'].'"'), "블록 {$type}.{$field['address']} 주소 입력은 그 칸 안에 1개");

                continue;
            }
            if (in_array($name, array_column(array_filter(BlockRegistry::defaults()->get($type)->fields(), static fn (array $f): bool => ($f['kind'] ?? '') === 'upload_image'), 'focus'), true)) {
                // the place field has no input of its own: the nine buttons of its image cell write it
                T::same(0, substr_count((string) $json, '"data-testid":"gbuilder-admin-f-'.$type.'-'.$name.'"'), "블록 {$type}.{$name} 입력 0개(이미지 칸의 단추가 씀)");

                continue;
            }
            // hidden fields stay in the data but have no input (spacer height steps — read by the pixel field)
            T::same(($field['hidden'] ?? false) === true ? 0 : 1, substr_count((string) $json, '"data-testid":"gbuilder-admin-f-'.$type.'-'.$name.'"'), "블록 {$type}.{$name} 입력 ".(($field['hidden'] ?? false) === true ? '0개(숨김 칸)' : '1개'));
        }
    }

    foreach (array_keys(SectionSettings::fields()) as $name) {
        T::same(1, substr_count((string) $json, '"data-testid":"gbuilder-admin-f-section-'.$name.'"'), "섹션 {$name} 입력 1개");
    }

    $colors = 2; // 섹션 배경 + 블록 테두리 색
    foreach (BlockRegistry::defaults()->names() as $type) {
        foreach (BlockRegistry::defaults()->get($type)->fields() as $field) {
            $colors += ($field['kind'] ?? '') === 'color' ? 1 : 0;
        }
    }
    T::same($colors, substr_count((string) $json, '"type":"color"'), '색 입력 = 색 칸 수(섹션 배경·블록 테두리 + 히어로 배경색)');
    T::same(15, substr_count((string) $json, '"name":"Modal"'), '모달 15개(확인 7: 게시·버리기·되돌리기·프리셋 적용·묶음 지우기·올린 아이콘 지우기·올린 이미지 지우기 + 블록 추가·바로 편집 저장·초안으로 복사·아이콘 고르기·올린 이미지 고르기 + 프리셋 슬롯 덮어쓰기·기본값으로 + 모양 바꾸기)');
    T::same(0, substr_count((string) $json, 'confirm('), '브라우저 confirm 0');
    // 1.2.0: + the section tabs (tab bar)
    T::same(3, substr_count((string) $json, '"sortable":'), '끌어서 정렬 3곳(섹션 목록·섹션 탭·블록)');
    // the social link rows and the slider slide rows draw their up and down buttons as arrows (named by aria-label), the other lists as words
    T::same(2 + $lists - 2, substr_count((string) $json, '"text":"$t:g7-builder.admin.move_up"'), '위 버튼: 섹션·블록 + 반복 항목 칸마다(키보드 접근)');
    T::same(2 + $lists - 2, substr_count((string) $json, '"text":"$t:g7-builder.admin.move_down"'), '아래 버튼: 섹션·블록 + 반복 항목 칸마다');
    T::same([2, 2], [substr_count((string) $json, '"text":"↑"'), substr_count((string) $json, '"text":"↓"')], 'SNS 항목 줄·슬라이드 줄의 위·아래 화살표 단추');
    // 0.8.0: the home box in the list view and the edit view bottom bar (both home only)
    T::same(2, substr_count((string) $json, '"href":"/?draft=1"'), '미리보기 링크');
});
