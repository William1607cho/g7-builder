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
 * Social links — 1–12 items: name, link (https or mailto only), an uploaded icon or one of the bundled icons, new window.
 * No brand logos are bundled; an item without an icon shows its name. Size, border shape and alignment are block fields.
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

T::case('SNS — 스키마(항목 1~12, 이름 40, 링크 검사기, 올린 아이콘 주소 꼴, 묶음 아이콘, 새 창 기본, 크기·테두리·정렬)', function (): void {
    T::true(BlockRegistry::defaults()->has('social'), '등록부에 social');
    $b = g7b_one_block(['type' => 'social', 'props' => []]);
    T::same(2, count($b['props']['items']), '기본 항목 2개');
    T::same(['label' => '', 'href' => '', 'image' => '', 'icon' => '', 'new_tab' => true], $b['props']['items'][0], '항목 기본값(새 창)');
    T::same(['md', 'circle', 'left'], [$b['props']['size'], $b['props']['shape'], $b['props']['align']], '기본 크기·원·왼쪽');
    T::same(12, count(g7b_one_block(['type' => 'social', 'props' => ['items' => array_fill(0, 20, ['label' => 'x'])]])['props']['items']), '상한 12');
    $x = g7b_one_block(['type' => 'social', 'props' => ['items' => [[
        'label' => '<b>유튜브</b>'.str_repeat('가', 50), 'href' => 'http://youtube.com', 'image' => 'https://evil.test/a.png', 'icon' => 'nope', 'new_tab' => 'no',
    ]], 'size' => 'xl', 'shape' => 'star', 'align' => 'top']]);
    $it = $x['props']['items'][0];
    T::same([40, '', '', '', true], [mb_strlen($it['label']), $it['href'], $it['image'], $it['icon'], $it['new_tab']], '이름 40·http 거부·외부 이미지 거부·목록 밖 아이콘·새 창 기본');
    T::same(['md', 'circle', 'left'], [$x['props']['size'], $x['props']['shape'], $x['props']['align']], '목록 밖 → 기본');
    T::same(G7B_ICON, g7b_one_block(['type' => 'social', 'props' => ['items' => [['image' => G7B_ICON]]]])['props']['items'][0]['image'], '올린 아이콘 주소 받음');
});

T::case('SNS — 화면 데이터(이름·링크 없는 항목 뺌, 올린 아이콘 > 묶음 아이콘 > 이름 글자, 새 창 rel, aria-label)', function (): void {
    $blk = BlockRegistry::defaults()->get('social');
    $v = $blk->view(['items' => [
        ['label' => '유튜브', 'href' => 'https://youtube.com/@me', 'image' => G7B_ICON, 'icon' => 'video', 'new_tab' => true],
        ['label' => '메일', 'href' => 'mailto:me@example.com', 'image' => '', 'icon' => 'envelope', 'new_tab' => false],
        ['label' => '카카오톡', 'href' => 'https://open.kakao.com/x', 'image' => '', 'icon' => '', 'new_tab' => true],
        ['label' => '', 'href' => 'https://x.test', 'image' => '', 'icon' => ''],
        ['label' => '링크 없음', 'href' => '', 'image' => '', 'icon' => ''],
        ['label' => '위험', 'href' => 'javascript:alert(1)'],
    ], 'size' => 'lg', 'shape' => 'square', 'align' => 'center']);
    T::same(3, count($v['items']), '이름·링크 있는 것만(출력 때 링크 다시 검사)');
    [$a, $b, $c] = $v['items'];
    T::same([true, false, false, G7B_ICON, '유튜브'], [$a['has_image'], $a['has_icon'], $a['has_text'], $a['image'], $a['label']], '올린 아이콘이 우선');
    T::same([false, true, false, 'envelope'], [$b['has_image'], $b['has_icon'], $b['has_text'], $b['icon']], '묶음 아이콘');
    T::same([false, false, true], [$c['has_image'], $c['has_icon'], $c['has_text']], '아이콘 없음 → 이름 글자');
    T::same(['_blank', 'noopener noreferrer'], [$a['target'], $a['rel']], '새 창 rel');
    T::same(['_self', ''], [$b['target'], $b['rel']], '같은 창');
    $m = $blk->view(['items' => [['label' => '메일', 'href' => 'mailto:me@example.com', 'new_tab' => true]]])['items'][0];
    T::same(['_self', ''], [$m['target'], $m['rel']], '메일 링크는 새 창을 골라도 같은 창(빈 창 없음)');
    $m = $blk->view(['items' => [['label' => '메일', 'href' => 'MAILTO:me@example.com', 'new_tab' => true]]])['items'];
    T::same('_self', $m[0]['target'] ?? '_self', '대문자 MAILTO: 도 같은 창');
    T::same(['유튜브', '메일'], [$a['aria'], $b['aria']], 'aria-label = 이름');
    T::true(str_contains($v['link_class'], 'gbuilder:size-12') && str_contains($v['link_class'], 'gbuilder:rounded-md'), '크게·사각 테두리');
    T::true(str_contains($v['text_link_class'], 'gbuilder:h-12') && ! str_contains($v['text_link_class'], 'gbuilder:size-12'), '이름 글자 항목은 높이만 같고 폭은 글자만큼');
    T::true(str_contains($v['list_class'], 'gbuilder:justify-center'), '가운데 정렬');
    T::true(str_contains($blk->view(['items' => [['label' => 'a', 'href' => 'https://a.test']], 'shape' => 'circle'])['link_class'], 'gbuilder:rounded-full'), '원');
    T::same(false, str_contains($blk->view(['items' => [['label' => 'a', 'href' => 'https://a.test']], 'shape' => 'none'])['link_class'], 'gbuilder:border'), '테두리 없음');
    $dark = $blk->view(['items' => [['label' => 'a', 'href' => 'https://a.test']]], Contrast::ON_DARK);
    T::true(str_contains($dark['link_class'], 'gbuilder:text-white'), '어두운 섹션 → 흰 톤');
    T::same(false, $blk->view(['items' => [['label' => '', 'href' => '']]])['has_items'], '그릴 항목 없음');
});

T::case('SNS — 전체 폭: 글자 옆 여백(바깥 틀), 방문자 레이아웃 노드(링크 aria-label·img alt·봇용 숨은 이름)', function (): void {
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
    T::same(['{{sc.href}}', '{{sc.target}}', '{{sc.rel}}', '{{sc.aria}}'], [$a['props']['href'] ?? null, $a['props']['target'] ?? null, $a['props']['rel'] ?? null, $a['props']['aria-label'] ?? null], '링크 속성');
    $names = array_column($a['children'] ?? [], 'name');
    T::same(['Img', 'g7-builder.Icon', 'Span', 'Span'], $names, '올린 아이콘 img·묶음 아이콘·이름 글자·숨은 이름');
    T::same(['{{sc.image}}', '{{sc.label}}'], [$a['children'][0]['props']['src'] ?? null, $a['children'][0]['props']['alt'] ?? null], 'img 대체 글 = 이름');
    T::same('{{sc.has_icon === true}}', $a['children'][3]['if'] ?? null, '숨은 이름은 묶음 아이콘 항목에만(봇은 아이콘 글자를 못 읽음)');
    T::true(str_contains((string) ($a['children'][3]['props']['className'] ?? ''), 'gbuilder:sr-only'), '숨은 이름 클래스');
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
