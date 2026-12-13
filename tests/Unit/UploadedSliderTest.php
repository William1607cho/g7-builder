<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Blocks\OverlayCaption;
use Plugins\G7\Builder\Schema\Blocks\SliderBlock;
use Plugins\G7\Builder\Schema\FieldSanitizer;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * The image slider: 1–12 slides, each an uploaded image or an image by address with an alternative text, a caption
 * (below or over the image — the shared overlay caption) and a link. One slide at a time on a scroll-snap track; the
 * page script adds the previous/next buttons, the dots and the optional automatic advance. Bots, and a page without
 * the script, get every slide in order.
 */

function g7b_sl_ref(string $c = 'a', int $w = 2560, int $h = 1920): string
{
    return ImageRef::PREFIX.ImageRef::baseName(str_repeat($c, 32), $w, $h, 'webp');
}

function g7b_sl_view(array $props, ?string $tone = null): array
{
    $block = new SliderBlock;

    return $block->view(FieldSanitizer::sanitizeAll($block->fields(), $props), $tone);
}

function g7b_sl_item(array $p = []): array
{
    return $p + ['src' => '', 'upload' => '', 'focus' => '5', 'alt' => '', 'caption_title' => '', 'caption' => '', 'href' => ''];
}

T::case('슬라이더 — 칸: 항목 1~12(올린 이미지·주소·대체 글·캡션·링크), 자동 넘김은 기본 끔', function (): void {
    $f = (new SliderBlock)->fields();
    T::same(['items', 'ratio', 'fit', 'caption_pos', 'caption_v', 'overlay', 'autoplay', 'interval', 'arrows', 'dots'], array_keys($f), '블록 칸');
    T::same(['list', 1, 12, 'image_tile'], [$f['items']['kind'], $f['items']['min'], $f['items']['max'], $f['items']['row']], '항목 목록');
    T::same(['src', 'upload', 'focus', 'alt', 'caption_title', 'caption', 'href'], array_keys($f['items']['item']), '항목 칸');
    T::same(['image', 'upload_image', 'enum', 'text', 'text', 'text', 'link'], array_column($f['items']['item'], 'kind'), '항목 칸 종류');
    T::same(['src', 'focus'], [$f['items']['item']['upload']['address'], $f['items']['item']['upload']['focus']], '올린 이미지 칸은 주소 칸·자르기 기준 칸과 한 묶음');
    T::same([false, false], [array_key_exists('optional', $f['items']['item']['upload']), array_key_exists('optional', $f['items']['item']['focus'])], '항목 칸은 늘 저장');
    T::same([false, '6', ['4', '6', '8'], true, true], [$f['autoplay']['default'], $f['interval']['default'], $f['interval']['values'], $f['arrows']['default'], $f['dots']['default']], '자동 넘김 끔·간격 6초·단추와 점 켬');
    T::same([array_keys(OverlayCaption::PLACES), OverlayCaption::LAYERS, ['caption_pos', 'overlay']], [$f['caption_v']['values'], $f['overlay']['values'], $f['overlay']['show_when']], '겹침 캡션 칸은 공용 부품 것');
    T::same(2, count($f['items']['default']), '새 블록은 빈 항목 둘');

    $v = FieldSanitizer::sanitizeAll($f, ['items' => array_fill(0, 15, g7b_sl_item(['src' => '/a.png'])), 'ratio' => 'huge', 'interval' => '5', 'autoplay' => 'yes']);
    T::same([12, 'wide', '6', false], [count($v['items']), $v['ratio'], $v['interval'], $v['autoplay']], '상한 12, 범위 밖 값은 기본값');
    T::same(1, count(FieldSanitizer::sanitizeAll($f, ['items' => []])['items']), '하한 1(빈 항목으로 채움)');
    $bad = FieldSanitizer::sanitizeAll($f, ['items' => [['src' => 'javascript:alert(1)', 'upload' => '/api/plugins/g7-builder/icons/'.str_repeat('a', 32).'.png', 'focus' => '10', 'href' => 'javascript:x', 'alt' => '<b>x</b>']]]);
    T::same(['', '', '5', ''], [$bad['items'][0]['src'], $bad['items'][0]['upload'], $bad['items'][0]['focus'], $bad['items'][0]['href']], '받지 않는 주소·참조·기준·링크는 비움');
    T::same(['items[0].src', 'items[0].href'], FieldSanitizer::rejectedLinks($f, ['items' => [['src' => 'javascript:alert(1)', 'href' => 'javascript:x']]]), '받지 않은 주소는 저장 안내에 뜸');
    T::same([substr(g7b_sl_ref('a'), strlen(ImageRef::PREFIX)), substr(g7b_sl_ref('b'), strlen(ImageRef::PREFIX))], ImageRef::collect(['items' => [g7b_sl_item(['upload' => g7b_sl_ref('a')]), g7b_sl_item(['upload' => g7b_sl_ref('b')])]]), '항목의 올린 이미지도 쓰임에 잡힘');
});

T::case('슬라이더 — 화면 데이터: 그림이 있는 항목만, 차례 번호, 올린 이미지는 picture 재료', function (): void {
    $v = g7b_sl_view(['items' => [
        g7b_sl_item(['upload' => g7b_sl_ref('a'), 'focus' => '3', 'src' => '/ignored.png', 'alt' => '첫 장', 'caption_title' => '제목', 'caption' => '설명', 'href' => '/boards/free']),
        g7b_sl_item(['alt' => '그림 없음']),
        g7b_sl_item(['src' => '/b.png', 'alt' => '둘째 장']),
        g7b_sl_item(['src' => 'javascript:alert(1)']),
    ]]);
    T::same([true, 2], [$v['has_slides'], $v['count']], '그림이 있는 항목 둘만');
    [$a, $b] = $v['slides'];
    T::same(['1 / 2', '2 / 2', false], [$a['label'], $b['label'], array_key_exists('n', $a)], '차례 번호');
    T::same([true, g7b_sl_ref('a'), '첫 장', true, '/boards/free'], [$a['has_picture'], $a['pic']['src'], $a['alt'], $a['has_link'], $a['href']], '올린 이미지가 주소보다 먼저');
    T::true(str_ends_with($a['pic']['square'], '-s3.webp') && $a['pic']['media'] === '(max-width: 767px)', '휴대폰은 자르기 기준 3의 정방형');
    T::same([false, '/b.png', '둘째 장', false, ''], [$b['has_picture'], $b['src'], $b['alt'], $b['has_link'], $b['href']], '주소 이미지');
    T::same(false, array_key_exists('pic', $b), '주소 이미지에는 picture 재료 없음');
    T::same(g7b_sl_ref('a'), $a['src'], '그림 주소 = 올린 이미지의 1280 벌(주소 칸 값이 아님)');
    T::same(['제목', '설명', true, true, false], [$a['caption_title'], $a['caption'], $a['has_caption_title'], $a['has_caption'], $a['overlay']], '아래 캡션(기본) — 겹침 상자 없음');
    T::same(false, array_key_exists('overlay_box_class', $a), '아래 캡션이면 겹침 재료가 없음');
    T::same([false, false, false], [$b['has_caption_title'], $b['has_caption'], $b['overlay']], '캡션 없는 항목');
    T::same(['첫 장', '둘째 장'], [$a['link_text'], $b['link_text']], '링크 이름 = 대체 글');
    T::same('제목', g7b_sl_view(['items' => [g7b_sl_item(['src' => '/a.png', 'caption_title' => '제목', 'href' => '/x'])]])['slides'][0]['link_text'], '대체 글이 없으면 캡션 제목');
    T::same('1 / 1', g7b_sl_view(['items' => [g7b_sl_item(['src' => '/a.png', 'href' => '/x'])]])['slides'][0]['link_text'], '둘 다 없으면 차례');

    foreach ([[], ['items' => []], ['items' => [g7b_sl_item(), g7b_sl_item(['src' => 'ftp://x/y.png'])]]] as $i => $props) {
        T::same(['wrap_class' => 'gbuilder:w-full', 'has_slides' => false], g7b_sl_view($props), '그림이 하나도 없으면 그리지 않음 #'.$i);
    }
    // values that did not go through the sanitizer: checked again when drawn
    $raw = (new SliderBlock)->view(['items' => [['src' => 'javascript:alert(1)', 'href' => 'javascript:x'], 'x', ['src' => '/ok.png', 'href' => 'javascript:x', 'alt' => ['a']]], 'ratio' => 5, 'interval' => 'x', 'autoplay' => 'yes']);
    T::same([1, '/ok.png', false, '', '', 6, false], [$raw['count'], $raw['slides'][0]['src'], $raw['slides'][0]['has_link'], $raw['slides'][0]['href'], $raw['slides'][0]['alt'], $raw['interval'], $raw['autoplay']], '출력 때 다시 검사');
    T::same(12, (new SliderBlock)->view(['items' => array_fill(0, 20, ['src' => '/a.png'])])['count'], '정제를 거치지 않아도 12장까지만');
    foreach (['yes', 1, 'true', null] as $i => $loose) {
        T::same(false, (new SliderBlock)->view(['items' => [['src' => '/a.png'], ['src' => '/b.png']], 'autoplay' => $loose])['autoplay'], '참(true)이 아닌 값으로는 자동 넘김이 켜지지 않음 #'.$i);
    }
    T::same(true, (new SliderBlock)->view(['items' => [['src' => '/a.png'], ['src' => '/b.png']], 'autoplay' => true])['autoplay'], '참이면 켜짐');
});

