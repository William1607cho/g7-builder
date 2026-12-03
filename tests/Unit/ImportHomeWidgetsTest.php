<?php

use Plugins\G7\Builder\Import\HomeWidgetsConverter;
use Plugins\G7\Builder\Import\HomeWidgetsImporter;
use Plugins\G7\Builder\Import\HomeWidgetsLayout;
use Plugins\G7\Builder\Import\ImportReport;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\HtmlCleaner;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\Invalidator;

/*
 * 1e 명령서 4-2 — home-widgets 구성 가져오기. 시험 자료는 직접 만든 가짜 구성뿐이다(실제 사이트 구성·게시판 이름·HTML 없음).
 * 실제 PageStore 를 메모리 DB 가짜(tests/stubs/DbStubs.php) 위에서 돌린다.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

final class G7bImportInvalidator implements Invalidator
{
    public array $calls = [];

    public function published(string $pageKey): void
    {
        $this->calls[] = 'published';
    }

    public function draftChanged(string $pageKey): void
    {
        $this->calls[] = 'draftChanged';
    }
}

/** 가짜 home_layout — 흡수 6종과 모든 설정 칸, 꺼진 섹션, 범위 밖 값, 모르는 칸 */
function g7b_hw_fake(): array
{
    return ['_meta' => ['version' => 1], 'sections' => [
        ['enabled' => true, 'columns' => 2, 'cols' => [
            ['type' => 'recent', 'title' => '  새   글 ', 'icon' => 'clock', 'limit' => 7, 'boards' => ['mode' => 'exclude', 'ids' => [9, '4', 9, -1]]],
            ['type' => 'popular', 'title' => '', 'icon' => 'home', 'limit' => 30, 'boards' => ['mode' => 'only', 'ids' => [5]], 'period' => 'month'],
        ]],
        ['enabled' => true, 'columns' => 1, 'cols' => [
            ['type' => 'ticker', 'title' => '알림', 'icon' => '', 'limit' => 3, 'boards' => ['mode' => 'only', 'ids' => [8, 2]]],
        ]],
        ['enabled' => '1', 'columns' => '2', 'cols' => [
            ['type' => 'gallery', 'title' => '사진', 'icon' => 'images', 'limit' => 6, 'boards' => ['mode' => 'all', 'ids' => []]],
            ['type' => 'webzine', 'title' => '읽을거리', 'icon' => 'star', 'limit' => 4, 'boards' => ['mode' => 'exclude', 'ids' => [1]], 'x' => 1],
        ]],
        ['enabled' => true, 'columns' => 1, 'cols' => [
            ['type' => 'html', 'title' => '안내', 'icon' => 'no-such-icon', 'limit' => 1, 'boards' => ['mode' => 'all', 'ids' => []], 'html' => '<p>안녕</p>'],
        ]],
        ['enabled' => false, 'columns' => 1, 'cols' => [['type' => 'recent']]],
    ]];
}

function g7b_hw_settings(): array
{
    // 0.9.0: the home-widgets area width is the wide width (outer)
    return ['background' => '', 'padding' => 'sm', 'width' => 'outer', 'hide_mobile' => false];
}

/** @return array{0: HomeWidgetsImporter, 1: PageStore, 2: G7bImportInvalidator} */
function g7b_importer(): array
{
    $store = new PageStore;
    $inv = new G7bImportInvalidator;

    return [new HomeWidgetsImporter(new PageSanitizer(BlockRegistry::defaults()), $store, $inv), $store, $inv];
}

