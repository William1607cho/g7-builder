<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\LinkUrl;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Support\IconFiles;
use Plugins\G7\Builder\Support\PageEditor;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * Social links — 1–12 items: name, link (https or mailto only) and an uploaded icon. No brand logos are bundled; an item
 * without an icon shows its name. Display (icon only · icon and name), new window, size, border shape and alignment are
 * block fields.
 */

/** @return array<string, mixed> view of one social block in a section with the given settings */
function g7b_social_view(array $settings, array $props): array
{
    $doc = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => $settings, 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'social', 'props' => $props]]]]],
    ]];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::true($r->ok, '정제 통과');

    return (new PageViewBuilder(BlockRegistry::defaults()))->build($r->config, 1, true)['sections'][0]['cols'][0]['blocks'][0] ?? [];
}

const G7B_ICON = IconRef::PREFIX.'0123456789abcdef0123456789abcdef.png';

T::case('SNS — 링크 규칙: https·mailto 만(사이트 경로·http·tel·javascript 거부)', function (): void {
    T::same(['https', 'mailto'], LinkUrl::SOCIAL, '묶음');
    foreach (['https://www.youtube.com/@me', 'mailto:me@example.com', 'HTTPS://example.com/x'] as $ok) {
        T::same($ok, LinkUrl::clean($ok, LinkUrl::SOCIAL), '받음 '.$ok);
    }
    foreach (['/boards/free', 'http://example.com', 'tel:010', 'javascript:alert(1)', '#top', '//evil.test', 'https://user@evil.test', 'mailto:nobody'] as $bad) {
        T::same('', LinkUrl::clean($bad, LinkUrl::SOCIAL), '거부 '.$bad);
    }
});

T::case('SNS — 스키마(항목 1~12: 이름 40·링크 검사기·올린 아이콘 주소 꼴 / 블록: 표시 방식·새 창·크기·테두리·정렬)', function (): void {
    T::true(BlockRegistry::defaults()->has('social'), '등록부에 social');
    $b = g7b_one_block(['type' => 'social', 'props' => []]);
    T::same(2, count($b['props']['items']), '기본 항목 2개');
    T::same(['label' => '', 'href' => '', 'image' => ''], $b['props']['items'][0], '항목 기본값(이름·링크·아이콘만)');
    T::same(['icon', true], [$b['props']['display'], $b['props']['new_tab']], '기본 표시 방식 아이콘만·새 창');
    T::same(['md', 'circle', 'left'], [$b['props']['size'], $b['props']['shape'], $b['props']['align']], '기본 크기·원·왼쪽');
    T::same(12, count(g7b_one_block(['type' => 'social', 'props' => ['items' => array_fill(0, 20, ['label' => 'x'])]])['props']['items']), '상한 12');
    $x = g7b_one_block(['type' => 'social', 'props' => ['items' => [[
        'label' => '<b>유튜브</b>'.str_repeat('가', 50), 'href' => 'http://youtube.com', 'image' => 'https://evil.test/a.png',
    ]], 'display' => 'big', 'new_tab' => 'no', 'size' => 'xl', 'shape' => 'star', 'align' => 'top']]);
    $it = $x['props']['items'][0];
    T::same([40, '', ''], [mb_strlen($it['label']), $it['href'], $it['image']], '이름 40·http 거부·외부 이미지 거부');
    T::same(['icon', true, 'md', 'circle', 'left'], [$x['props']['display'], $x['props']['new_tab'], $x['props']['size'], $x['props']['shape'], $x['props']['align']], '목록 밖 → 기본');
    T::same(['icon_label', false], array_values(array_intersect_key(g7b_one_block(['type' => 'social', 'props' => ['display' => 'icon_label', 'new_tab' => false]])['props'], ['display' => 1, 'new_tab' => 1])), '아이콘+이름·같은 창 받음');
    T::same(G7B_ICON, g7b_one_block(['type' => 'social', 'props' => ['items' => [['image' => G7B_ICON]]]])['props']['items'][0]['image'], '올린 아이콘 주소 받음');
});