T::case('슬라이더 — 겹침 캡션은 공용 부품 그대로, 글이 없으면 상자도 없음', function (): void {
    $v = g7b_sl_view(['caption_pos' => 'overlay', 'caption_v' => 'top', 'overlay' => '80', 'items' => [
        g7b_sl_item(['src' => '/a.png', 'caption_title' => '제목', 'caption' => '설명']),
        g7b_sl_item(['src' => '/b.png']),
    ]]);
    $want = OverlayCaption::view('제목', '설명', 'top', '80');
    $a = $v['slides'][0];
    // the shared part as it is, plus room for the controls that sit on the picture (two slides: arrows and dots)
    $room = ' gbuilder:px-14 gbuilder:pb-12 gbuilder:max-md:pb-10';
    // … and, on phones (a small square picture), a long caption cut to a few lines instead of running out at the top
    T::same(array_replace($want, [
        'overlay_box_class' => $want['overlay_box_class'].$room,
        'ov_title_class' => $want['ov_title_class'].' gbuilder:max-md:line-clamp-3',
        'ov_body_class' => $want['ov_body_class'].' gbuilder:max-md:line-clamp-4',
    ]), array_intersect_key($a, $want), '겹침 캡션 화면 데이터 = 공용 부품 + 조작부 자리(옆·아래 여백) + 휴대폰 줄 수 제한');
    $noDots = g7b_sl_view(['caption_pos' => 'overlay', 'dots' => false, 'items' => [g7b_sl_item(['src' => '/a.png', 'caption' => 'c']), g7b_sl_item(['src' => '/b.png'])]])['slides'][0];
    $noArrows = g7b_sl_view(['caption_pos' => 'overlay', 'arrows' => false, 'items' => [g7b_sl_item(['src' => '/a.png', 'caption' => 'c']), g7b_sl_item(['src' => '/b.png'])]])['slides'][0];
    T::same([' gbuilder:px-14', ' gbuilder:pb-12 gbuilder:max-md:pb-10'],[substr($noDots['overlay_box_class'], strlen(OverlayCaption::view('', 'c', null, null)['overlay_box_class'])), substr($noArrows['overlay_box_class'], strlen(OverlayCaption::view('', 'c', null, null)['overlay_box_class']))], '점이 없으면 아래 여백 없음, 화살표가 없으면 옆 여백 없음');
    T::same(OverlayCaption::view('', 'c', null, null)['overlay_box_class'], g7b_sl_view(['caption_pos' => 'overlay', 'items' => [g7b_sl_item(['src' => '/a.png', 'caption' => 'c'])]])['slides'][0]['overlay_box_class'], '한 장이면 조작부가 없어 공용 부품 그대로');
    $image = BlockRegistry::defaults()->get('image')->view(FieldSanitizer::sanitizeAll(BlockRegistry::defaults()->get('image')->fields(), ['src' => '/a.png', 'caption_title' => 't', 'caption' => 'b', 'caption_pos' => 'overlay']));
    T::same(OverlayCaption::view('t', 'b', 'bottom', '60', 'gbuilder:rounded-lg'), array_intersect_key($image, $want), '이미지 블록의 겹침 캡션은 그대로(공용 부품은 바뀌지 않음 — 조작부 자리 없음)');
    T::same([false, false], [$a['has_caption_title'], $a['has_caption']], '겹침이면 아래 캡션은 없음');
    T::same(false, $v['slides'][1]['overlay'], '글이 없는 항목은 어두운 막도 없음');
    $loose = g7b_sl_view(['caption_pos' => 'overlay', 'caption_v' => 'x', 'overlay' => '99', 'items' => [g7b_sl_item(['src' => '/a.png', 'caption_title' => 't'])]])['slides'][0];
    T::same(array_intersect_key(OverlayCaption::view('t', '', null, null), ['overlay' => 1, 'overlay_box_class' => 1, 'has_ov_title' => 1, 'ov_title' => 1, 'has_ov_body' => 1]), array_intersect_key($loose, ['overlay' => 1, 'overlay_box_class' => 1, 'has_ov_title' => 1, 'ov_title' => 1, 'has_ov_body' => 1]), '범위 밖 자리·세기는 기본값');
});

T::case('슬라이더 — 비율·채우기·휴대폰 1:1, 단추·점·자동 넘김은 두 장부터', function (): void {
    $two = [g7b_sl_item(['src' => '/a.png']), g7b_sl_item(['src' => '/b.png'])];
    $v = g7b_sl_view(['items' => $two]);
    T::true(str_contains($v['frame_class'], 'gbuilder:aspect-video') && str_contains($v['frame_class'], 'gbuilder:max-md:aspect-square'), '기본 16:9, 휴대폰 1:1');
    T::true(str_contains($v['img_class'], 'gbuilder:object-cover'), '기본 채우기');
    foreach (['classic' => 'gbuilder:aspect-[4/3]', 'square' => 'gbuilder:aspect-square', 'cinema' => 'gbuilder:aspect-[21/9]'] as $ratio => $class) {
        T::true(str_contains(g7b_sl_view(['items' => $two, 'ratio' => $ratio])['frame_class'], $class), $ratio);
    }
    T::true(str_contains(g7b_sl_view(['items' => $two, 'fit' => 'contain'])['img_class'], 'gbuilder:object-contain'), '원본 비율');
    T::same([false, 6, true, true], [$v['autoplay'], $v['interval'], $v['arrows'], $v['dots']], '기본: 자동 넘김 끔, 단추·점 켬');
    $on = g7b_sl_view(['items' => $two, 'autoplay' => true, 'interval' => '4', 'arrows' => false, 'dots' => false]);
    T::same([true, 4, false, false], [$on['autoplay'], $on['interval'], $on['arrows'], $on['dots']], '켠 값');
    $one = g7b_sl_view(['items' => [g7b_sl_item(['src' => '/a.png'])], 'autoplay' => true]);
    T::same([false, false, false], [$one['autoplay'], $one['arrows'], $one['dots']], '한 장이면 넘길 것이 없음');
    T::true(str_contains($v['track_class'], 'gbuilder:snap-x') && str_contains($v['track_class'], 'gbuilder:overflow-x-auto'), '가로 스크롤 스냅');
    T::same(0, preg_match('/scroll-smooth|scroll-auto/', $v['track_class']), '부드러운 넘김은 스크립트가 넘길 때만 고른다(틀의 규칙으로 두면 자리 바꿈까지 움직임이 생김)');
    T::true(str_contains($v['slide_class'], 'gbuilder:snap-start') && str_contains($v['slide_class'], 'gbuilder:shrink-0') && str_contains($v['slide_class'], 'gbuilder:w-full'), '한 장이 틀 폭을 다 씀');
    T::same('gbuilder:w-full', $v['wrap_class'], '감싸개는 폭 제한 없음');
});

