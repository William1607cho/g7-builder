<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Support\TemplateStatus;

/*
 * 0.8.0: two-step admin screen (template list -> edit), address-driven selection, status wording.
 * The address value is user input: every data/write address goes through the shape-checked key expression,
 * and the edit view (all write buttons) only renders for a key the server list confirms.
 */

function g7b_ts_layout(): array
{
    return (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
}

function g7b_ts_json(): string
{
    return (string) json_encode(g7b_ts_layout(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** @return list<array<string, mixed>> every node/action array that has the given key/value */
function g7b_ts_find(mixed $tree, string $key, mixed $value): array
{
    $out = [];
    if (is_array($tree)) {
        if (($tree[$key] ?? null) === $value) {
            $out[] = $tree;
        }
        foreach ($tree as $v) {
            array_push($out, ...g7b_ts_find($v, $key, $value));
        }
    }

    return $out;
}

/** @return list<array<string, mixed>> nodes whose props carry the given test id */
function g7b_ts_node(mixed $tree, string $testId): array
{
    $out = [];
    if (is_array($tree)) {
        if (($tree['props']['data-testid'] ?? null) === $testId) {
            $out[] = $tree;
        }
        foreach ($tree as $v) {
            array_push($out, ...g7b_ts_node($v, $testId));
        }
    }

    return $out;
}

/** @return list<string> every string in the tree */
function g7b_ts_strings(mixed $tree): array
{
    if (is_string($tree)) {
        return [$tree];
    }
    $out = [];
    if (is_array($tree)) {
        foreach ($tree as $v) {
            array_push($out, ...g7b_ts_strings($v));
        }
    }

    return $out;
}

T::case('상태 — 발행본 없음·발행됨·초안 있음(초안이 발행본과 다를 때만), 빈 값은 없음', function (): void {
    T::same(false, TemplateStatus::draftPending(['source' => 'empty', 'same_as_published' => false]), '초안·발행본 없음');
    T::same(false, TemplateStatus::draftPending(['source' => 'published', 'same_as_published' => true]), '발행본만');
    T::same(false, TemplateStatus::draftPending(['source' => 'draft', 'same_as_published' => true]), '초안 = 발행본');
    T::same(true, TemplateStatus::draftPending(['source' => 'draft', 'same_as_published' => false]), '초안 ≠ 발행본');
    T::same(false, TemplateStatus::draftPending([]), '키 없음 → 없음');
    T::same(false, TemplateStatus::draftPending(['source' => null, 'same_as_published' => null]), 'null → 없음');
    T::same(false, TemplateStatus::draftPending(['source' => [], 'same_as_published' => []]), '[] → 없음');
    T::same(true, TemplateStatus::draftPending(['source' => 'draft']), '초안 있고 같음 판정 없음 → 다름으로 봄');
});

T::case('목록 줄 꾸미기 — draft_pending 더함, 홈 표시 이름은 언어 문구, 다른 칸 그대로', function (): void {
    $home = ['key' => 'home', 'name' => null, 'label' => null, 'home' => true, 'published' => false, 'published_at' => null, 'revision' => 0];
    $out = TemplateStatus::decorate($home, ['source' => 'draft', 'same_as_published' => false], '홈');
    T::same(['key' => 'home', 'name' => null, 'label' => '홈', 'home' => true, 'published' => false, 'published_at' => null, 'revision' => 0, 'draft_pending' => true], $out, '홈');
    $b = ['key' => 'embed-a', 'name' => 'a', 'label' => 'A', 'home' => false, 'published' => true, 'published_at' => 'x', 'revision' => 2];
    T::same($b + ['draft_pending' => false], TemplateStatus::decorate($b, ['source' => 'draft', 'same_as_published' => true], '홈'), '묶음 표시 이름 그대로');
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Controllers/Admin/BundleAdminController.php');
    T::true(str_contains($src, 'TemplateStatus::decorate('), '목록 응답이 꾸미기를 거친다');
    T::true(str_contains($src, "__('g7-builder::messages.home_label')"), '홈 표시 이름 = 서버 언어 문구');
});

T::case('주소 — 데이터·쓰기 주소의 페이지 키는 모양 확인을 거친 식 하나뿐, 전역 편집 대상·주소 원문 없음', function (): void {
    $json = g7b_ts_json();
    T::same(0, substr_count($json, 'gbuilderPage'), '옛 전역 편집 대상 0');
    $key = AdminLayoutGenerator::KEY;
    T::true(str_contains($key, "'abcdefghijklmnopqrstuvwxyz0123456789-'"), '키 글자 허용 목록');
    T::true(str_contains($key, 'length <= 38') && str_contains($key, 'length >= 7'), '길이 7~38(embed- + 1~32)');
    T::true(str_contains($key, "=== 'home'"), '홈은 그대로');
    $targets = [];
    foreach (g7b_ts_strings(g7b_ts_layout()) as $s) {
        if (str_contains($s, '/admin/pages/')) {
            $targets[] = $s;
        }
    }
    T::true(count($targets) >= 7, '페이지 주소 7곳 이상(초안·이력·저장·발행·버리기·되돌리기·프리셋)');
    foreach ($targets as $t) {
        T::true(str_starts_with($t, '/api/plugins/g7-builder/admin/pages/{{'.$key.'}}/'), '모양 확인 식으로만: '.substr($t, -30));
    }
    // raw address values appear only inside the shape check (and the view flag), never as a path segment
    T::same(0, preg_match('#/\{\{query#', $json), '주소 원문을 경로에 직접 넣지 않음');
});

T::case('주소 — 박스 고르기·편집·목록으로는 navigate replace, 값은 서버 목록 key', function (): void {
    $navs = g7b_ts_find(g7b_ts_layout(), 'handler', 'navigate');
    T::true(count($navs) >= 4, 'navigate 4곳 이상');
    foreach ($navs as $n) {
        T::same('/admin/plugins/g7-builder/pages', $n['params']['path'] ?? null, '빌더 주소 하나');
        T::same(true, $n['params']['replace'] ?? null, 'replace');
        // 0.8.0: + the edit tab (`layout`, a section number from the list index or the new section count)
        foreach (($n['params']['query'] ?? []) as $name => $value) {
            // 0.8.0: + the edit mode (the two words or the checked computed value) and the tab from the computed value
            T::true(in_array($name, ['template', 'view', 'tab', 'mode'], true), '쿼리 칸: '.$name);
            // + the section tab of the first save note with a place (a section number from the save answer, AdminBlockOpen;
            //   the direct save dialog writes the mode as the word)
            // 1.2.0: + the new number of the section moved last (found by its id among the sections)
            T::true(in_array($value, ['{{b.key}}', '{{'.AdminLayoutGenerator::KEY.'}}', '{{result.data?.key}}', 'edit', 'layout', '{{String(si + 1)}}', '{{String((_local.sections ?? pageDraft?.data?.config?.sections ?? []).length)}}',
                'direct', 'draft', '{{'.AdminLayoutGenerator::MODE.'}}', AdminLayoutGenerator::TAB_VALUE,
                '{{String((((result.data?.note_places ?? []).find((p) => p !== null && p !== undefined) ?? null)?.section ?? 0) + 1)}}',
                '{{String((_local.sections ?? pageDraft?.data?.config?.sections ?? []).findIndex((x) => x.id === _local.gbMoved) + 1)}}'], true), '쿼리 값 출처: '.substr((string) $value, 0, 40));
        }
    }
    T::true(in_array('navigate', AdminLayoutGenerator::ALLOWED_HANDLERS, true), '허용 핸들러에 navigate');
});

T::case('화면 — 처음엔 목록(홈 선택), 편집 화면은 view=edit 이고 서버 목록에 있는 키일 때만', function (): void {
    $json = g7b_ts_json();
    $edit = AdminLayoutGenerator::EDITING;
    T::true(str_contains($edit, "query?.view === 'edit'"), '편집 = view=edit');
    T::true(str_contains($edit, AdminLayoutGenerator::KNOWN), '편집 = 확인된 키');
    T::true(str_contains(AdminLayoutGenerator::KNOWN, '.some((x) => x.key === '), '서버 목록 대조');
    $page = g7b_ts_layout()['slots']['content'][0];
    $list = g7b_ts_node($page, 'gbuilder-admin-list');
    T::same(1, count($list), '목록 화면 1');
    foreach (['gbuilder-admin-save', 'gbuilder-admin-publish', 'gbuilder-admin-discard', 'gbuilder-admin-tabs'] as $id) {
        $found = false;
        foreach ($page['children'] as $child) {
            if (str_contains((string) json_encode($child, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '"data-testid":"'.$id.'"')) {
                $found = true;
                T::true(str_contains((string) ($child['if'] ?? ''), $edit), $id.' 은 편집 화면 조건 아래');
            }
        }
        T::true($found, $id.' 있음');
    }
    T::true(str_contains($json, '"data-testid":"gbuilder-admin-box-{{b.key}}"'), '템플릿 박스');
    T::true(str_contains($json, '"data-testid":"gbuilder-admin-box-add"'), '「+」 박스');
});

T::case('없는 키·모양 틀린 키 — 홈으로(주소 정리) + 안내 한 줄, 쓰기 요청 없음', function (): void {
    $nodes = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-missing-redirect');
    T::same(1, count($nodes), '되돌림 노드 1');
    $json = g7b_ts_json();
    T::true(str_contains($json, '"if":"{{'.AdminLayoutGenerator::MISSING.'}}"'), '조건 = 없음');
    T::true(str_contains(AdminLayoutGenerator::MISSING, '!'.AdminLayoutGenerator::SHAPE), '모양 틀림이면 곧바로');
    $redirect = g7b_ts_find(g7b_ts_layout(), 'id', 'gbuilder_missing_redirect');
    T::same(1, count($redirect), 'id');
    // the engine runs onMount even for a node whose own "if" is false — the condition sits on the parent,
    // the lifecycle on the only child (created only when the parent renders)
    T::same(false, array_key_exists('lifecycle', $redirect[0]), '조건 노드에는 수명 주기 없음');
    T::same(1, count($redirect[0]['children'] ?? []), '자식 하나');
    T::same(false, array_key_exists('if', $redirect[0]['children'][0] ?? []), '자식에는 조건 없음');
    $mount = $redirect[0]['children'][0]['lifecycle']['onMount'] ?? [];
    T::same(['setState', 'navigate'], array_column($mount, 'handler'), '안내 표시 → 주소 정리');
    T::same([], (array) ($mount[1]['params']['query'] ?? null), '쿼리 비움(홈)');
    T::same(0, substr_count((string) json_encode($mount), 'apiCall'), '쓰기 없음');
    T::true(str_contains($json, '"text":"$t:g7-builder.admin.address_missing"'), '안내 문구');
});

T::case('상태 문구 — 박스마다 발행됨·초안 있음·발행본 없음(둘 다면 같이)', function (): void {
    $json = g7b_ts_json();
    // 0.8.0: "published" stays when a draft is pending ("published · draft pending")
    T::true(str_contains($json, '"if":"{{b.published === true}}","props":{"className":'), '발행됨');
    T::true(str_contains($json, '"if":"{{b.draft_pending === true}}"'), '초안 있음');
    // 0.8.0: "not published" needs the server's false (a row without status — failed list — shows no pill)
    T::true(str_contains($json, '"if":"{{b.published === false}}"'), '발행본 없음');
    T::true(str_contains($json, '"if":"{{(b.published === true || b.published === false) && b.draft_pending === true}}"'), '둘 다면 구분점');
});

T::case('확인 창 — 발행·프리셋·삭제에 템플릿 이름, 「템플릿만 지움」 단추는 하나', function (): void {
    $json = g7b_ts_json();
    T::true(str_contains($json, '$t:g7-builder.admin.modal.publish_named|name={{'.AdminLayoutGenerator::NAME.'}}'), '발행');
    T::true(str_contains($json, '$t:g7-builder.admin.modal.preset_named|template={{'.AdminLayoutGenerator::NAME.'}}|preset={{_global.gbuilderPreset?.name ?? \'\'}}'), '프리셋');
    T::true(str_contains($json, "\$t:g7-builder.admin.modal.bundle_delete_named|name={{_global.gbuilderDelete?.label ?? ''}}"), '삭제');
    T::same(1, substr_count($json, '"text":"$t:g7-builder.admin.modal.delete_only"'), '삭제 단추 하나');
    T::same(15, substr_count($json, '"name":"Modal"'), '모달 15개(엔진 모달 — 블록 추가·바로 편집 저장·초안으로 복사·아이콘 고르기·프리셋 슬롯 둘·모양 바꾸기·올린 아이콘 지우기·올린 이미지 고르기·지우기 더함)');
    T::same(0, preg_match('/\b(window\.)?(confirm|alert)\(/', $json), '브라우저 confirm·alert 0');
});

T::case('편집 화면 — 목록으로·발행, 아래 줄 미리보기·초안 저장·더보기(초안 버리기·이력), 옛 줄 없음', function (): void {
    $json = g7b_ts_json();
    foreach (['builder_home', 'publish_template', 'more', 'preview', 'save', 'discard', 'history'] as $k) {
        T::true(str_contains($json, '$t:g7-builder.admin.'.$k.'"'), '문구 '.$k);
    }
    $bar = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-bottom-bar');
    T::same(1, count($bar), '아래 단추 줄 1');
    $barJson = (string) json_encode($bar[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    foreach (['gbuilder-admin-preview', 'gbuilder-admin-save', 'gbuilder-admin-more', 'gbuilder-admin-discard', 'gbuilder-admin-history-toggle'] as $id) {
        T::true(str_contains($barJson, '"data-testid":"'.$id.'"'), '아래 줄 안: '.$id);
    }
    foreach (['bundles.editing', 'bundles.toggle', 'bundles.toggle_hide'] as $gone) {
        T::same(0, substr_count($json, '$t:g7-builder.admin.'.$gone), '없앰: '.$gone);
    }
});

T::case('박스 — 모든 박스에 「미리보기 · 편집 · 삭제」(홈은 삭제 흐림), 약식 그림 자리에는 글자 없음', function (): void {
    $json = g7b_ts_json();
    $bar = g7b_ts_node(g7b_ts_layout(), 'gbuilder-admin-box-actions-{{b.key}}');
    T::same(1, count($bar), '동작 줄');
    // 0.8.0: every box shows the row (selecting changes only the border — UiConsistencyTest)
    T::same(false, array_key_exists('if', $bar[0]), '모든 박스에 늘');
    $del = g7b_ts_node($bar[0], 'gbuilder-admin-box-delete-{{b.key}}');
    T::same('{{b.home !== true}}', $del[0]['if'] ?? null, '홈에는 삭제 없음');
    // the linked pages slot is filled now (page linking — PageLinksUiTest); the thumbnail slot holds the layout sketch
    // (no text; one grid shown only when there are cells — UiSketchTest)
    foreach (['gbuilder-admin-box-thumb-{{b.key}}'] as $id) {
        $slot = g7b_ts_node(g7b_ts_layout(), $id);
        T::same(1, count($slot), $id);
        T::same([false, 1], [array_key_exists('text', $slot[0]), count($slot[0]['children'] ?? [])], $id.' 글자 없음·약식 그림 격자 하나');
        T::same('true', $slot[0]['props']['aria-hidden'] ?? null, $id.' 읽기 프로그램에 숨김');
    }
    T::true(str_contains($json, '"data-testid":"gbuilder-admin-presets-toggle"'), '프리셋 단추');
});