T::case('4-2 황금 결과 — 흡수 6종·모든 칸·행·열 구조', function (): void {
    [$imp] = g7b_importer();
    $out = $imp->run(g7b_hw_fake(), 'file', [1, 2, 4, 5, 8], false, null);
    T::same(true, $out['ok'], '성공');
    $html = HtmlCleaner::available() ? '<p>안녕</p>' : '';
    $col = static fn (string $id, array $blocks): array => ['id' => $id, 'width' => 1, 'blocks' => $blocks];
    $expected = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => g7b_hw_settings(), 'columns' => [
            $col('s1-c1', [['id' => 's1-c1-b1', 'type' => 'recent', 'props' => ['title' => '새 글', 'icon' => 'clock', 'boards' => ['mode' => 'exclude', 'ids' => [4, 9]], 'limit' => 7]]]),
            $col('s1-c2', [['id' => 's1-c2-b1', 'type' => 'popular', 'props' => ['title' => '', 'icon' => 'house', 'boards' => ['mode' => 'only', 'ids' => [5]], 'limit' => 20, 'period' => 'month']]]),
        ]],
        ['id' => 's2', 'settings' => g7b_hw_settings(), 'columns' => [
            $col('s2-c1', [['id' => 's2-c1-b1', 'type' => 'ticker', 'props' => ['title' => '알림', 'icon' => 'bullhorn', 'boards' => ['mode' => 'only', 'ids' => [2]], 'limit' => 3]]]),
        ]],
        ['id' => 's3', 'settings' => g7b_hw_settings(), 'columns' => [
            $col('s3-c1', [['id' => 's3-c1-b1', 'type' => 'gallery', 'props' => ['title' => '사진', 'icon' => 'images', 'boards' => ['mode' => 'all', 'ids' => []], 'limit' => 6]]]),
            $col('s3-c2', [['id' => 's3-c2-b1', 'type' => 'webzine', 'props' => ['title' => '읽을거리', 'icon' => 'star', 'boards' => ['mode' => 'exclude', 'ids' => [1]], 'limit' => 4]]]),
        ]],
        ['id' => 's4', 'settings' => g7b_hw_settings(), 'columns' => [
            $col('s4-c1', [['id' => 's4-c1-b1', 'type' => 'html', 'props' => ['title' => '안내', 'icon' => 'code', 'html' => $html]]]),
        ]],
    ]];
    T::same($expected, $out['result'], '황금 결과(정제 뒤)');
    $r = $out['report'];
    T::same([4, 6], [$r['sections'], $r['blocks']], '섹션 4 · 블록 6');
    T::same(['대응', '대응', '대응', '대응', '대응', '대응', '버림(꺼진 섹션)'], array_column($r['widgets'], 'result'), '위젯별 대응');
    T::same(['s1c1', 's1c2', 's2c1', 's3c1', 's3c2', 's4c1', 's5c1'], array_column($r['widgets'], 'pos'), '자리');
    T::same([9], $r['missing_boards'], '없는 게시판 참조(id만)');
    T::same(false, $r['written'], '쓰기 없음');
    T::same(false, $r['limits']['exceeded'], '상한 안');
    foreach (['개수(범위 밖) → 범위로 자름', '티커 게시판(1개만) → 첫 게시판 하나', '모르는 칸 버림: x', '꺼진 섹션 버림',
        '바뀐 값: icon(같은 그림 다른 이름)', '바뀐 값: icon(빌더 목록 밖 → 블록 기본 아이콘)', '버린 칸: html.limit·html.boards(원본도 쓰지 않음)'] as $n) {
        T::same(1, $r['notes'][$n] ?? 0, '보고: '.$n);
    }
    $flat = json_encode($out['result'], JSON_UNESCAPED_UNICODE);
    T::same(0, substr_count($flat, 'g7hw') + substr_count($flat, 'home-widgets') + substr_count($flat, '"key"'), '결과에 home-widgets 식별자·키 없음');
    T::same(0, substr_count(json_encode($r, JSON_UNESCAPED_UNICODE), '안녕'), '보고서에 HTML 원문 없음');
});

T::case('4-2 원값 없음·형식 틀림 → 원본 기본 구성(공지 티커는 slug 표식)', function (): void {
    foreach ([null, [], ['sections' => 'x'], 'abc'] as $raw) {
        [$imp] = g7b_importer();
        $out = $imp->run($raw, 'stored', null, false, null);
        T::same('defaults', $out['report']['state'], '기본 구성: '.json_encode($raw));
        $types = [];
        foreach ($out['result']['sections'] as $s) {
            $types[] = array_map(static fn (array $c): string => $c['blocks'][0]['type'], $s['columns']);
        }
        T::same([['recent', 'popular'], ['ticker']], $types, '1번 2단 최근글·인기글, 2번 티커');
        T::same(['mode' => 'only', 'ids' => [], 'slug' => 'notice'], $out['result']['sections'][1]['columns'][0]['blocks'][0]['props']['boards'], '티커 게시판 = slug notice 표식');
        T::same(null, $out['report']['missing_boards'], '활성 목록 모름 → 세지 않음');
    }
});