T::case('슬라이더 — 아래 캡션 글자 색은 섹션 배경 톤을 따르고, 조작부는 그림 위라 톤과 상관없이 같다', function (): void {
    $p = ['items' => [g7b_sl_item(['src' => '/a.png', 'caption' => 'c']), g7b_sl_item(['src' => '/b.png'])]];
    T::true(str_contains(g7b_sl_view($p, 'on-dark')['caption_class'], 'gbuilder:text-white'), '어두운 배경');
    T::true(str_contains(g7b_sl_view($p, 'on-light')['caption_class'], 'gbuilder:text-black'), '밝은 배경');
    T::true(str_contains(g7b_sl_view($p)['caption_class'], 'gbuilder:dark:text-gray-300'), '배경 없음: 어두운 모드 짝');
    T::true(str_contains(g7b_sl_view($p, 'other')['caption_class'], 'gbuilder:dark:text-gray-300'), '모르는 톤은 배경 없음처럼');
    $keys = ['ctl_class', 'btn_class', 'prev_class', 'next_class', 'btn_mark_class', 'dots_class', 'dot_class', 'dot_mark_class', 'dot_on_class'];
    T::same(array_intersect_key(g7b_sl_view($p), array_flip($keys)), array_intersect_key(g7b_sl_view($p, 'on-dark'), array_flip($keys)), '조작부 클래스는 톤과 무관');
    T::same(count($keys), count(array_intersect_key(g7b_sl_view($p, 'on-light'), array_flip($keys))), '조작부 클래스가 모두 있음');
});

T::case('슬라이더 — 조작부는 그림 안: 화살표는 좌우 끝 세로 가운데(누르는 곳 44px·보이는 원 40px), 점은 아래 가운데, 사진 위에서도 보이는 색', function (): void {
    $two = [g7b_sl_item(['src' => '/a.png']), g7b_sl_item(['src' => '/b.png'])];
    $v = g7b_sl_view(['items' => $two, 'ratio' => 'cinema']);
    $has = static fn (string $class, string ...$words): bool => array_diff($words, explode(' ', $class)) === [];
    // the layer of the controls is the picture's own box: the same shape as a slide's picture, on top of the track
    T::true($has($v['ctl_class'], 'gbuilder:pointer-events-none', 'gbuilder:absolute', 'gbuilder:inset-x-0', 'gbuilder:top-0', 'gbuilder:z-20', 'gbuilder:aspect-[21/9]', 'gbuilder:max-md:aspect-square'), '조작부 층 = 그림 상자와 같은 모양(휴대폰 1:1 포함), 빈 곳은 누름을 통과시킴');
    T::true($has($v['frame_class'], 'gbuilder:aspect-[21/9]', 'gbuilder:max-md:aspect-square'), '그림 상자와 같은 비율');
    T::true($has($v['btn_class'], 'gbuilder:pointer-events-auto', 'gbuilder:absolute', 'gbuilder:top-1/2', 'gbuilder:-translate-y-1/2', 'gbuilder:size-11', 'gbuilder:rounded-full', 'gbuilder:text-white', 'gbuilder:bg-transparent'), '화살표: 세로 가운데, 누르는 곳 44px, 흰 아이콘');
    T::true($has($v['btn_mark_class'], 'gbuilder:size-10', 'gbuilder:rounded-full', 'gbuilder:bg-[rgba(0,0,0,0.55)]'), '보이는 원 40px, 반투명 어두운 바탕');
    T::true($has($v['prev_class'], 'gbuilder:left-3', 'gbuilder:max-md:left-2') && $has($v['next_class'], 'gbuilder:right-3', 'gbuilder:max-md:right-2'), '모서리에서 여백을 둔 좌우 끝(휴대폰은 조금 좁게)');
    T::true($has($v['dots_class'], 'gbuilder:pointer-events-auto', 'gbuilder:absolute', 'gbuilder:bottom-2', 'gbuilder:left-1/2', 'gbuilder:-translate-x-1/2', 'gbuilder:flex-wrap', 'gbuilder:max-w-full'), '점 줄: 그림 안 아래 가운데, 많으면 줄을 바꿈(그림 밖으로 나가지 않음)');
    $edge = 'gbuilder:shadow-[0_0_0_1px_rgba(0,0,0,0.55),0_0_3px_rgba(0,0,0,0.7)]';
    T::true($has($v['dot_on_class'], 'gbuilder:rounded-full', 'gbuilder:bg-white', 'gbuilder:size-3.5', $edge) && $has($v['dot_mark_class'], 'gbuilder:rounded-full', 'gbuilder:bg-[rgba(255,255,255,0.55)]', 'gbuilder:size-2', $edge), '점: 흰색 + 가는 어두운 테와 옅은 그림자(밝은 그림 위에서도 보임), 지금 장은 꽉 찬 흰색이고 더 큼(색과 크기 둘 다로 구분)');
    T::true($has($v['dot_class'], 'gbuilder:size-6'), '점의 누르는 곳 24px');
    foreach (['btn_class', 'dot_class'] as $k) {
        T::true($has($v[$k], 'gbuilder:focus-visible:outline-2', 'gbuilder:focus-visible:outline-white') && str_contains($v[$k], 'gbuilder:focus-visible:shadow-[0_0_0_4px_rgba(0,0,0,'), $k.': 초점 틀은 흰 선 + 어두운 테(어떤 사진 위에서도 보임)');
    }
    T::same([false, false], [array_key_exists('bar_class', $v), str_contains(json_encode($v), 'border-gray-400')], '그림 아래 단추 줄과 그 색은 없음');
    T::true($has($v['clone_class'], 'gbuilder:w-full', 'gbuilder:shrink-0', 'gbuilder:snap-start'), '복제 장 상자는 한 장 자리');
    T::true($has($v['card_class'], 'gbuilder:relative', 'gbuilder:isolate', 'gbuilder:overflow-hidden'), '카드: 조작부 층을 카드 안에 가둠(사이트의 붙박이 머리줄 위로 올라가지 않음)');
    // every class of the controls has its rule in the built style sheet
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    foreach (array_unique(explode(' ', implode(' ', array_intersect_key($v, array_flip(['ctl_class', 'btn_class', 'prev_class', 'next_class', 'btn_mark_class', 'dots_class', 'dot_class', 'dot_mark_class', 'dot_on_class', 'clone_class']))).' gbuilder:px-14 gbuilder:pb-12 gbuilder:max-md:pb-10 gbuilder:max-md:line-clamp-3 gbuilder:max-md:line-clamp-4 gbuilder:isolate')) as $class) {
        if ($class === 'gbuilder:group') {
            continue;
        }
        // the whole class name as the style sheet writes it (with its `max-md:`, `focus-visible:` … part), then the end of the name
        $selector = '.'.preg_replace('/[^A-Za-z0-9_-]/', '\\\\$0', $class);
        T::same(1, preg_match('/'.preg_quote($selector, '/').'[{ ,:]/', $css), '스타일 규칙 있음: '.$class);
    }
});

