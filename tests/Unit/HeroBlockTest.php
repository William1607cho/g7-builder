<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Blocks\HeroBlock;
use Plugins\G7\Builder\Schema\Contrast;

/*
 * Hero block. The 55% layer minimum calculation is kept as a test.
 */

T::case('4-5 히어로 — 덮개 대비: 흰 사진 위 검정 덮개 55~85% → 흰 글자 대비 4.5 이상, 55% 가 하한', function (): void {
    foreach (HeroBlock::OVERLAYS as $o) {
        $r = Contrast::whiteOnOverlay(((int) $o) / 100);
        T::true($r >= 4.5, "덮개 {$o}%: 대비 ".round($r, 2).' ≥ 4.5');
    }
    T::true(Contrast::whiteOnOverlay(0.50) < 4.5, '덮개 50%: 4.5 미만(그래서 하한이 55%)');
    T::true(abs(Contrast::whiteOnOverlay(0.55) - 4.76) < 0.02, '덮개 55%: 약 4.76');
    // 60%: mixed grey 0.4×255 → linear 0.1329 → (1.05)/(0.1329+0.05) ≈ 5.74
    T::true(abs(Contrast::whiteOnOverlay(0.60) - 5.74) < 0.03, '덮개 60%(기본): 약 5.74');
    T::true(abs(Contrast::whiteOnOverlay(0.0) - 1.0) < 0.001, '덮개 0%: 흰 위 흰 = 1');
    T::true(abs(Contrast::whiteOnOverlay(1.0) - 21.0) < 0.01, '덮개 100%: 검정 위 흰 = 21');
});

T::case('4-5 히어로 — 스키마(머리글 40·제목 80·부제 240, 버튼 0~2, h1 기본, 높이에 꽉 채움 없음)', function (): void {
    T::true(BlockRegistry::defaults()->has('hero'), '등록부에 hero');
    $b = g7b_one_block(['type' => 'hero', 'props' => []]);
    T::same([], $b['props']['buttons'], '버튼 기본 0개');
    T::same(['h1', 'center', 'md', 'none', '60'], [$b['props']['heading'], $b['props']['align'], $b['props']['height'], $b['props']['background'], $b['props']['overlay']], '기본 h1·가운데·중간·배경 없음·덮개 60');
    T::same(['auto', 'md', 'lg'], BlockRegistry::defaults()->get('hero')->fields()['height']['values'], '높이 3단계(화면 꽉 채움 없음)');
    $x = g7b_one_block(['type' => 'hero', 'props' => [
        'eyebrow' => str_repeat('a', 50), 'title' => '<h1>'.str_repeat('가', 90), 'subtitle' => str_repeat('나', 300),
        'buttons' => array_fill(0, 3, ['label' => 'a', 'href' => 'javascript:alert(1)']),
        'heading' => 'h3', 'align' => 'right', 'height' => 'screen', 'background' => 'video', 'bg_color' => 'red', 'bg_image' => 'http://x/a.png', 'overlay' => '40',
    ]]);
    $p = $x['props'];
    T::same([40, 80, 240], [mb_strlen($p['eyebrow']), mb_strlen($p['title']), mb_strlen($p['subtitle'])], '길이 상한');
    T::same(false, str_contains($p['title'], '<h1'), '태그 지움');
    T::same(2, count($p['buttons']), '버튼 상한 2');
    T::same(['', ''], array_column($p['buttons'], 'href'), '버튼 위험 링크 빈 값(버튼 블록과 같은 검사기)');
    T::same(['h1', 'center', 'md', 'none', '', '', '60'], [$p['heading'], $p['align'], $p['height'], $p['background'], $p['bg_color'], $p['bg_image'], $p['overlay']], '목록 밖 값 → 기본, 색·이미지 형식 밖 → 빈 값');
});

