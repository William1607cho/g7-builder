<?php

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\SanitizeResult;
use Plugins\G7\Builder\Store\PageStore;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\Support\PageInvalidator;
use Plugins\G7\Builder\Support\SaveAnswer;
use Plugins\G7\Builder\View\PageCache;

/*
 * Save notes with places: the admin save answers carry `note_places` next to `notes` — one entry per note, in the same
 * order; a note about an address field gives {section, column, block, field, item, item_field} (places in the saved
 * layout, the block by its id), any other note null. Only the two admin save answers carry it, after the fields they
 * had before, which keep their names, values and order.
 */

const G7B_NP_BAD = 'javascript:alert(1)';

function g7b_np_place(int $section, int $column, string $block, string $field, ?int $item = null, ?string $itemField = null): array
{
    return ['section' => $section, 'column' => $column, 'block' => $block, 'field' => $field, 'item' => $item, 'item_field' => $itemField];
}

/** A layout whose notes mix address fields (top field, list item) with other notes, behind a section that is dropped */
function g7b_np_doc(): array
{
    return ['_meta' => ['version' => 2], 'sections' => [
        'not a section',
        ['id' => 'sa', 'settings' => [], 'columns' => [
            ['id' => 'ca', 'blocks' => [
                ['id' => 'img1', 'type' => 'image', 'props' => ['href' => G7B_NP_BAD, 'stray' => 1]],
            ]],
            ['id' => 'cb', 'blocks' => [
                ['id' => 'txt', 'type' => 'text', 'props' => ['title' => 't']],
                ['id' => 'hero1', 'type' => 'hero', 'props' => ['buttons' => ['not an item', ['label' => 'a', 'href' => G7B_NP_BAD]]]],
            ]],
        ]],
        ['id' => 'sb', 'settings' => [], 'columns' => [
            ['id' => 'cc', 'blocks' => [
                ['id' => 'dup', 'type' => 'youtube', 'props' => []],
                ['id' => 'dup', 'type' => 'map', 'props' => ['code' => '<iframe src="https://evil.example/x"></iframe>']],
            ]],
        ]],
    ]];
}

T::case('안내 자리 — 안내와 같은 차례·같은 수, 주소 칸만 자리, 나머지는 null', function (): void {
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize(g7b_np_doc(), 'home');
    T::true($r->ok, '성공');
    T::same([
        's1: 객체가 아닌 섹션을 버렸습니다.',
        's2-c1-b1.props: 모르는 키를 버렸습니다: stray',
        's2-c1-b1.props.href: '.PageSanitizer::REJECTED_LINK,
        's2-c2-b2.props.buttons[1].href: '.PageSanitizer::REJECTED_LINK,
        's3-c1-b2.props.code: '.PageSanitizer::REJECTED_LINK,
        's3-c1-b2: id 를 자리 기반 id 로 바꿨습니다(형식 틀림 또는 겹침).',
    ], $r->notes, '안내 문구·차례는 그대로');
    T::same([
        null,
        null,
        g7b_np_place(0, 0, 'img1', 'href'),
        // the item that is not an object is dropped by the clean-up: the address item is item 0 of the saved list
        g7b_np_place(0, 1, 'hero1', 'buttons', 0, 'href'),
        // the section that was dropped is not counted; the block is named by the id it was saved with
        g7b_np_place(1, 0, 's3-c1-b2', 'code'),
        null,
    ], $r->notePlaces(), '자리 목록');
    T::same(count($r->notes), count($r->notePlaces()), '안내 수 = 자리 수');
    // the places point into the saved layout
    $hero = $r->config['sections'][0]['columns'][1]['blocks'][1];
    T::same('hero1', $hero['id'], '자리 → 저장된 블록');
    T::same('', $hero['props']['buttons'][0]['href'], '자리 → 비운 항목 칸');
    T::same('s3-c1-b2', $r->config['sections'][1]['columns'][0]['blocks'][1]['id'], '바뀐 id 로 가리킴');
});

T::case('안내 자리 — 안내가 없으면 빈 목록, 거절이면 빈 목록, 옛 만들기(자리 없이)도 안내 수만큼 null', function (): void {
    $s = new PageSanitizer(BlockRegistry::defaults());
    $ok = $s->sanitize(['_meta' => ['version' => 2], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => [['id' => 'b', 'type' => 'text', 'props' => []]]]]]]], 'home');
    T::same([], $ok->notes, '안내 없음');
    T::same([], $ok->notePlaces(), '자리 없음');
    $fail = $s->sanitize(['_meta' => ['version' => 2], 'sections' => 'x'], 'home');
    T::same(false, $fail->ok, '거절');
    T::same([], $fail->notePlaces(), '거절 — 자리 없음');
    T::same([null, null], SanitizeResult::ok(['_meta' => ['version' => 2], 'sections' => []], ['a', 'b'])->notePlaces(), '자리 없이 만든 결과');
});