T::case('슬라이더 — 섹션 안: 첫 섹션 첫 장만 곧바로, sizes 는 섹션 폭으로, 전체 폭은 창 끝까지 사각', function (): void {
    $registry = BlockRegistry::defaults();
    $slider = ['id' => 'b1', 'type' => 'slider', 'props' => ['items' => [
        g7b_sl_item(['upload' => g7b_sl_ref('a'), 'caption' => 'c']), g7b_sl_item(['src' => '/b.png']), g7b_sl_item(['upload' => g7b_sl_ref('b')]),
    ]]];
    $section = static fn (string $id, string $width, array $blocks): array => ['id' => $id, 'settings' => ['width' => $width, 'padding' => 'md', 'background' => ''], 'columns' => [['id' => $id.'c1', 'blocks' => $blocks]]];
    $build = static function (array $sections) use ($registry): array {
        $config = (new PageSanitizer($registry))->sanitize(['_meta' => ['version' => 2], 'sections' => $sections])->config;

        return (new PageViewBuilder($registry))->build($config, 1)['sections'];
    };
    $full = $build([$section('s1', 'full', [$slider])])[0]['cols'][0]['blocks'][0];
    [$a, $b, $c] = $full['slides'];
    T::same(['eager', 'high', '100vw'], [$a['loading'], $a['priority'], $a['pic']['sizes']], '첫 장: 곧바로·높은 우선순위');
    T::same(['lazy', 'auto'], [$c['loading'], $c['priority']], '나머지 올린 장은 늦게');
    T::same([false, false], [array_key_exists('loading', $a['pic']), array_key_exists('priority', $a['pic'])], 'how a slide is asked for stands in one place, on the slide');
    T::same(['eager', 'lazy', 'lazy'], [$a['loading'], $b['loading'], $c['loading']], '장마다 불러오기 방식(주소 이미지 포함)');
    T::true(str_contains($full['card_class'], PageViewBuilder::SQUARE), '전체 폭: 틀 바깥 모서리 사각');
    T::same(false, str_contains($full['wrap_class'], 'gbuilder-fb'), '전체 폭: 틀은 창 끝까지(감싸개 여백 없음)');
    T::true(str_contains($full['caption_class'], 'gbuilder-fb'), '전체 폭: 아래 캡션은 옆 여백');
    T::same(false, str_contains($full['ctl_class'].$full['btn_class'].$full['dots_class'], 'gbuilder-fb'), '전체 폭: 조작부는 그림 안이라 옆 여백 없음');

    $outer = $build([$section('s1', 'outer', [['id' => 't', 'type' => 'image', 'props' => ['src' => '/first.png']], $slider]), $section('s2', 'outer', [$slider])]);
    $after = $outer[0]['cols'][0]['blocks'][1];
    // sizes: page side gutters (and column gaps) taken off below the maximum width
    T::same(['lazy', '(min-width: 1280px) 1216px, calc(100vw - 64px)'], [$after['slides'][0]['loading'], $after['slides'][0]['pic']['sizes']], '앞에 그림이 있으면 첫 장도 늦게, 와이드 폭');
    T::same('lazy', $outer[1]['cols'][0]['blocks'][0]['slides'][0]['loading'], '둘째 섹션의 슬라이더는 늦게');
    T::same([false, false], [str_contains($after['card_class'], PageViewBuilder::SQUARE), str_contains(json_encode($after), 'gbuilder-fb')], '와이드 섹션은 그대로');

    // a slider that holds the first picture: an uploaded picture after it is not the first one
    $then = $build([$section('s1', 'full', [$slider, ['id' => 'i', 'type' => 'image', 'props' => ['upload' => g7b_sl_ref('c')]]])])[0]['cols'][0]['blocks'][1];
    T::same('lazy', $then['pic']['loading'], '슬라이더 뒤의 올린 그림');
    T::same(['high', 'auto', 'auto'], [$a['priority'], $b['priority'], $c['priority']], '장마다 우선순위(첫 장만 높음)');

    // the first slide is a picture by address: that one at once with high priority, no uploaded picture after it
    $byAddress = ['id' => 'b2', 'type' => 'slider', 'props' => ['items' => [g7b_sl_item(['src' => '/first.png']), g7b_sl_item(['upload' => g7b_sl_ref('a')])]]];
    $blocks = $build([$section('s1', 'outer', [$byAddress, ['id' => 'i', 'type' => 'image', 'props' => ['upload' => g7b_sl_ref('c')]]])])[0]['cols'][0]['blocks'];
    T::same(['eager', 'high', 'lazy', 'lazy'], [$blocks[0]['slides'][0]['loading'], $blocks[0]['slides'][0]['priority'], $blocks[0]['slides'][1]['loading'], $blocks[1]['pic']['loading']], '주소 이미지가 첫 장인 슬라이더');

    // a slider without any picture does not take the place of the first one
    $none = ['id' => 'b3', 'type' => 'slider', 'props' => ['items' => [g7b_sl_item(['alt' => '그림 없음'])]]];
    $blocks = $build([$section('s1', 'outer', [$none, ['id' => 'i', 'type' => 'image', 'props' => ['upload' => g7b_sl_ref('c')]]])])[0]['cols'][0]['blocks'];
    T::same([false, 'eager'], [$blocks[0]['has_slides'], $blocks[1]['pic']['loading']], '그림 없는 슬라이더 뒤의 올린 그림은 첫 그림');

    // a section of two columns: sizes by the column
    $two = ['id' => 's1', 'settings' => ['width' => 'outer', 'padding' => 'md', 'background' => ''], 'columns' => [['id' => 'c1', 'blocks' => [$slider]], ['id' => 'c2', 'blocks' => []]]];
    T::same('(min-width: 1280px) 596px, calc((100vw - 88px) / 2)', $build([$two])[0]['cols'][0]['blocks'][0]['slides'][0]['pic']['sizes'], '2열: 열 폭');
});

T::case('슬라이더 — 정제를 거치지 않은 값의 끝: 숫자 간격, 빈 항목이 섞인 13개 이상', function (): void {
    $block = new SliderBlock;
    T::same(6, $block->view(['items' => [['src' => '/a.png'], ['src' => '/b.png']], 'interval' => 4])['interval'], '숫자로 온 간격은 받지 않음(글자 값만)');
    T::same(4, $block->view(['items' => [['src' => '/a.png'], ['src' => '/b.png']], 'interval' => '4'])['interval'], '글자 값 4');
    $items = [];
    for ($i = 0; $i < 20; $i++) {
        $items[] = $i % 2 === 0 ? ['alt' => '그림 없음 '.$i] : ['src' => '/p'.$i.'.png'];
    }
    $v = $block->view(['items' => $items]);
    T::same([10, '/p1.png', '/p19.png', '10 / 10'], [$v['count'], $v['slides'][0]['src'], $v['slides'][9]['src'], $v['slides'][9]['label']], '빈 항목은 건너뛰고 그림 있는 것만 셈');
    $many = array_merge([['alt' => 'x'], ['alt' => 'y']], array_map(static fn (int $i): array => ['src' => '/q'.$i.'.png'], range(1, 14)));
    $v = $block->view(['items' => $many]);
    T::same([12, '/q1.png', '/q12.png'], [$v['count'], $v['slides'][0]['src'], $v['slides'][11]['src']], '앞의 빈 항목은 상한에 세지 않고, 그림 12장에서 멈춤');
});