T::case('4-2 알 수 없는 위젯·칸은 버리고 보고(다른 블록으로 바꾸지 않음)', function (): void {
    $raw = ['sections' => [
        ['enabled' => true, 'columns' => 2, 'cols' => [['type' => 'weather', 'title' => 'x'], ['type' => 'recent']]],
        ['enabled' => true, 'columns' => 1, 'cols' => [['type' => 'calendar']]],
        ['enabled' => false], ['enabled' => false], ['enabled' => false], ['enabled' => true, 'columns' => 1, 'cols' => [['type' => 'recent']]],
    ]];
    [$imp] = g7b_importer();
    $out = $imp->run($raw, 'file', null, false, null);
    $r = $out['report'];
    T::same(1, $r['sections'], '알 수 없는 것만 든 섹션은 버림 → 섹션 1');
    T::same(2, count($out['result']['sections'][0]['columns']), '단 수는 지킴(빈 열 1)');
    T::same([[], ['recent']], array_map(static fn (array $c): array => array_column($c['blocks'], 'type'), $out['result']['sections'][0]['columns']), '버린 칸 자리는 빈 열');
    T::same(['버림(알 수 없는 종류)', '대응', '버림(알 수 없는 종류)'], array_slice(array_column($r['widgets'], 'result'), 0, 3), '위젯 보고');
    T::same(1, $r['notes']['블록이 하나도 없는 섹션 버림'] ?? 0, '빈 섹션 보고');
    T::same(1, $r['notes']['섹션 6번째부터(원본도 읽지 않음) 버림'] ?? 0, '6번째 섹션 보고(원본도 읽지 않음)');
});

T::case('4-2 위험 입력 — 관리자 저장과 같은 정제 결과(스크립트·이벤트 속성·javascript:·// 링크)', function (): void {
    $danger = '<script>alert(1)</script><p onclick="x()">t</p><a href="javascript:alert(1)">a</a><a href="//evil.example/x">b</a><img src="/a.png" onerror="y()">';
    [$imp] = g7b_importer();
    $out = $imp->run(['sections' => [['enabled' => true, 'columns' => 1, 'cols' => [['type' => 'html', 'html' => $danger, 'title' => '<b>굵게</b>']]]]], 'file', null, false, null);
    $got = $out['result']['sections'][0]['columns'][0]['blocks'][0]['props'];
    $admin = g7b_one_block(['type' => 'html', 'props' => ['html' => $danger, 'title' => '<b>굵게</b>']])['props'];
    T::same($admin, $got, '관리자 저장(정제기) 결과와 같다');
    T::same(0, preg_match_all('/<script|onclick|onerror|javascript:/i', $got['html']), '위험 요소 0');
    if (HtmlCleaner::available()) {
        T::true($out['report']['html_removed_elements'] >= 1, '정제로 빠진 요소 건수 보고(1 이상)');
    }
    T::same(1, $out['report']['sanitize_changed']['title'] ?? 0, '제목 태그 지움 → 바뀐 칸 title');
    T::same(0, substr_count(json_encode($out['report']), 'alert'), '보고서에 원문 없음');
});

T::case('4-2 크기·깊이 상한 — 넘으면 거부, 상대경로 거부', function (): void {
    T::same(false, HomeWidgetsImporter::decode(str_repeat(' ', HomeWidgetsImporter::MAX_BYTES + 1))['ok'], '1MB 초과 거부');
    $deep = str_repeat('[', 33).str_repeat(']', 33);
    T::same(false, HomeWidgetsImporter::decode($deep)['ok'], '깊이 33 거부');
    T::same(true, HomeWidgetsImporter::decode(str_repeat('[', 31).str_repeat(']', 31))['ok'], '깊이 31 받음');
    T::same(false, HomeWidgetsImporter::readFile('relative.json')['ok'], '상대경로 거부');
    T::same(false, HomeWidgetsImporter::readFile('/nonexistent/x.json')['ok'], '없는 파일 거부');
    $wrapped = HomeWidgetsImporter::decode(json_encode(['excluded_board_ids' => [1], 'home_layout' => ['sections' => []]]));
    T::same(['sections' => []], $wrapped['raw'], '설정 파일 전체 → home_layout 칸만');
});