T::case('안내 자리 — 편집기 저장(초안·바로)이 자리를 따로 채움, 돌려주는 결과 칸은 그대로, 실패에는 빈 목록', function (): void {
    G7bDb::reset();
    Cache::$store = [];
    $editor = new PageEditor(new PageStore, new PageSanitizer(BlockRegistry::defaults()), new PageInvalidator(new PageCache));
    $places = ['old'];
    $draft = $editor->saveDraft('home', g7b_np_doc(), 1, null, $places);
    T::same(true, $draft['ok'], '초안 저장');
    T::same(['ok', 'errors', 'notes', 'config'], array_keys($draft), '초안 결과 칸 그대로');
    T::same(6, count($places), '초안 — 안내 수만큼');
    T::same(g7b_np_place(0, 0, 'img1', 'href'), $places[2], '초안 — 첫 주소 자리');
    $draftPlaces = $places;
    $direct = $editor->saveDirect('home', g7b_np_doc(), 1, $places);
    T::same(['ok', 'errors', 'notes', 'config', 'revision'], array_keys($direct), '바로 결과 칸 그대로');
    T::same($draftPlaces, $places, '바로 — 같은 자리');
    $editor->saveDraft('home', 'x', 1, null, $places);
    T::same([], $places, '초안 실패 — 빈 목록');
    $places = ['old'];
    $editor->saveDirect('home', 'x', 1, $places);
    T::same([], $places, '바로 실패 — 빈 목록');
    T::same(true, $editor->saveDraft('home', g7b_np_doc(), 1)['ok'], '자리를 받지 않는 호출(명령·옛 호출)은 그대로');
});

T::case('저장 응답 — 기존 칸은 이름·값·차례 그대로, note_places 는 끝에 하나 더(바로·초안)', function (): void {
    $config = ['_meta' => ['version' => 2], 'sections' => []];
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    $direct = ['ok' => true, 'errors' => [], 'notes' => ['n'], 'config' => $config, 'revision' => 7];
    $answer = SaveAnswer::direct($direct, [null]);
    T::same(['revision', 'config', 'notes', 'note_places'], array_keys($answer), '바로 저장 응답 칸 차례');
    $old = ['revision' => 7, 'config' => $config, 'notes' => ['n']];
    $before = $answer;
    unset($before['note_places']);
    T::same(json_encode($old, $flags), json_encode($before, $flags), '바로 저장 — 새 칸을 빼면 옛 응답과 바이트 같음');
    T::same(json_encode($old, $flags), substr(json_encode($answer, $flags), 0, strlen(json_encode($old, $flags)) - 1).'}', '바로 저장 — 옛 응답 바이트가 앞부분 그대로');
    T::same([null], $answer['note_places'], '바로 저장 — 자리');

    $draft = ['ok' => true, 'errors' => [], 'notes' => [], 'config' => $config];
    $answer = SaveAnswer::draft($draft, []);
    T::same(['config', 'notes', 'note_places'], array_keys($answer), '초안 저장 응답 칸 차례');
    $old = ['config' => $config, 'notes' => []];
    $before = $answer;
    unset($before['note_places']);
    T::same(json_encode($old, $flags), json_encode($before, $flags), '초안 저장 — 새 칸을 빼면 옛 응답과 바이트 같음');
    T::same([], $answer['note_places'], '초안 저장 — 빈 자리');
    T::same([g7b_np_place(0, 0, 'b', 'href')], SaveAnswer::draft($draft, [3 => g7b_np_place(0, 0, 'b', 'href')])['note_places'], '자리 목록은 목록 모양으로');
});

T::case('저장 응답 — 관리자 저장 두 곳만 SaveAnswer 를 쓰고, note_places 는 공개·봇·미리보기 경로에 없음', function (): void {
    $root = dirname(__DIR__, 2).'/src';
    $ctl = (string) file_get_contents($root.'/Http/Controllers/Admin/PageAdminController.php');
    T::same(1, substr_count($ctl, "ResponseHelper::success('messages.direct_saved', SaveAnswer::direct(\$result, \$places), domain: self::DOMAIN)"), '바로 저장 응답');
    T::same(1, substr_count($ctl, "ResponseHelper::success('messages.draft_saved', SaveAnswer::draft(\$result, \$places), domain: self::DOMAIN)"), '초안 저장 응답');
    T::same(1, substr_count($ctl, "\$this->editor->saveDirect(\$page, \$request->input('config'), \$this->userId(\$request), \$places)"), '바로 저장이 자리를 받음');
    T::same(1, substr_count($ctl, "self::intInput(\$request->input('base_revision'), 0), \$places)"), '초안 저장이 자리를 받음');
    T::same(2, substr_count($ctl, 'SaveAnswer::'), '컨트롤러 안 다른 응답은 그대로');
    $hits = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $text = (string) file_get_contents($f->getPathname());
        if (str_contains($text, 'note_places') || str_contains($text, 'notePlaces') || str_contains($text, 'SaveAnswer')) {
            $hits[] = substr($f->getPathname(), strlen($root) + 1);
        }
    }
    sort($hits);
    T::same(['Http/Controllers/Admin/PageAdminController.php', 'Schema/SanitizeResult.php', 'Support/PageEditor.php', 'Support/SaveAnswer.php'], $hits, '자리 칸을 다루는 파일(공개 응답·화면 데이터·봇·미리보기 생성기 밖)');
});