T::case('레이아웃 — 슬라이드는 g7-builder.Slider 의 자식 목록(봇은 모든 장을 차례로), 올린 이미지는 Picture', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['resources/extensions/home.json', 'resources/extensions/page-show.json'] as $file) {
        $tree = json_decode((string) file_get_contents($root.'/'.$file), true, 64, JSON_THROW_ON_ERROR);
        $nodes = g7b_ts_node($tree, 'gbuilder-slider');
        T::same(1, count($nodes), $file.': Slider 노드 하나');
        $s = $nodes[0];
        T::same(['composite', 'g7-builder.Slider', "{{blk.type === 'slider' && blk.has_slides === true}}"], [$s['type'], $s['name'], $s['if']], $file.': 노드');
        T::same(['{{blk.count}}', '{{blk.autoplay === true}}', '{{blk.interval}}', '{{blk.arrows === true}}', '{{blk.dots === true}}'], [$s['props']['count'], $s['props']['autoplay'], $s['props']['interval'], $s['props']['arrows'], $s['props']['dots']], $file.': 동작 값은 화면 데이터에서');
        foreach (['src', 'href', 'height', 'width', 'alt', 'style', 'title'] as $attr) {
            T::same(false, array_key_exists($attr, $s['props']), $file.': Slider prop 에 '.$attr.' 없음');
        }
        // the controls sit on the picture: their classes, and no pause button (so no label for one)
        T::same(['{{blk.ctl_class}}', '{{blk.btn_class}}', '{{blk.prev_class}}', '{{blk.next_class}}', '{{blk.btn_mark_class}}', '{{blk.dots_class}}', '{{blk.dot_class}}', '{{blk.dot_mark_class}}', '{{blk.dot_on_class}}', '{{blk.clone_class}}'], [
            $s['props']['ctlClass'] ?? null, $s['props']['buttonClass'] ?? null, $s['props']['prevClass'] ?? null, $s['props']['nextClass'] ?? null, $s['props']['buttonMarkClass'] ?? null,
            $s['props']['dotsClass'] ?? null, $s['props']['dotClass'] ?? null, $s['props']['dotMarkClass'] ?? null, $s['props']['dotOnClass'] ?? null, $s['props']['cloneClass'] ?? null,
        ], $file.': 조작부·복제 장 클래스는 화면 데이터에서');
        T::same([false, false, false], [array_key_exists('pauseLabel', $s['props']), array_key_exists('resumeLabel', $s['props']), array_key_exists('barClass', $s['props'])], $file.': 멈춤 단추·아래 단추 줄 없음');
        T::same(['$t:g7-builder.page.prev', '$t:g7-builder.page.next', '$t:g7-builder.page.go_to', '$t:g7-builder.page.nth'], [$s['props']['prevLabel'], $s['props']['nextLabel'], $s['props']['goToLabel'], $s['props']['nthLabel'] ?? null], $file.': 단추·점의 이름');
        T::same(1, count($s['children']), $file.': 자식 = 슬라이드 반복 하나(복제 장은 레이아웃에 없음)');
        $slide = $s['children'][0];
        T::same(['Div', '{{blk.slides ?? []}}', 'sl', 'group', 'slide', '{{sl.label}}'], [$slide['name'], $slide['iteration']['source'], $slide['iteration']['item_var'], $slide['props']['role'], $slide['props']['aria-roledescription'], $slide['props']['aria-label']], $file.': 슬라이드(차례 이름)');
        [$frame, $title, $caption] = $slide['children'];
        T::same(['{{sl.has_caption_title === true}}', '{{sl.caption_title}}', '{{sl.has_caption === true}}', '{{sl.caption}}'], [$title['if'], $title['text'], $caption['if'], $caption['text']], $file.': 아래 캡션');
        [$img, $pic, $over, $link] = $frame['children'];
        T::same(['Img', '{{sl.has_picture !== true}}', '{{sl.src}}', '{{sl.alt}}', "{{sl.loading ?? 'lazy'}}", "{{sl.priority ?? 'auto'}}"], [$img['name'], $img['if'], $img['props']['src'], $img['props']['alt'], $img['props']['loading'], $img['props']['fetchPriority']], $file.': 주소 이미지');
        T::same(['$t:g7-builder.page.slides', '{{blk.live_class}}'], [$s['props']['trackLabel'], $s['props']['liveClass']], $file.': 틀 이름·알림 자리 클래스');
        T::same(['g7-builder.Picture', '{{sl.has_picture === true}}', "{{sl.pic?.square ?? ''}}", "{{sl.pic?.src ?? ''}}", '{{sl.alt}}', "{{sl.loading ?? 'lazy'}}", "{{sl.priority ?? 'auto'}}"], [
            $pic['name'], $pic['if'], $pic['props']['square'], $pic['children'][0]['props']['src'], $pic['children'][0]['props']['alt'], $pic['children'][0]['props']['loading'], $pic['children'][0]['props']['fetchPriority'],
        ], $file.': 올린 이미지');
        T::same(['{{sl.overlay === true}}', '{{sl.overlay_box_class}}', '{{sl.ov_title}}', '{{sl.ov_body}}'], [$over['if'], $over['props']['className'], $over['children'][0]['text'], $over['children'][1]['text']], $file.': 겹침 캡션');
        T::same(['A', '{{sl.has_link === true}}', '{{sl.href}}', '{{sl.link_text}}'], [$link['name'], $link['if'], $link['props']['href'], $link['text']], $file.': 링크(이름 있음)');
    }
});

/*
 * The two script cases below only pin the lines the behaviour hangs on (there is no script runtime in these tests):
 * that the component is registered and that its guards are there. Whether the slider really moves, pauses and stays
 * still is checked in a browser.
 */