T::case('4-2 상한 — 정제기 섹션 50·블록 200 을 그대로 거친다(원본 구조상 섹션 5·블록 10 이하)', function (): void {
    $wide = ['sections' => array_fill(0, 60, ['enabled' => true, 'columns' => 2, 'cols' => [['type' => 'recent'], ['type' => 'popular']]])];
    [$imp] = g7b_importer();
    $out = $imp->run($wide, 'file', null, false, null);
    T::same([5, 10], [$out['report']['sections'], $out['report']['blocks']], '섹션 5·블록 10(6번째부터는 원본도 읽지 않음)');
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Import/HomeWidgetsImporter.php');
    T::same(1, substr_count($src, '$this->sanitizer->sanitize('), '정제기 호출 1곳(건너뛰는 길 없음)');
});

T::case('4-2 기본 실행 — DB 쓰기 0, 무효화 0', function (): void {
    G7bDb::reset();
    [$imp, $store, $inv] = g7b_importer();
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $before = G7bDb::$tables;
    $imp->run(g7b_hw_fake(), 'file', null, false, null);
    T::same($before, G7bDb::$tables, 'DB 변화 0');
    T::same([], $inv->calls, '무효화 0');
});

T::case('4-2 --apply — 초안만 바뀜, 게시본 그대로, 「가져오기 전 백업」 남음', function (): void {
    G7bDb::reset();
    [$imp, $store, $inv] = g7b_importer();
    $old = ['_meta' => ['version' => 1], 'sections' => []];
    $store->publish('home', $old, 1, 3);
    $store->saveDraft('home', $old + ['x' => 1], 1, 3);
    $pub = $store->find('home', PageStore::STATUS_PUBLISHED);
    $out = $imp->run(g7b_hw_fake(), 'file', null, true, null);
    T::same(true, $out['report']['written'], '썼음');
    T::same($out['result'], $store->find('home', PageStore::STATUS_DRAFT)['config'], '초안 = 가져온 결과');
    T::same($pub, $store->find('home', PageStore::STATUS_PUBLISHED), '게시본 그대로');
    $b = array_values(array_filter(G7bDb::$tables['builder_page_history'], static fn (array $r): bool => $r['kind'] === PageStore::KIND_IMPORT_BACKUP));
    T::same(1, count($b), '가져오기 전 백업 1줄');
    T::same(['home-widgets', 0], [$b[0]['preset'], $b[0]['revision']], '표식 home-widgets·판 0(초안 백업)');
    T::same($old + ['x' => 1], json_decode($b[0]['config'], true), '백업 = 적용 전 초안');
    T::same($b[0]['id'], $out['report']['backup_id'], '보고서에 백업 id');
    T::same(['draftChanged'], $inv->calls, '초안 무효화만(게시본 캐시는 그대로)');
    T::same(PageStore::KIND_IMPORT_BACKUP, $store->historyList('home')[0]['kind'], '목록에 종류 구분');
    T::same($b[0]['id'], $store->latestBackupId('home', PageStore::KIND_IMPORT_BACKUP), '최근 가져오기 백업 id');
    T::same(null, $store->latestBackupId('home'), '「프리셋 적용 전 백업」 최근 id 는 따로(없음)');
});

T::case('4-2 백업이 실패하면 초안도 그대로', function (): void {
    G7bDb::reset();
    [$imp, $store] = g7b_importer();
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $before = G7bDb::$tables;
    G7bDb::$failInsert = 'builder_page_history';
    $thrown = false;
    try {
        $imp->run(g7b_hw_fake(), 'file', null, true, null);
    } catch (RuntimeException) {
        $thrown = true;
    }
    G7bDb::$failInsert = null;
    T::true($thrown, '예외가 올라온다(artisan 실패)');
    T::same($before, G7bDb::$tables, '변화 0');
});

