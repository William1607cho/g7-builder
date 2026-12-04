<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * Call-to-action band — a coloured box of its own (the section background stays as it is): title, body, 0–2 buttons.
 * The letters take white or black by contrast with the chosen colour; the text area width is a field of the block.
 */

/** @return array<string, mixed> view of the one block in a section with the given settings */
function g7b_cta_view(array $settings, array $props): array
{
    $doc = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => $settings, 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'cta', 'props' => $props]]]]],
    ]];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::true($r->ok, '정제 통과');

    return (new PageViewBuilder(BlockRegistry::defaults()))->build($r->config, 1, true)['sections'][0]['cols'][0]['blocks'][0] ?? [];
}

T::case('CTA — 스키마(색 기본 진한 파랑, 제목 80·본문 300, 버튼 0~2, 정렬·안쪽 폭·여백 목록)', function (): void {
    T::true(BlockRegistry::defaults()->has('cta'), '등록부에 cta');
    $b = g7b_one_block(['type' => 'cta', 'props' => []]);
    T::same('#1d4ed8', $b['props']['bg'], '기본 색 진한 파랑');
    T::same(['', '', 'center', 'content', 'md'], [$b['props']['title'], $b['props']['body'], $b['props']['align'], $b['props']['inner'], $b['props']['padding']], '기본 글·정렬 가운데·안쪽 본문 폭·여백 보통');
    T::same(1, count($b['props']['buttons']), '기본 버튼 1개');
    $x = g7b_one_block(['type' => 'cta', 'props' => [
        'bg' => 'red', 'title' => '<b>x</b>'.str_repeat('가', 100), 'body' => str_repeat('나', 400),
        'buttons' => array_fill(0, 5, ['label' => 'a', 'href' => 'javascript:alert(1)']),
        'align' => 'right', 'inner' => 'huge', 'padding' => 'xl',
    ]]);
    T::same('#1d4ed8', $x['props']['bg'], '색 형식 밖 → 기본');
    T::same([80, 300], [mb_strlen($x['props']['title']), mb_strlen($x['props']['body'])], '제목 80·본문 300');
    T::same(false, str_contains($x['props']['title'], '<b>'), '태그 지움');
    T::same(2, count($x['props']['buttons']), '버튼 상한 2');
    T::same('', $x['props']['buttons'][0]['href'], '위험 링크 빈 값');
    T::same(['center', 'content', 'md'], [$x['props']['align'], $x['props']['inner'], $x['props']['padding']], '목록 밖 값 → 기본');
    T::same('#ffeeaa', g7b_one_block(['type' => 'cta', 'props' => ['bg' => '#FFEEAA']])['props']['bg'], '색 소문자');
    T::same('#1d4ed8', g7b_one_block(['type' => 'cta', 'props' => ['bg' => '']])['props']['bg'], '빈 색 → 기본(늘 칠함)');
    T::same(0, count(g7b_one_block(['type' => 'cta', 'props' => ['buttons' => []]])['props']['buttons']), '버튼 0개 허용');
});

T::case('CTA — 화면 데이터(대비 톤 자동, 색 층은 CSS 변수, 봇 대체색은 톤에 맞춤, 제목 h2)', function (): void {
    $blk = BlockRegistry::defaults()->get('cta');
    $dark = $blk->view(['bg' => '#1d4ed8', 'title' => '시작', 'body' => "한 줄\n두 줄", 'buttons' => [['label' => '가기', 'href' => '/a', 'style' => 'fill', 'size' => 'lg']], 'align' => 'center', 'inner' => 'content', 'padding' => 'md']);
    T::same('#1d4ed8', $dark['accent'], '색 값');
    T::true(str_contains($dark['title_class'], 'gbuilder:text-white') && str_contains($dark['body_class'], 'gbuilder:text-white'), '어두운 색 → 흰 글자');
    T::true(str_contains($dark['band_class'], 'var(--gbuilder-accent,#1d4ed8)'), '색 층은 CSS 변수(봇 대체 진한 파랑)');
    T::true(str_contains($dark['buttons'][0]['cls'], 'gbuilder:bg-white'), '버튼도 어두운 색 톤(흰 채움)');
    T::same([true, true, true, true], [$dark['has_title'], $dark['has_body'], $dark['has_buttons'], $dark['has_content']], '글·버튼 있음');
    T::true(str_contains($dark['body_class'], 'gbuilder:whitespace-pre-line'), '줄바꿈 유지');
    $light = $blk->view(['bg' => '#fde68a', 'title' => 't', 'buttons' => []]);
    T::true(str_contains($light['title_class'], 'gbuilder:text-black'), '밝은 색 → 검은 글자');
    T::true(str_contains($light['band_class'], 'var(--gbuilder-accent,#f3f4f6)'), '밝은 톤의 봇 대체색은 밝은 회색');
    T::same(Contrast::ON_LIGHT, Contrast::toneFor($light['accent']), '톤 판정과 같은 규칙');
    T::same(false, $light['has_buttons'], '버튼 없음');
    $bad = $blk->view(['bg' => 'nope', 'title' => 't']);
    T::same('#1d4ed8', $bad['accent'], '출력 때도 색 재검사 → 기본');
    T::same(false, $blk->view(['title' => '', 'body' => '', 'buttons' => [['label' => '', 'href' => '/x']]])['has_content'], '그릴 글·버튼 없음');
    T::true(str_contains($dark['wrap_class'], 'gbuilder:relative') && str_contains($dark['wrap_class'], 'gbuilder:overflow-hidden') && str_contains($dark['wrap_class'], 'gbuilder:rounded-xl'), '감싸개 상자(둥근 모서리)');
});