T::case('화면 스크립트 — Slider: 단추·점·키보드, 끝에서 이어 돌기, 자동 넘김은 켰을 때만(멈춤 단추 없음), 움직임 줄이기면 없음', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['resources/js/main.js', 'dist/js/plugin.iife.js'] as $file) {
        $src = (string) file_get_contents($root.'/'.$file);
        $slider = substr($src, (int) strpos($src, 'function Slider(props) {'), (int) strpos($src, 'function register() {') - (int) strpos($src, 'function Slider(props) {'));
        T::true(str_contains($src, "registry.registerExtensionComponent(SLIDER, Slider, { name: SLIDER, type: 'composite' });"), $file.': 등록');
        T::true(str_contains($slider, "'aria-roledescription': 'carousel',") && str_contains($slider, "'aria-current': i === current ? 'true' : undefined,"), $file.': 틀·점의 이름');
        T::true(str_contains($slider, "var auto = props.autoplay === true && count > 1;"), $file.': 자동 넘김은 켠 값이 참이고 두 장 이상일 때만');
        T::true(str_contains($slider, 'if (!auto || stopped[0] || reduced[0] || !shown[0]) {'), $file.': 방문자가 넘겼거나·움직임 줄이기거나·탭이 가려져 있으면 타이머를 만들지 않음');
        T::true(str_contains($slider, 'if (held.current.pointer || held.current.focus || document.hidden || move.current.aim >= 0) {'), $file.': 마우스를 올리거나 초점이 안에 있거나 화면이 가려지거나 넘어가는 중이면 넘기지 않음');
        // no pause button: nothing draws one and no label for one is read
        T::same(0, substr_count($slider, 'pause') + substr_count($slider, 'resume') + substr_count($slider, 'Pause') + substr_count($slider, 'Resume'), $file.': 멈춤·다시 시작 단추 없음');
        T::same([false, false], [str_contains($src, "pause: 'M6 5h4v14H6zm8 0h4v14h-4z'"), str_contains($src, 'gbuilder-slider-pause')], $file.': 멈춤 단추의 그림·표식도 없음');
        T::true(str_contains($slider, "window.matchMedia('(prefers-reduced-motion: reduce)')") && str_contains($slider, "behavior: animated && !reduced[0] ? 'smooth' : 'auto'"), $file.': 움직임 줄이기: 넘김 움직임 없음');
        T::true(str_contains($slider, "if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {"), $file.': 키보드 좌우');
        // multi-line pieces are looked for as they are or as the build leaves them (g7b_js_has / g7b_js_pos)
        $mods = g7b_js_pos($slider, "if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {\n                        return;");
        T::true($mods !== false && $mods < strpos($slider, "if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {"), $file.': 수정 키와 함께 누른 화살표는 브라우저에 맡김');
        T::true(g7b_js_has($slider, 'if (auto && !stopped[0]) {'."\n".'                stopped[1](true);'), $file.': 방문자가 넘기면 자동 넘김이 끝남');
        T::same([1, 1, 1], [substr_count($slider, 'byReader(step(delta));'), substr_count($slider, 'byReader(goTo(n));'), substr_count($slider, "byReader(step(event.key === 'ArrowLeft' ? -1 : 1));")], $file.': 방문자의 넘김 = 화살표 단추·점·화살표 키');
        T::true(str_contains($slider, "if (event.pointerType === 'mouse') {") && str_contains($slider, 'onTouchStart: function (event) {') && str_contains($slider, 'track.current.contains(event.target)'), $file.': 마우스만 「올린 동안 대기」, 슬라이드를 손가락으로 건드리면 멈춤');
        T::true(str_contains($slider, "'aria-live': 'polite', 'aria-atomic': 'true', 'data-testid': 'gbuilder-slider-said' }, said[0])") && str_contains($slider, "said[1]((n + 1) + ' / ' + count);"), $file.': 방문자가 넘긴 자리를 따로 알림');
        T::same(1, substr_count($slider, "'aria-live':"), $file.': 알림 자리는 하나(트랙은 알림 영역이 아님)');
        T::true(g7b_js_has($slider, "role: 'group',\n                'aria-label': sliderText(props.trackLabel, 'Slides'),"), $file.': 초점을 받는 틀에 역할·이름');
        T::true(str_contains($slider, "return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);"), $file.': 움직임 줄이기를 첫 그림부터 읽음');
        T::true(str_contains($slider, 'tabIndex: 0,') && str_contains($slider, 'props.children'), $file.': 틀은 키보드로 닿고, 슬라이드는 레이아웃이 준 자식 그대로');
        T::same(1, substr_count($slider, '}, seconds * 1000);'), $file.': 자동 넘김 타이머는 한 곳(고른 간격)');
        T::true(str_contains($slider, 'window.clearInterval(timer);') && str_contains($slider, "el.removeEventListener('scroll', onScroll);"), $file.': 떠날 때 타이머·듣기를 치움');
        // going round: a copy of the last slide before the first and of the first after the last, made here only
        T::true(str_contains($slider, 'source.cloneNode(true)') && str_contains($slider, "box.setAttribute('inert', '');") && str_contains($slider, "'aria-hidden': 'true',"), $file.': 복제 장은 스크립트가 만들고, 읽기 트리와 초점에서 뺌');
        T::true(str_contains($slider, "copy.removeAttribute('id');") && str_contains($slider, "marked[i].removeAttribute('id');"), $file.': 복제 장에는 id 가 없음(겹치지 않음)');
        T::true(str_contains($slider, "pictures[i].setAttribute('loading', 'lazy');") && str_contains($slider, "pictures[i].removeAttribute('fetchpriority');"), $file.': 복제 장의 그림은 늦게·보통 우선순위로(같은 주소라 새로 받지 않음)');
        T::true(str_contains($slider, 'el.scrollLeft + count * w') && str_contains($slider, 'el.scrollLeft - count * w'), $file.': 복제 장에 닿으면 같은 그림의 실제 장으로, 밀린 만큼 그대로 자리만 바꿈');
        T::same(0, substr_count($slider, "behavior: 'instant'"), $file.': 자리 바꿈은 움직임 없는 기본 스크롤(옛 브라우저가 모르는 값 안 씀)');
        T::true(str_contains($slider, 'm.pending = (m.pending + delta) % count;') && str_contains($slider, 'if (m.pending !== 0) {'), $file.': 끝 너머로 누른 것은 기다렸다 자리 바꿈 뒤 한 장씩(한 바퀴를 넘겨 쌓이지 않음)');
        T::true(str_contains($slider, "document.addEventListener('visibilitychange', onShown);") && str_contains($slider, "document.removeEventListener('visibilitychange', onShown);"), $file.': 탭이 가려졌다 돌아오면 타이머를 새로 시작(한꺼번에 넘어가지 않음)');
        T::true(str_contains($slider, "el.addEventListener('scrollend', onEnd);") && str_contains($slider, "el.removeEventListener('scrollend', onEnd);") && str_contains($slider, '}, SLIDER_SETTLE_MS);') && str_contains($slider, 'window.clearTimeout(move.current.timer);'), $file.': 넘김이 끝난 때 = scrollend, 없으면 스크롤이 멎은 뒤(떠날 때 치움)');
        T::true(str_contains($slider, 'React.useLayoutEffect(function () {') && strpos($slider, 'React.useLayoutEffect(function () {') < strpos($slider, 'if (count < 1) {'), $file.': 복제 장은 첫 그림 전에 넣음(훅은 이른 반환보다 앞)');
        T::true(str_contains($slider, 'var wanted = !!el && !!boxes[0] && !!boxes[1] && count >= 2 && slides.length === count;'), $file.': 복제 장은 두 장 이상이고 슬라이드가 틀의 자식 그대로일 때만');
        T::true(str_contains($slider, 'if (from === made.current || move.current.aim >= 0) {') && str_contains($slider, "var nodes = slide.querySelectorAll('img, source, a');"), $file.': 첫·마지막 장이 보여 주는 것이 달라지면 복제 장을 다시 만듦(넘어가는 중에는 미룸)');
        T::true(strpos($slider, 'empty(boxes[0]);') < strpos($slider, 'fill(boxes[0], slides[count - 1]);'), $file.': 다시 만들 때 먼저 비움(겹쳐 쌓이지 않음)');
        // a press right after the reader swiped onto a copy: off the copy first, then one slide on — never back across the whole track
        T::same(3, substr_count($slider, "relocate();"), $file.': 자리 바꿈은 세 곳에서(멎었을 때·화살표·점)');
        T::true(g7b_js_has($slider, "if (copies.current) {\n                    return -1;\n                }\n                // no copies"), $file.': 반대쪽 끝으로 곧장 가는 것은 복제 장이 없을 때만');
        T::true(str_contains($slider, 'var to = (m.aim >= 0 ? m.aim : placeNow()) + delta;'), $file.': 넘어가는 중에 누르면 가던 자리에서 셈');
        T::true(str_contains($slider, 'if (touching.current) {') && str_contains($slider, 'm.tries < 3'), $file.': 손가락이 닿아 있거나 넘김이 덜 끝났으면 자리 바꿈을 미룸');
        T::true(str_contains($slider, 'el.clientWidth === width.current') && str_contains($slider, 'watch.observe(el);'), $file.': 폭이 바뀌면(숨겨졌다 보일 때 포함) 보던 장으로 되돌림');
        T::true(str_contains($slider, "stops[i].setAttribute('tabindex', '-1');"), $file.': 복제 장 안의 링크는 탭 순서에서 뺌(inert 를 모르는 브라우저)');
        T::true(str_contains($slider, "if (event.key === 'Escape') {") && str_contains($slider, 'track.current.focus({ preventScroll: true });'), $file.': Esc 로 자동 넘김 끝냄, 화살표 키 때 장 안의 초점은 틀로');
        T::true(str_contains($slider, 'if (m.aim < 0 && !ours && Date.now() - m.own > SLIDER_OWN_MS) {') && str_contains($slider, "if (event.pointerType === 'pen' &&"), $file.': 방문자가 굴린 스크롤(휠·트랙패드)과 펜도 자동 넘김을 끝냄');
        T::true(str_contains($slider, 'var ours = m.put >= 0 && Math.abs(el.scrollLeft - m.put) < 2;') && g7b_js_has($slider, "if (Math.abs(el.scrollLeft - left) >= 1) {\n                // (already there: no scroll event will follow, and one still on its way keeps its mark)\n                m.put = left;") && g7b_js_has($slider, "m.put = -1;\n                if (ours) {"), $file.': 스스로 한 자리 바꿈은 늦게 와도 간 자리로 알아봄(방문자의 스크롤로 보지 않음)');
        T::same(4, substr_count($slider, 'jump(') - 1, $file.': 한 번에 가는 자리 바꿈 네 곳(복제 장에서 나옴 2 + 보던 장으로 + 첫 배치) 모두 같은 길');
        T::true(str_contains($slider, 'scrollToPlace(to, !wrapped);'), $file.': 복제 장이 없을 때 끝에서 반대쪽으로는 한 번에(거슬러 달리지 않음)');
        T::same(0, substr_count($slider, 'innerHTML') + substr_count($slider, '.style'), $file.': HTML 글자·인라인 style 없음');
        T::true(str_contains($slider, "nth.replace('%n', String(i + 1))"), $file.': 점의 이름 = 「n번째 장」');
    }
    foreach (['ko' => '%n번째 장', 'en' => 'Slide %n'] as $lang => $text) {
        $words = json_decode((string) file_get_contents($root.'/resources/lang/'.$lang.'.json'), true);
        T::same([$text, false, false], [$words['page']['nth'] ?? null, array_key_exists('pause', $words['page']), array_key_exists('resume', $words['page'])], $lang.': 점 이름 문구 있음, 멈춤·다시 시작 문구 없음');
        T::same(0, preg_match('/멈춤 단추|pause button/i', (string) ($words['admin']['slider_autoplay_note'] ?? 'pause button')), $lang.': 관리자 자동 넘김 안내에 멈춤 단추 말 없음');
    }
});