T::case('4-5 히어로 — 화면 데이터(배경 3종·톤·덮개·h1/h2·버튼)', function (): void {
    $blk = BlockRegistry::defaults()->get('hero');
    $img = $blk->view(['title' => 'T', 'background' => 'image', 'bg_image' => '/storage/hero.jpg', 'overlay' => '75', 'heading' => 'h2',
        'buttons' => [['label' => '시작', 'href' => '/start', 'style' => 'fill', 'size' => 'lg']]]);
    T::same([true, '/storage/hero.jpg', false], [$img['has_bg_image'], $img['bg_src'], $img['has_color']], '이미지 배경(img 노드, 색 없음)');
    T::true(str_contains($img['overlay_class'], 'gbuilder:bg-[rgba(0,0,0,0.75)]'), '덮개 75%(1d-2 rgba — 옛 브라우저도 반투명)');
    T::true(str_contains($img['title_class'], 'gbuilder:text-white') && str_contains($img['subtitle_class'], 'gbuilder:text-white'), '이미지 위 글자 흰색 고정');
    T::true(str_contains($img['buttons'][0]['cls'], 'gbuilder:bg-white'), '이미지 위 버튼 = 어두운 배경 톤(흰 채움)');
    T::same([false, true], [$img['is_h1'], $img['is_h2']], 'h2 고름');
    T::true(str_contains($img['bg_img_class'], 'gbuilder:object-cover') && str_contains($img['bg_img_class'], 'gbuilder:absolute'), 'object-cover·절대 위치');
    $bad = $blk->view(['title' => 'T', 'background' => 'image', 'bg_image' => 'javascript:alert(1)']);
    T::same(false, $bad['has_bg_image'], '위험 이미지 주소는 출력 때도 거부');
    $lightColor = $blk->view(['title' => 'T', 'background' => 'color', 'bg_color' => '#fde68a']);
    T::same([true, '#fde68a'], [$lightColor['has_color'], $lightColor['accent']], '빌더 색 배경(CSS 변수)');
    T::true(str_contains($lightColor['title_class'], 'gbuilder:text-black'), '밝은 색 → 검은 글자(서버가 대비로 고름, 1d-2 순수 검정)');
    $darkColor = $blk->view(['title' => 'T', 'background' => 'color', 'bg_color' => '#1e3a8a']);
    T::true(str_contains($darkColor['title_class'], 'gbuilder:text-white'), '어두운 색 → 흰 글자');
    $none = $blk->view(['title' => 'T']);
    T::same([false, false, true], [$none['has_bg_image'], $none['has_color'], $none['is_h1']], '배경 없음 · 기본 h1');
    T::true(str_contains($none['title_class'], 'gbuilder:dark:text-white'), '배경 없음: 다크 표식 변형');
    T::same(false, $blk->view(['title' => '', 'eyebrow' => '', 'subtitle' => ''])['has_content'], '내용이 없으면 그리지 않음');
    T::same(false, $blk->view(['background' => 'color', 'bg_color' => 'blue', 'title' => 'T'])['has_color'], '형식 밖 색 → 배경 없음');
    $all = $none['content_class'].' '.$none['content_mobile_class'].' '.$img['title_class'].' '.$img['title_mobile_class'];
    T::same(0, preg_match('/(?:^|\s)gbuilder:(?:sm|md|lg|xl|2xl):/', $all), '폭 접두 0(모바일은 엔진 responsive)');
    T::same(false, str_contains($all, 'min-h-screen') || str_contains($all, 'h-screen'), '화면 높이 꽉 채움 없음');
});

T::case('4-5 히어로 — overlay: 이미지 배경은 img 노드(빈 대체 글), 인라인 style 은 CSS 변수만', function (): void {
    $json = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/home.json');
    T::same(1, substr_count($json, '"src": "{{blk.bg_src}}"'), '배경 img 노드 1개');
    T::true(str_contains($json, "\"if\": \"{{blk.type === 'hero' && blk.has_bg_image === true}}\""), '이미지 배경일 때만');
    $doc = json_decode($json, true);
    $found = [];
    $walk = static function (mixed $v) use (&$walk, &$found): void {
        if (! is_array($v)) {
            return;
        }
        if (($v['props']['src'] ?? null) === '{{blk.bg_src}}') {
            $found[] = $v['props']['alt'] ?? null;
        }
        if (isset($v['props']['style']) && is_array($v['props']['style'])) {
            foreach (array_keys($v['props']['style']) as $k) {
                $found[] = 'style:'.$k;
            }
        }
        foreach ($v as $c) {
            $walk($c);
        }
    };
    $walk($doc);
    T::true(in_array('', $found, true), '배경 img 대체 글 빈 값(장식)');
    T::same([], array_values(array_filter($found, static fn ($s) => is_string($s) && str_starts_with($s, 'style:') && ! in_array($s, ['style:--gbuilder-cols', 'style:--gbuilder-accent', 'style:--gbuilder-rows', 'style:--gbuilder-bc', 'style:--gbuilder-bw', 'style:--gbuilder-br', 'style:--gbuilder-sp', 'style:--gbuilder-to', 'style:--gbuilder-on'], true))), '객체 style 은 빌더 CSS 변수만');
});
