<?php

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Support\HistoryPresenter;
use Plugins\G7\Builder\Support\PageEditor;

T::case('관리자 다듬기 — 게시 직후 초안이 게시본과 같으면 same_as_published', function (): void {
    [$editor] = g7b_editor();
    T::same(false, $editor->draft('home')['same_as_published'], '빈 구성 → 거짓');

    $editor->saveDraft('home', g7b_config('하나'), 1);
    T::same(false, $editor->draft('home')['same_as_published'], '게시본 없음 → 거짓');

    $editor->publish('home', 1);
    $d = $editor->draft('home');
    T::same('draft', $d['source'], '게시해도 초안은 남는다');
    T::same(true, $d['same_as_published'], '게시 직후 → 같음');

    $editor->saveDraft('home', g7b_config('둘'), 1);
    T::same(false, $editor->draft('home')['same_as_published'], '초안을 고치면 → 다름');

    T::true(PageEditor::sameConfig(['a' => [1, 'ㄱ']], ['a' => [1, 'ㄱ']]), '같은 구성');
    T::same(false, PageEditor::sameConfig(['a' => [1]], ['a' => [2]]), '다른 구성');
});

T::case('관리자 다듬기 — 이력 수정자 이름·사이트 시간대(이메일 없음)', function (): void {
    $rows = [
        ['id' => 9, 'revision' => 3, 'updated_by' => 1, 'published_at' => '2026-11-27 01:00:00', 'archived_at' => '2026-11-27 02:00:00'],
        ['id' => 8, 'revision' => 2, 'updated_by' => null, 'published_at' => null, 'archived_at' => '2026-11-26 10:00:00'],
        ['id' => 7, 'revision' => 1, 'updated_by' => 5, 'published_at' => 'x', 'archived_at' => 'y'],
    ];
    $out = HistoryPresenter::format($rows, [1 => '운영자', 5 => ''], static fn (?string $s): ?string => $s === null ? null : 'KST:'.$s);
    T::same('운영자', $out[0]['updated_by_name'], '표시 이름');
    T::same(null, $out[1]['updated_by_name'], '수정자 없음(artisan) → null(화면 「알 수 없음」)');
    T::same(null, $out[2]['updated_by_name'], '빈 이름 → null');
    T::same('KST:2026-11-27 01:00:00', $out[0]['published_at'], '시각은 사이트 시간대로 바꾼 값');
    T::same(null, $out[1]['published_at'], '없는 시각 → null');
    // 1d-2: 종류(kind·is_backup)·프리셋 id 칸을 더했다(구성 본문·이메일 등은 여전히 없음)
    T::same(['id', 'revision', 'updated_by', 'updated_by_name', 'published_at', 'archived_at', 'kind', 'is_backup', 'preset'], array_keys($out[0]), '응답 칸 고정(이메일 등 없음)');
    T::same(['publish', false, null], [$out[0]['kind'], $out[0]['is_backup'], $out[0]['preset']], '종류 없는 옛 줄 → 게시 이력');
    $b = HistoryPresenter::format([['id' => 3, 'revision' => 0, 'updated_by' => 1, 'published_at' => null, 'archived_at' => 'z', 'kind' => 'preset_backup', 'preset' => 'landing']], [], static fn (?string $s): ?string => $s);
    T::same(['preset_backup', true, 'landing'], [$b[0]['kind'], $b[0]['is_backup'], $b[0]['preset']], '프리셋 적용 전 백업 표식');
    $x = HistoryPresenter::format([['id' => 4, 'revision' => 1, 'updated_by' => null, 'published_at' => null, 'archived_at' => null, 'kind' => 'weird', 'preset' => 'landing']], [], static fn (?string $s): ?string => $s);
    T::same(['publish', false, null], [$x[0]['kind'], $x[0]['is_backup'], $x[0]['preset']], '모르는 종류 → 게시 이력, 프리셋 칸 비움');
});