T::case('화면 스크립트 — setImage: 슬라이드 항목에는 자리(at)와 함께, 그 항목의 올리기 표식일 때만', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/main.js');
    T::true(str_contains($src, "var inItem = p.at !== undefined && p.at !== null && p.at !== '';"), '자리 값이 있으면 항목');
    T::true(str_contains($src, 'if (inItem && (at !== Math.floor(at) || at < 0)) {'), '자리는 0 이상의 정수');
    T::true(str_contains($src, "if (local.gbImgBusy !== p.block + ':' + p.field + (inItem ? ':' + at : '')) {"), '올리기 표식이 그 블록·칸·자리일 때만');
    T::true(str_contains($src, 'if (!Array.isArray(props.items) || !props.items[at]) {'), '그 자리에 항목이 없으면 아무것도 안 함');
});

T::case('관리자 칸 — 슬라이드 줄: 그림 칸(누르면 올림)·주소·대체 글·고르기·자르기 기준·캡션·링크·위·아래·삭제', function (): void {
    $tree = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/layouts/admin/builder_page.json'), true, 64, JSON_THROW_ON_ERROR);
    $t = 'gbuilder-admin-f-slider-items';
    $row = g7b_one_node($tree, $t.'-item-{{ii + 1}}');
    T::same(['{{(blk.props?.items ?? [])}}', 'it', 'ii'], [$row['iteration']['source'], $row['iteration']['item_var'], $row['iteration']['index_var']], '항목 반복');
    $file = g7b_one_node($tree, $t.'-upload-{{ii + 1}}-file-{{ci + 1}}-{{bi + 1}}');
    T::same(['file', '.png,.webp,.jpg,.jpeg'], [$file['props']['type'], $file['props']['accept']], '그림 칸 = 파일 입력');
    $seq = $file['actions'][0]['actions'];
    T::same(["{{(blk.id + ':upload:' + ii)}}", '/api/plugins/g7-builder/admin/images', 'POST'], [$seq[0]['params']['gbImgBusy'], $seq[2]['target'], $seq[2]['params']['method']], '올리기: 그 항목의 표식 → 이미지 올리기 API');
    T::same(['handler' => 'g7-builder.uploadStart', 'params' => ['kind' => 'Img', 'file' => '{{$event.target.files[0]}}']], $seq[1], 'the picked file is noted before the upload');
    $set = $seq[2]['onSuccess'][0];
    T::same(['g7-builder.setImage', '{{blk.id}}', 'upload', '{{ii}}', '{{response.data.url}}', '{{$event.target.files[0]}}'], [$set['handler'], $set['params']['block'], $set['params']['field'], $set['params']['at'], $set['params']['url'], $set['params']['file'] ?? null], '받은 참조를 그 항목에');
    $done = ['kind' => 'Img', 'key' => "{{(blk.id + ':upload:' + ii)}}", 'file' => '{{$event.target.files[0]}}'];
    T::same([$done, $done + ['msg' => '{{error.message}}']], [$seq[2]['onSuccess'][1]['params'] ?? null, $seq[2]['onError'][0]['params'] ?? null], 'the end of this upload: its own mark only, with the reason after a refused file');
    foreach (['src' => 2048, 'alt' => 120, 'caption_title' => 60, 'caption' => 120, 'href' => 2048] as $sub => $max) {
        $input = g7b_one_node($tree, $t.'-'.$sub.'-{{ii + 1}}');
        T::same(['Input', $max, "{{it.{$sub} ?? ''}}"], [$input['name'], $input['props']['maxLength'], $input['props']['value']], $sub.' 입력');
        T::true(is_string($input['props']['aria-label'] ?? null) && $input['props']['aria-label'] !== '', $sub.' 입력의 이름');
    }
    $pick = g7b_one_node($tree, $t.'-pick-{{ii + 1}}-{{ci + 1}}-{{bi + 1}}');
    $g = $pick['actions'][0]['actions'][0]['params']['gbImg'];
    T::same(['upload', '{{ii}}', '{{ci}}', '{{bi}}'], [$g['f'], $g['i'], $g['c'], $g['b']], '고르기 창에 블록·항목 자리를 넘김');
    foreach ([1, 5, 9] as $f) {
        $focus = g7b_one_node($tree, $t.'-focus-{{ii + 1}}-'.$f);
        T::same(['Button', '$t:g7-builder.admin.focus.'.$f], [$focus['name'], $focus['props']['aria-label']], "자르기 기준 {$f}: 단추");
        T::true(str_contains($focus['props']['aria-pressed'], "Number(it.focus ?? 5) === {$f}"), "자르기 기준 {$f}: 고른 곳이 눌림");
        T::true(str_contains($focus['props']['className'], 'gbuilder:col-start-'.(3 + ($f - 1) % 3).' gbuilder:row-start-'.(8 + intdiv($f - 1, 3)).' gbuilder:@md:row-start-'.(1 + intdiv($f - 1, 3))), "자르기 기준 {$f}: 3×3 자리(좁으면 위·아래·삭제 줄 아래, 넓으면 첫 세 줄 끝)");
        T::true(str_contains($focus['props']['disabled'], 'has_square === true') && str_contains($focus['props']['title'], 'focus_off.none') && str_contains($focus['props']['title'], 'focus_off.small'), "자르기 기준 {$f}: 정방형 벌이 없으면 흐림 + 이유");
        T::true(str_contains($focus['actions'][0]['params']['sections'], "focus: '{$f}'"), "자르기 기준 {$f}: 누르면 그 항목의 기준을 바꿈");
    }
    foreach (['up' => '↑', 'down' => '↓'] as $k => $text) {
        $b = g7b_one_node($tree, $t.'-'.$k.'-{{ii + 1}}');
        T::true($b['text'] === $text && str_contains($b['props']['disabled'], '(_local.gbImgBusy ?? null) !== null') && str_contains($b['props']['aria-label'], '_off.'), $k.': 쓸 수 없으면 흐림 + 이유');
    }
    T::true(str_contains(g7b_one_node($tree, $t.'-remove-{{ii + 1}}')['props']['disabled'], '.length <= 1'), '한 장 남으면 삭제 흐림');
    T::true(str_contains(g7b_one_node($tree, $t.'-add')['props']['disabled'], '.length >= 12'), '12장이면 추가 흐림');
    $missing = g7b_one_node($tree, $t.'-alt-{{ii + 1}}-missing');
    T::true(str_contains($missing['if'], "String(it.alt ?? '').trim() === ''") && $missing['text'] === '$t:g7-builder.admin.slider_alt_missing', '그림이 있는데 대체 글이 비면 경고');
    T::same(['alert', '{{_local.gbImgErr?.msg}}'], [g7b_one_node($tree, $t.'-upload-{{ii + 1}}-error')['props']['role'], g7b_one_node($tree, $t.'-upload-{{ii + 1}}-error')['text']], '올리기 거부는 그 줄 아래 한 줄');
    // "pick" of a block's own picture always sends item place -1 (so the place of a slide picked before does not stay)
    foreach (['image-upload', 'hero-bg_upload'] as $cell) {
        $blockPick = g7b_one_node($tree, 'gbuilder-admin-f-'.$cell.'-pick-{{ci + 1}}-{{bi + 1}}');
        T::same(-1, $blockPick['actions'][0]['actions'][0]['params']['gbImg']['i'] ?? null, $cell.': 블록 칸의 고르기는 항목 자리 -1');
    }
    // the picking dialog changes the item at that place, or the block's own field without one
    $json = (string) json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::true(str_contains($json, 'Number(_global.gbImg?.i ?? -1) >= 0 ? {...b.props, items: (b.props?.items ?? []).map((x, n) => n === Number(_global.gbImg?.i) ? {...x, upload: im.url} : x)}'), '고르기 창: 항목 자리');
});