T::case('SNS — 옛 저장 값(항목의 기본 아이콘·항목별 새 창)은 오류·안내 없이 버리고 새 규칙으로 그린다', function (): void {
    $old = ['items' => [
        ['label' => '메일', 'href' => 'mailto:me@example.com', 'image' => '', 'icon' => 'envelope', 'new_tab' => false],
        ['label' => '웹', 'href' => 'https://example.com/', 'image' => G7B_ICON, 'icon' => 'globe', 'new_tab' => false],
    ], 'size' => 'md', 'shape' => 'circle', 'align' => 'left'];
    $doc = ['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'social', 'props' => $old]]]]]]];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::same([true, []], [$r->ok, $r->notes], '정제 통과, 안내 없음');
    $props = $r->config['sections'][0]['columns'][0]['blocks'][0]['props'];
    T::same([['label', 'href', 'image'], ['label', 'href', 'image']], array_map('array_keys', $props['items']), '항목에는 세 칸만 남음');
    T::same(['icon', true], [$props['display'], $props['new_tab']], '블록 칸은 기본값');
    T::same(2, $r->config['_meta']['version'], '저장 판 그대로');
    // the stored form is read as it is too (pages published before this change are drawn without saving again)
    $v = BlockRegistry::defaults()->get('social')->view($old);
    [$mail, $web] = $v['items'];
    T::same([false, true, '_self'], [$mail['has_image'], $mail['show_label'], $mail['target']], '기본 아이콘만 있던 항목 → 이름 글자');
    T::same([true, false, '_blank', 'noopener noreferrer'], [$web['has_image'], $web['show_label'], $web['target'], $web['rel']], '항목별 「같은 창」은 버림 → 블록 기본(새 창)');
    T::same(false, array_key_exists('icon', $web) || array_key_exists('has_icon', $web), '화면 데이터에 기본 아이콘 칸 없음');
});

T::case('SNS — 화면 데이터(이름·링크 없는 항목 뺌, 아이콘 없으면 이름 글자, aria-label·title, 크기·테두리·정렬·톤)', function (): void {
    $blk = BlockRegistry::defaults()->get('social');
    $v = $blk->view(['items' => [
        ['label' => '유튜브', 'href' => 'https://youtube.com/@me', 'image' => G7B_ICON],
        ['label' => '카카오톡', 'href' => 'https://open.kakao.com/x', 'image' => ''],
        ['label' => '', 'href' => 'https://x.test', 'image' => ''],
        ['label' => '링크 없음', 'href' => '', 'image' => ''],
        ['label' => '위험', 'href' => 'javascript:alert(1)'],
    ], 'size' => 'lg', 'shape' => 'square', 'align' => 'center']);
    T::same(2, count($v['items']), '이름·링크 있는 것만(출력 때 링크 다시 검사)');
    [$a, $c] = $v['items'];
    T::same([true, false, G7B_ICON, '유튜브', '유튜브', '유튜브', '유튜브'], [$a['has_image'], $a['show_label'], $a['image'], $a['label'], $a['aria'], $a['title'], $a['img_alt']], '아이콘만: 이름은 aria-label·title·img alt 로');
    T::same([false, true, '카카오톡', ''], [$c['has_image'], $c['show_label'], $c['aria'], $c['title']], '아이콘 없음 → 이름 글자(보이는 이름이라 title 없음)');
    T::true(str_contains($a['class'], 'gbuilder:size-12') && str_contains($a['class'], 'gbuilder:rounded-md'), '크게·사각 테두리');
    T::true(str_contains($c['class'], 'gbuilder:h-12') && ! str_contains($c['class'], 'gbuilder:size-12'), '이름 글자 항목은 높이만 같고 폭은 글자만큼');
    T::true(str_contains($a['img_class'], 'gbuilder:size-full'), '아이콘만: 그림이 상자를 채움');
    T::true(str_contains($v['list_class'], 'gbuilder:justify-center'), '가운데 정렬');
    $one = ['items' => [['label' => 'a', 'href' => 'https://a.test', 'image' => G7B_ICON]]];
    T::true(str_contains($blk->view($one + ['shape' => 'circle'])['items'][0]['class'], 'gbuilder:rounded-full'), '원');
    T::same(false, str_contains($blk->view($one + ['shape' => 'none'])['items'][0]['class'], 'gbuilder:border'), '테두리 없음');
    T::true(str_contains($blk->view($one, Contrast::ON_DARK)['items'][0]['class'], 'gbuilder:text-white'), '어두운 섹션 → 흰 톤');
    T::same(false, $blk->view(['items' => [['label' => '', 'href' => '']]])['has_items'], '그릴 항목 없음');
});

T::case('SNS — 표시 방식 두 가지(아이콘만 · 아이콘+이름)', function (): void {
    $blk = BlockRegistry::defaults()->get('social');
    $items = ['items' => [
        ['label' => '유튜브', 'href' => 'https://youtube.com/@me', 'image' => G7B_ICON],
        ['label' => '블로그', 'href' => 'https://example.com/', 'image' => ''],
    ], 'size' => 'md'];
    [$i1, $i2] = $blk->view($items + ['display' => 'icon'])['items'];
    [$p1, $p2] = $blk->view($items + ['display' => 'icon_label'])['items'];
    T::same([false, true], [$i1['show_label'], $i2['show_label']], '아이콘만: 아이콘 있는 항목은 이름을 그리지 않음');
    T::same([true, true], [$p1['show_label'], $p2['show_label']], '아이콘+이름: 모두 이름을 그림');
    T::same(['', '', '유튜브'], [$p1['img_alt'], $p1['title'], $p1['aria']], '아이콘+이름: 그림은 장식(alt 빈 값), 이름은 보이는 글자와 aria-label');
    T::true(str_contains($p1['class'], 'gbuilder:h-10') && str_contains($p1['class'], 'gbuilder:gap-2') && ! str_contains($p1['class'], 'gbuilder:size-10'), '아이콘+이름: 높이는 같고 폭은 내용만큼');
    T::true(! str_contains($p1['img_class'], 'gbuilder:size-full') && str_contains($p1['img_class'], 'gbuilder:shrink-0'), '아이콘+이름: 그림은 글자 옆 작은 크기');
    T::same($i2['class'], $p2['class'], '아이콘 없는 항목은 두 방식에서 같음');
    T::same('icon', $blk->view($items + ['display' => 'nope'])['items'][0]['show_label'] === false ? 'icon' : 'icon_label', '모르는 값 → 아이콘만');
});

T::case('SNS — 새 창은 블록 설정 하나(켬: rel 붙임, 끔: 같은 창), 메일 링크는 늘 같은 창', function (): void {
    $blk = BlockRegistry::defaults()->get('social');
    $items = ['items' => [
        ['label' => '웹', 'href' => 'https://example.com/', 'image' => ''],
        ['label' => '메일', 'href' => 'mailto:me@example.com', 'image' => ''],
        ['label' => '메일2', 'href' => 'MAILTO:me@example.com', 'image' => ''],
    ]];
    foreach ([$blk->view($items), $blk->view($items + ['new_tab' => true])] as $v) {
        T::same(['_blank', 'noopener noreferrer'], [$v['items'][0]['target'], $v['items'][0]['rel']], '켬(기본) → 새 창 + rel');
        T::same([['_self', ''], ['_self', '']], [[$v['items'][1]['target'], $v['items'][1]['rel']], [$v['items'][2]['target'], $v['items'][2]['rel']]], '메일 링크는 같은 창(대문자도)');
    }
    $off = $blk->view($items + ['new_tab' => false])['items'];
    T::same([['_self', ''], ['_self', '']], [[$off[0]['target'], $off[0]['rel']], [$off[1]['target'], $off[1]['rel']]], '끔 → 모두 같은 창, rel 없음');
    T::same('_blank', $blk->view($items + ['new_tab' => 'no'])['items'][0]['target'], '참·거짓이 아닌 값 → 기본(새 창)');
});

T::case('SNS — 전체 폭: 글자 옆 여백(바깥 틀), 방문자 레이아웃 노드(링크 aria-label·title·img alt·이름 글자)', function (): void {
    T::true(str_contains(g7b_social_view(['width' => 'full'], ['items' => [['label' => 'a', 'href' => 'https://a.test']]])['wrap_class'], 'gbuilder-fb'), '전체 폭 옆 여백');
    $json = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/home.json'), true);
    $found = [];
    $walk = static function (mixed $v) use (&$walk, &$found): void {
        if (! is_array($v)) {
            return;
        }
        if (is_string($v['if'] ?? null) && str_contains($v['if'], "blk.type === 'social'")) {
            $found[] = $v;
        }
        foreach ($v as $x) {
            $walk($x);
        }
    };
    $walk($json);
    T::same(1, count($found), 'social 노드 1개(목록)');
    $a = $found[0]['children'][0] ?? [];
    T::same(['A', 'sc'], [$a['name'] ?? null, $a['iteration']['item_var'] ?? null], '항목은 링크 반복');
    T::same(['{{sc.href}}', '{{sc.target}}', '{{sc.rel}}', '{{sc.aria}}', '{{sc.title}}', '{{sc.class}}'], [$a['props']['href'] ?? null, $a['props']['target'] ?? null, $a['props']['rel'] ?? null, $a['props']['aria-label'] ?? null, $a['props']['title'] ?? null, $a['props']['className'] ?? null], '링크 속성');
    $names = array_column($a['children'] ?? [], 'name');
    T::same(['Img', 'Span'], $names, '올린 아이콘 img·이름 글자(묶음 아이콘 없음)');
    T::same(['{{sc.has_image === true}}', '{{sc.image}}', '{{sc.img_alt}}', '{{sc.img_class}}'], [$a['children'][0]['if'] ?? null, $a['children'][0]['props']['src'] ?? null, $a['children'][0]['props']['alt'] ?? null, $a['children'][0]['props']['className'] ?? null], 'img: 대체 글은 화면 데이터가 정함(아이콘만 = 이름, 아이콘+이름 = 빈 값)');
    T::same(['{{sc.show_label === true}}', '{{sc.label}}'], [$a['children'][1]['if'] ?? null, $a['children'][1]['text'] ?? null], '이름 글자는 보일 때만');
    $show = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/page-show.json'), true);
    $found = [];
    $walk($show);
    T::same(1, count($found), '일반 페이지 삽입 레이아웃에도 같은 노드');
    T::same($a, $found[0]['children'][0] ?? [], '두 레이아웃의 SNS 링크 노드가 같음');
});

final class G7bIconFiles implements IconFiles
{
    /** @param list<string> $names */
    public function __construct(private array $names) {}

    public function exists(string $name): bool
    {
        return in_array($name, $this->names, true);
    }
}

T::case('SNS — 지운 아이콘을 품은 이력을 되돌리면 그 항목은 이름 글자(주소를 빈 값으로), 있는 아이콘은 그대로', function (): void {
    $keep = '11111111111111111111111111111111.png';
    $gone = '22222222222222222222222222222222.webp';
    $cfg = ['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'social', 'props' => ['items' => [
        ['label' => 'a', 'href' => 'https://a.test', 'image' => IconRef::PREFIX.$keep],
        ['label' => 'b', 'href' => 'https://b.test', 'image' => IconRef::PREFIX.$gone],
    ]]]]]]]]];
    $repo = new G7bFakeRepo;
    $repo->publish('embed-x', $cfg, 2, 1);
    $repo->publish('embed-x', PageEditor::emptyConfig(), 2, 1);
    $editor = new PageEditor($repo, new PageSanitizer(BlockRegistry::defaults()), new G7bFakeInvalidator, new G7bIconFiles([$keep]));
    T::same(true, $editor->restoreToDraft('embed-x', 1, 1)['ok'], '되돌림');
    $items = $repo->rows['draft']['config']['sections'][0]['columns'][0]['blocks'][0]['props']['items'];
    T::same([IconRef::PREFIX.$keep, ''], array_column($items, 'image'), '없는 파일만 빈 값');
    $plain = new PageEditor($repo, new PageSanitizer(BlockRegistry::defaults()), new G7bFakeInvalidator);
    $plain->restoreToDraft('embed-x', 1, 1);
    T::same(2, count(array_filter(array_column($repo->rows['draft']['config']['sections'][0]['columns'][0]['blocks'][0]['props']['items'], 'image'))), '파일 확인기가 없으면 그대로(시험·명령 경로)');
});