T::case('CTA — 안쪽 폭(본문 폭·와이드·전체)과 정렬, 여백', function (): void {
    $blk = BlockRegistry::defaults()->get('cta');
    $c = $blk->view(['inner' => 'content', 'padding' => 'md']);
    T::true(str_contains($c['inner_class'], 'gbuilder:max-w-[calc(896px_+_4rem)]') && str_contains($c['inner_class'], 'gbuilder:px-8'), '본문 폭: 글 896 + 양옆 여백 2rem×2');
    T::true(str_contains($c['inner_mobile_class'], 'gbuilder:max-w-[calc(896px_+_2rem)]') && str_contains($c['inner_mobile_class'], 'gbuilder:px-4'), '모바일: 글 896 + 1rem×2');
    T::true(str_contains($blk->view(['inner' => 'content', 'padding' => 'sm'])['inner_class'], 'gbuilder:max-w-[calc(896px_+_3rem)]'), '좁은 여백: + 1.5rem×2');
    T::true(str_contains($blk->view(['inner' => 'outer'])['inner_class'], 'gbuilder:max-w-[calc(1216px_+_4rem)]'), '와이드 1216');
    T::true(str_contains($blk->view(['inner' => 'full'])['inner_class'], 'gbuilder:max-w-none'), '전체');
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    T::true(str_contains($css, 'calc(896px + 4rem)') && str_contains($css, 'calc(1216px + 2rem)'), '빌드 CSS 에 calc 최대 폭');
    $c = $blk->view(['align' => 'center']);
    T::true(str_contains($c['inner_class'], 'gbuilder:mx-auto') && str_contains($c['inner_class'], 'gbuilder:text-center'), '가운데');
    T::true(str_contains($blk->view(['align' => 'left'])['inner_class'], 'gbuilder:text-left'), '왼쪽');
    T::true(str_contains($blk->view(['padding' => 'lg'])['inner_class'], 'gbuilder:py-16'), '넓은 여백');
    T::true(str_contains($blk->view(['padding' => 'sm'])['inner_mobile_class'], 'gbuilder:px-4'), '모바일 옆 여백');
});

T::case('CTA — 전체 폭 섹션: 감싸개 사각·창 끝까지(옆 여백은 상자 안 여백), 섹션 배경과 무관', function (): void {
    $full = g7b_cta_view(['width' => 'full'], ['title' => 't']);
    T::true(str_contains($full['wrap_class'], 'gbuilder-sq'), '전체 폭 → 사각');
    T::same(false, str_contains($full['wrap_class'], 'gbuilder-fb'), '글자는 상자 안 여백이 있어 바깥 옆 여백 없음');
    $onBg = g7b_cta_view(['width' => 'outer', 'background' => '#ffffff'], ['bg' => '#1d4ed8', 'title' => 't']);
    T::true(str_contains($onBg['title_class'], 'gbuilder:text-white'), '섹션 배경이 밝아도 블록 색 톤을 따름');
    T::same(false, str_contains(g7b_cta_view(['width' => 'content'], ['title' => 't'])['wrap_class'], 'gbuilder-sq'), '본문 폭 → 둥근 모서리 그대로');
});

T::case('CTA — 방문자 레이아웃 노드(색 층 aria-hidden·style 은 변수만, 제목 H2, 버튼 A)', function (): void {
    $json = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/home.json'), true);
    $found = [];
    $walk = static function (mixed $v) use (&$walk, &$found): void {
        if (! is_array($v)) {
            return;
        }
        if (is_string($v['if'] ?? null) && str_contains($v['if'], "blk.type === 'cta'")) {
            $found[] = $v;
        }
        foreach ($v as $x) {
            $walk($x);
        }
    };
    $walk($json);
    T::same(2, count($found), 'cta 노드 2개(색 층·내용)');
    T::same(['true', ['--gbuilder-accent' => '{{blk.accent}}']], [$found[0]['props']['aria-hidden'] ?? null, $found[0]['props']['style'] ?? null], '색 층');
    $names = array_column($found[1]['children'] ?? [], 'name');
    T::same(['H2', 'P', 'Div'], $names, '제목·본문·버튼 묶음');
    T::same('A', $found[1]['children'][2]['children'][0]['name'] ?? null, '버튼은 링크');
    T::same('{{btn.rel}}', $found[1]['children'][2]['children'][0]['props']['rel'] ?? null, '새 창 rel');
});