T::case('관리자 다듬기 — 생성 화면(안내 문구·종류 선택형 추가·칩·이력 이름)', function (): void {
    $json = (string) json_encode((new AdminLayoutGenerator(BlockRegistry::defaults()))->build(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $textFields = 0;

    foreach (BlockRegistry::defaults()->names() as $type) {
        foreach (BlockRegistry::defaults()->get($type)->fields() as $f) {
            $textFields += in_array($f['kind'], ['text', 'multiline'], true) ? 1 : 0;
        }
    }

    T::same($textFields, substr_count($json, '"text":"$t:g7-builder.admin.text_hint"'), '텍스트 칸마다 「글자만 저장됩니다」 안내');
    // 0.8.0 step 2: the select box became an icon grid, one tile per registered type (UiIconGridTest)
    // 0.8.0 step 3: one grid in the add-block dialog, opened by a "+" box per column (UiAddBlockModalTest)
    T::same(1, substr_count($json, '"data-testid":"gbuilder-admin-add-block-grid"'), '블록 추가 격자는 모달에 하나');
    T::same(1, substr_count($json, '"data-testid":"gbuilder-admin-add-box-{{ci + 1}}"'), '열마다 「+」 박스 하나');
    T::same(1, substr_count($json, '"data-testid":"gbuilder-admin-add-text"'), '텍스트 칸(타일) 하나');
    T::same(0, substr_count($json, '"label":"$t:g7-builder.admin.block_type.'), '옛 선택지 없음');
    T::same(count(BlockRegistry::defaults()->names()) - 1, substr_count($json, '"data-testid":"gbuilder-admin-add-') - 4, '타일 = 등록 종류 수 - 1(이미지·히어로 한 타일, 격자·「+」 박스·닫기·섹션 추가 단추 빼고)');
    // 1d-1: 랜딩 블록이 뒤에 붙는다 — 1c 7종(텍스트 + 흡수 6)은 그대로·같은 순서
    T::same(['text', 'recent', 'popular', 'ticker', 'html', 'gallery', 'webzine'], array_slice(BlockRegistry::defaults()->names(), 0, 7), '1c 블록 7종 그대로(순서)');
    // 0.8.0 step 2: "same as published" became the green status pill in the edit header
    T::same(0, substr_count($json, '$t:g7-builder.admin.source.same'), '「발행본과 같습니다」 글자 없음');
    T::same(1, substr_count($json, '"data-testid":"gbuilder-admin-edit-status"'), '편집 머리 상태 알약');
    T::same(1, substr_count($json, '{{h.updated_by_name}}'), '이력 수정자 이름');
    T::same(5, substr_count($json, '-boards-chip-{{bd.id}}'), '게시판 칩 — 게시판 블록 5종');
    T::same(1, substr_count($json, '"id":"adminBoards"'), '칩 목록 데이터 소스');
    // 아이콘 칸마다 미리보기 1개(1d-1: 반복 항목 안의 아이콘 칸 포함)
    $icons = 0;
    foreach (BlockRegistry::defaults()->names() as $type) {
        foreach (BlockRegistry::defaults()->get($type)->fields() as $field) {
            $icons += ($field['kind'] ?? '') === 'icon' ? 1 : 0;
            foreach ($field['item'] ?? [] as $sub) {
                $icons += ($sub['kind'] ?? '') === 'icon' ? 1 : 0;
            }
        }
    }
    T::true($icons >= 6, '아이콘 칸 1c 6종 이상');
    // + one icon per block-add tile (0.8.0 step 2) + the block head icon (0.8.0 step 3, one node for all types)
    // + the icon dialog grid cell (one iterated node)
    T::same($icons + count(BlockRegistry::defaults()->names()) - 1 + 1 + 1, substr_count($json, '"name":"g7-builder.Icon"'), '아이콘 미리보기 = 아이콘 칸 수 + 블록 추가 타일 수 + 블록 머리 1 + 아이콘 고르기 격자 1');
});