T::case('4-2 멱등 — 같은 입력 같은 결과, --apply 반복은 「변화 없음」(1e-2 4-3: 백업이 쌓이지 않음)', function (): void {
    G7bDb::reset();
    [$imp, $store] = g7b_importer();
    $a = $imp->run(g7b_hw_fake(), 'file', null, false, null);
    $b = $imp->run(g7b_hw_fake(), 'file', null, false, null);
    T::same($a, $b, '기본 실행 두 번 같음');
    $imp->run(g7b_hw_fake(), 'file', null, true, null);
    $d1 = $store->find('home', PageStore::STATUS_DRAFT)['config'];
    $second = $imp->run(g7b_hw_fake(), 'file', null, true, null);
    T::same($d1, $store->find('home', PageStore::STATUS_DRAFT)['config'], '초안 같음');
    T::same([true, false, '변화 없음'], [$second['ok'], $second['report']['written'], $second['report']['apply']], '두 번째 → 변화 없음(성공, 쓰지 않음)');
    $n = count(array_filter(G7bDb::$tables['builder_page_history'], static fn (array $r): bool => $r['kind'] === PageStore::KIND_IMPORT_BACKUP));
    T::same(0, $n, '백업: 첫 적용은 초안 없음 → 0, 두 번째는 같은 구성 → 0');
    $imp->run(g7b_hw_fake(), 'file', null, true, null);
    $n = count(array_filter(G7bDb::$tables['builder_page_history'], static fn (array $r): bool => $r['kind'] === PageStore::KIND_IMPORT_BACKUP));
    T::same(0, $n, '세 번째도 같은 구성 → 백업 0(원래 백업이 밀리지 않음)');
});