T::case('page-import — 이 사이트에 없는 올린 이미지 참조는 비우고 알린다(주소가 있으면 주소가 쓰인다), 있는 참조는 그대로', function (): void {
    $here = '/api/plugins/g7-builder/images/'.str_repeat('a', 32).'-800x600.webp';
    $gone = '/api/plugins/g7-builder/images/'.str_repeat('b', 32).'-800x600.webp';
    $images = new class implements Plugins\G7\Builder\Support\ImageFiles
    {
        public function exists(string $base): bool
        {
            return str_starts_with($base, str_repeat('a', 32));
        }
    };
    $slide = static fn (string $upload): array => ['src' => 'https://example.com/a.png', 'upload' => $upload, 'alt' => 'x', 'caption_title' => '', 'caption' => '', 'href' => ''];
    $doc = ['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [
        ['id' => 'b1', 'type' => 'image', 'props' => ['src' => 'https://example.com/a.png', 'upload' => $gone]],
        ['id' => 'b2', 'type' => 'image', 'props' => ['src' => '', 'upload' => $here]],
        ['id' => 'b3', 'type' => 'slider', 'props' => ['items' => [$slide($here), $slide($gone)]]],
    ]]]]]];
    $read = static function (array $e): array {
        $blocks = $e['store']->find('embed-pics', Plugins\G7\Builder\Store\PageStore::STATUS_DRAFT)['config']['sections'][0]['columns'][0]['blocks'];

        return [$blocks[0]['props']['upload'], $blocks[0]['props']['src'], $blocks[1]['props']['upload'], $blocks[2]['props']['items'][0]['upload'], $blocks[2]['props']['items'][1]['upload']];
    };
    $run = static function (array $e, string $file, ?Plugins\G7\Builder\Support\ImageFiles $images): array {
        $cmd = new Plugins\G7\Builder\Console\Commands\PageImportCommand;
        $cmd->g7bOptions = ['page' => 'embed-pics'];
        $cmd->g7bArguments = ['file' => $file];

        return [$cmd->handle($e['sanitizer'], $e['writer'], $e['bundles'], $images), $cmd];
    };

    $e = g7b_c5();
    $f = g7b_c5_file($doc);
    [$rc, $cmd] = $run($e, $f, $images);
    T::same(0, $rc, '종료 코드 0');
    T::same(['', 'https://example.com/a.png', $here, $here, ''], $read($e), '없는 참조 둘만 비움, 주소·있는 참조는 그대로');
    T::true(in_array('line: 경고: 이 사이트에 없는 올린 이미지 1장의 참조를 비웠습니다.', $cmd->g7bMessages, true), '없는 이미지 수를 알림(같은 이미지를 두 곳에서 써도 1장)');
    T::same(0, count(array_filter($cmd->g7bMessages, static fn (string $m): bool => str_contains($m, str_repeat('b', 32)))), '참조 값은 출력하지 않음');

    // every reference is there: nothing is told, nothing changes
    $e = g7b_c5();
    $doc['sections'][0]['columns'][0]['blocks'][0]['props']['upload'] = $here;
    $doc['sections'][0]['columns'][0]['blocks'][2]['props']['items'][1]['upload'] = $here;
    $f2 = g7b_c5_file($doc);
    [$rc, $cmd] = $run($e, $f2, $images);
    T::same([0, [$here, 'https://example.com/a.png', $here, $here, $here]], [$rc, $read($e)], '있는 참조는 그대로');
    T::same(0, count(array_filter($cmd->g7bMessages, static fn (string $m): bool => str_contains($m, '참조를 비웠습니다'))), '알림 없음');

    // looking for the files throws: nothing is written, and only the exception's class name is told
    $e = g7b_c5();
    $broken = new class implements Plugins\G7\Builder\Support\ImageFiles
    {
        public function exists(string $base): bool
        {
            throw new RuntimeException('the disk somewhere is gone');
        }
    };
    [$rc, $cmd] = $run($e, $f2, $broken);
    T::same([Plugins\G7\Builder\Console\Commands\PageImportCommand::FAILURE, null], [$rc, $e['store']->find('embed-pics', Plugins\G7\Builder\Store\PageStore::STATUS_DRAFT)], '확인 실패 → 쓰지 않음');
    T::true(in_array('error: 올린 이미지·아이콘을 확인하지 못했습니다(예외 RuntimeException).', $cmd->g7bMessages, true) && in_array('line: 결과: 쓰지 않음', $cmd->g7bMessages, true), '종류 이름만 안내');
    T::same(0, count(array_filter($cmd->g7bMessages, static fn (string $m): bool => str_contains($m, 'somewhere'))), '예외 글은 출력하지 않음');

    // uploaded icons of another site: the same rule (as when a history entry is restored)
    $icon = static fn (string $c): string => '/api/plugins/g7-builder/icons/'.str_repeat($c, 32).'.png';
    $icons = new class implements Plugins\G7\Builder\Support\IconFiles
    {
        public function exists(string $name): bool
        {
            return str_starts_with($name, 'a');
        }
    };
    $e = g7b_c5();
    $f3 = g7b_c5_file(['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'columns' => [['id' => 'c1', 'blocks' => [
        ['id' => 'b1', 'type' => 'social', 'props' => ['items' => [['label' => 'here', 'href' => 'https://example.com/', 'image' => $icon('a')], ['label' => 'gone', 'href' => 'https://example.com/', 'image' => $icon('b')]]]],
    ]]]]]]);
    $cmd = new Plugins\G7\Builder\Console\Commands\PageImportCommand;
    $cmd->g7bOptions = ['page' => 'embed-pics'];
    $cmd->g7bArguments = ['file' => $f3];
    T::same(0, $cmd->handle($e['sanitizer'], $e['writer'], $e['bundles'], $images, $icons), 'imported');
    $items = $e['store']->find('embed-pics', Plugins\G7\Builder\Store\PageStore::STATUS_DRAFT)['config']['sections'][0]['columns'][0]['blocks'][0]['props']['items'];
    T::same([[$icon('a'), 'here'], ['', 'gone']], array_map(static fn (array $i): array => [$i['image'], $i['label']], $items), 'the icon this site has stays, the other is emptied (its name is shown)');
    T::true(in_array('line: 경고: 이 사이트에 없는 올린 아이콘 1개의 참조를 비웠습니다.', $cmd->g7bMessages, true), 'their number is told');
    unlink($f3);
    unlink($f);
    unlink($f2);
});