// 0.8.0: history is 5 rows in total per page, whatever the kind (HistoryTotalTest) — imports push out older rows
T::case('4-2 → 0.8.0 이력 상한 — 종류 무관 합 5(가져오기 백업이 오래된 게시 이력부터 밀어냄)', function (): void {
    G7bDb::reset();
    [$imp, $store] = g7b_importer();
    for ($i = 1; $i <= 3; $i++) {
        $store->publish('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    }
    for ($i = 1; $i <= 8; $i++) {
        // 1e-2(4-3): 같은 구성이면 건너뛰므로 매번 다른 구성(최근글 개수 1~8)
        $raw = g7b_hw_fake();
        $raw['sections'][0]['cols'][0]['limit'] = $i;
        $imp->run($raw, 'file', null, true, null);
    }
    $kinds = array_count_values(array_column(G7bDb::$tables['builder_page_history'], 'kind'));
    T::same(5, $kinds[PageStore::KIND_IMPORT_BACKUP] ?? 0, '가져오기 백업 5(가장 최근 5)');
    T::same(0, $kinds[PageStore::KIND_PUBLISH] ?? 0, '게시 이력 2줄은 더 오래돼 잘림');
    T::same(5, count($store->historyList('home')), '목록 5');
});

T::case('4-2 page-clear --published-only 판정·게시본만 지움', function (): void {
    T::same('published', \Plugins\G7\Builder\Support\ClearTarget::status(null, true), '--published-only → published');
    T::same('published', \Plugins\G7\Builder\Support\ClearTarget::status('published', true), '둘 다 published');
    T::same(null, \Plugins\G7\Builder\Support\ClearTarget::status('draft', true), 'draft 와 함께면 거부');
    T::same(null, \Plugins\G7\Builder\Support\ClearTarget::status('', false), '둘 다 없으면 거부');
    T::same('draft', \Plugins\G7\Builder\Support\ClearTarget::status('draft', false), '기존 --status=draft 그대로');
    G7bDb::reset();
    $store = new PageStore;
    $store->publish('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $store->publish('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $store->saveDraft('home', ['_meta' => ['version' => 1], 'sections' => []], 1, 3);
    $draft = $store->find('home', PageStore::STATUS_DRAFT);
    $hist = G7bDb::$tables['builder_page_history'];
    T::same(1, $store->clear('home', \Plugins\G7\Builder\Support\ClearTarget::status(null, true)), '게시본 1줄 지움');
    T::same(null, $store->find('home', PageStore::STATUS_PUBLISHED), '게시본 없음');
    T::same($draft, $store->find('home', PageStore::STATUS_DRAFT), '초안 그대로');
    T::same($hist, G7bDb::$tables['builder_page_history'], '이력 그대로');
});

T::case('4-2 page-publish — 관리자 게시와 같은 서비스(PageEditor::publish), 웹 라우트 없음', function (): void {
    $root = dirname(__DIR__, 2);
    $cmd = (string) file_get_contents($root.'/src/Console/Commands/PagePublishCommand.php');
    T::same(1, substr_count($cmd, '$editor->publish($page, null)'), 'PageEditor::publish 호출');
    T::same(0, substr_count($cmd, 'PageStore') + substr_count($cmd, 'DB::'), '저장소를 직접 쓰지 않음');
    $routes = (string) file_get_contents($root.'/src/routes/api.php');
    T::same(0, substr_count($routes, 'import') + substr_count($routes, 'Import'), '가져오기 웹 라우트 없음');
    $prov = (string) file_get_contents($root.'/src/Providers/BuilderServiceProvider.php');
    T::true(str_contains($prov, 'ImportHomeWidgetsCommand::class') && str_contains($prov, 'PagePublishCommand::class'), 'artisan 명령 등록');
});

T::case('4-2 home-widgets 런타임 의존 0 — 빌더 src 에 그 이름공간·클래스 참조 없음', function (): void {
    $root = dirname(__DIR__, 2).'/src';
    $hits = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (str_ends_with((string) $f, '.php')) {
            $src = (string) file_get_contents((string) $f);
            // 주석(원본 위치 표기)은 빼고 코드만 본다
            $code = preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $src) ?? '';
            $hits += substr_count($code, 'Plugins\\G7\\Home') + substr_count($code, 'HomeLayoutService') + substr_count($code, 'WidgetRegistry');
        }
    }
    T::same(0, $hits, 'home-widgets 클래스 참조 0');
});

T::case('4-2 이력 표시 — 「가져오기 전 백업」은 백업 줄(종류·표식), 관리자 배지 따로', function (): void {
    $rows = [['id' => 9, 'revision' => 0, 'updated_by' => null, 'published_at' => null, 'archived_at' => 'z', 'kind' => 'import_backup', 'preset' => 'home-widgets']];
    $out = \Plugins\G7\Builder\Support\HistoryPresenter::format($rows, [], static fn (?string $s): ?string => $s);
    T::same(['import_backup', true, 'home-widgets'], [$out[0]['kind'], $out[0]['is_backup'], $out[0]['preset']], '종류·백업·표식');
    T::same(PageStore::KIND_PUBLISH, PageStore::kindOf('something'), '모르는 종류 → 게시 이력');
    $layout = (string) file_get_contents(dirname(__DIR__, 2).'/resources/layouts/admin/builder_page.json');
    // 0.8.0: one kind marker per row (history_kind.*)
    T::true(str_contains($layout, 'history_kind.import_backup') && str_contains($layout, "h.kind === 'import_backup'"), '관리자 표식 「가져오기 전」');
    $ko = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/lang/ko.json'), true);
    T::same('가져오기 전', $ko['admin']['history_kind']['import_backup'] ?? null, '번역 문구(종류 표식)');
    T::same(false, isset($ko['admin']['history_import_backup']) || isset($ko['admin']['history_backup']), '쓰이지 않던 옛 문구 키 없음');
});

T::case('4-2 보고 비교 — 순수 함수', function (): void {
    $before = ['sections' => [['columns' => [['blocks' => [['type' => 'html', 'props' => ['html' => '<p>a</p><script>x</script>']]]]]]]];
    $after = ['sections' => [['columns' => [['blocks' => [['type' => 'html', 'props' => ['html' => '<p>a</p>', 'title' => '']]]]]]]];
    $r = ImportReport::compare($before, $after, []);
    T::same(['sanitize_changed' => ['html' => 1], 'html_removed_elements' => 1, 'missing_boards' => []], $r, '바뀐 칸·빠진 요소 1');
    T::same(2, ImportReport::elements('<p>x</p><br>< b <!-- c -->'), '여는 태그만 센다');
    $layout = new HomeWidgetsLayout;
    $n = $layout->normalize(g7b_hw_fake());
    T::same(HomeWidgetsConverter::convert($n), HomeWidgetsConverter::convert($layout->normalize(g7b_hw_fake())), '변환 멱등');
});
