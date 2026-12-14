<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Blocks\MapBlock;
use Plugins\G7\Builder\Schema\Blocks\YoutubeBlock;
use Plugins\G7\Builder\Schema\FieldSanitizer;
use Plugins\G7\Builder\Schema\MediaCheck;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\YoutubeUrl;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * The YouTube and Google Maps blocks: what is stored, what the page gets, what bots get, and what the admin form is
 * told about an address. Every address on a page is put together by the server from checked parts; the page script
 * makes the frames (the layout has no iframe node) and takes those shapes only.
 */

const G7B_MB_PB = '!1m18!1m12!1m3!1d3162.5!2d126.97!3d37.56!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1';
const G7B_MB_MAP = 'https://www.google.com/maps/embed?pb='.G7B_MB_PB;

function g7b_mb_view(string $type, array $props, ?string $tone = null): array
{
    $block = BlockRegistry::defaults()->get($type);

    return $block->view(FieldSanitizer::sanitizeAll($block->fields(), $props), $tone);
}

T::case('유튜브 블록 — 저장: 주소는 앞뒤만 정리, 받지 않는 주소는 빈 값, 나머지 칸은 범위 안', function (): void {
    $f = (new YoutubeBlock)->fields();
    T::same(['url', 'aspect', 'height_mode', 'height', 'start', 'title', 'caption'], array_keys($f), '칸(자동 재생 칸 없음)');
    $h = FieldSanitizer::sanitizeAll($f, ['url' => 'https://youtu.be/dQw4w9WgXcQ']);
    T::same(['auto', 400], [$h['height_mode'], $h['height']], '높이 칸이 없는 옛 블록 = 영상에 맞춤(직접 입력 기본 400)');
    // (digits typed as text are read as the number, like every number field)
    foreach ([[159, 400], [160, 160], [1200, 1200], [1201, 400], ['900', 900], [900.5, 400], ['900px', 400], [null, 400]] as [$in, $want]) {
        T::same(['fixed', $want], array_values(array_intersect_key(FieldSanitizer::sanitizeAll($f, ['height_mode' => 'fixed', 'height' => $in]), ['height_mode' => 1, 'height' => 1])), '직접 입력 160~1200px 정수만: '.json_encode($in));
    }
    T::same('auto', FieldSanitizer::sanitizeAll($f, ['height_mode' => 'full'])['height_mode'], '모르는 높이 방식은 영상에 맞춤');
    $v = FieldSanitizer::sanitizeAll($f, ['url' => '  https://youtu.be/dQw4w9WgXcQ?t=42 ', 'aspect' => 'tall', 'start' => 90, 'title' => '<b>t</b>', 'caption' => str_repeat('가', 200), 'autoplay' => true]);
    T::same(['https://youtu.be/dQw4w9WgXcQ?t=42', 'tall', 90], [$v['url'], $v['aspect'], $v['start']], '주소·모양·시작 시각');
    T::same([false, 120], [array_key_exists('autoplay', $v), mb_strlen($v['caption'])], '모르는 칸은 버림, 캡션 120자');
    $bad = FieldSanitizer::sanitizeAll($f, ['url' => 'https://evil.example/watch?v=dQw4w9WgXcQ', 'aspect' => 'huge', 'start' => 99999]);
    T::same(['', 'wide', 0], [$bad['url'], $bad['aspect'], $bad['start']], '받지 않는 값은 기본값');
    T::same(['url'], FieldSanitizer::rejectedLinks($f, ['url' => 'https://evil.example/', 'caption' => 'x']), '받지 않은 주소는 저장 안내에 뜸');
    T::same([], FieldSanitizer::rejectedLinks($f, ['url' => '']), '빈 주소는 안내 없음');
});

T::case('유튜브 블록 — 화면 데이터: 재생 주소·보러 가는 주소·썸네일은 서버가 다시 만든다', function (): void {
    $v = g7b_mb_view('youtube', ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&autoplay=1&t=42', 'title' => '소개', 'caption' => '설명']);
    T::same([true, false, 'wide'], [$v['has_video'], $v['is_playlist'], $v['shape']], '영상');
    T::same(['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?start=42', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s', 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', true], [$v['embed'], $v['watch'], $v['thumb'], $v['has_thumb']], '주소 셋');
    T::same(['소개', '설명', true, '소개'], [$v['frame_title'], $v['caption'], $v['has_caption'], $v['link_text']], '제목·캡션·봇 링크 글자');
    T::same(['YouTube', 'Google Maps', '오시는 길'], [g7b_mb_view('youtube', ['url' => 'https://youtu.be/dQw4w9WgXcQ'])['link_text'], g7b_mb_view('map', ['code' => G7B_MB_MAP])['link_text'], g7b_mb_view('map', ['code' => G7B_MB_MAP, 'title' => '오시는 길'])['link_text']], '제목이 없으면 봇 링크 글자는 서비스 이름');
    T::same(false, str_contains(json_encode($v), 'autoplay'), '입력의 다른 매개변수는 어디에도 없음');
    // text in the query or fragment of an accepted address stays in the stored value but never reaches screen data
    $odd = 'https://youtu.be/dQw4w9WgXcQ?a="><svg/onload=alert(1)>#{{x}}';
    T::same($odd, FieldSanitizer::sanitizeAll((new YoutubeBlock)->fields(), ['url' => $odd])['url'], '저장 값은 넣은 주소 그대로');
    $json = json_encode(g7b_mb_view('youtube', ['url' => $odd]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    T::same([0, 0, 0, 0], [substr_count($json, 'svg'), substr_count($json, 'onload'), substr_count($json, '{{'), substr_count($json, '">')], '화면 데이터에는 없음');
    T::true(str_contains($v['box_class'], 'gbuilder:aspect-video') && str_contains($v['box_class'], 'gbuilder:w-full'), '가로 16:9, 폭은 놓인 자리(섹션·열)를 그대로');
    T::same([0, 0, ''], [preg_match('/gbuilder:max-w-/', $v['box_class']), preg_match('/gbuilder:max-w-/', $v['caption_class']), $v['height_px']], '가로 영상에는 폭을 묶는 규칙 없음(캡션도), 영상에 맞춤이면 높이 값 없음');

    T::same('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?start=7', g7b_mb_view('youtube', ['url' => 'https://youtu.be/dQw4w9WgXcQ?t=42', 'start' => 7])['embed'], '시작 시각 칸이 주소의 것보다 먼저');
    T::same('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?start=42', g7b_mb_view('youtube', ['url' => 'https://youtu.be/dQw4w9WgXcQ?t=42', 'start' => 0])['embed'], '시작 시각 0 이면 주소의 것');
    T::true(str_contains(g7b_mb_view('youtube', ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'aspect' => 'classic'])['box_class'], 'gbuilder:aspect-[4/3]'), '4:3');

    $tall = g7b_mb_view('youtube', ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'aspect' => 'tall']);
    T::true(str_contains($tall['box_class'], 'gbuilder:aspect-[9/16]') && str_contains($tall['box_class'], 'gbuilder:max-w-[360px]') && str_contains($tall['caption_class'], 'gbuilder:max-w-[360px]'), '세로: 9:16, 360px 까지');
    $shorts = g7b_mb_view('youtube', ['url' => 'https://www.youtube.com/shorts/aBcDeFgHiJk', 'aspect' => 'wide']);
    T::same(['tall', 'https://www.youtube.com/shorts/aBcDeFgHiJk'], [$shorts['shape'], $shorts['watch']], '쇼츠 주소는 모양 칸과 상관없이 세로');

    $list = g7b_mb_view('youtube', ['url' => 'https://www.youtube.com/playlist?list=PL1234567890abcdef', 'start' => 30]);
    T::same([true, true, 'https://www.youtube-nocookie.com/embed/videoseries?list=PL1234567890abcdef', '', false], [$list['has_video'], $list['is_playlist'], $list['embed'], $list['thumb'], $list['has_thumb']], '재생목록: 썸네일 없음, 시작 시각 안 씀');

    foreach ([[], ['url' => ''], ['url' => 'https://www.youtube.com/@channel']] as $i => $props) {
        T::same(['wrap_class' => 'gbuilder:w-full', 'has_video' => false], g7b_mb_view('youtube', $props), '주소가 없거나 받지 않으면 그리지 않음 #'.$i);
    }
    // even an uncleaned value is read again on output
    $raw = (new YoutubeBlock)->view(['url' => 'javascript:alert(1)//youtu.be/dQw4w9WgXcQ', 'start' => '5', 'title' => ['x'], 'caption' => null]);
    T::same(false, $raw['has_video'], '출력 때 다시 검사');
    $raw = (new YoutubeBlock)->view(['url' => 'https://youtu.be/dQw4w9WgXcQ', 'start' => 99999, 'aspect' => 7]);
    T::same(['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'wide'], [$raw['embed'], $raw['shape']], '범위 밖 시작 시각·모양은 쓰지 않음');
    T::same(YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?t=5'), YoutubeUrl::from(YoutubeUrl::parse('https://youtu.be/dQw4w9WgXcQ?t=5'), 0), '시작 시각 0 은 읽은 그대로');
    T::same(false, YoutubeUrl::from(YoutubeUrl::parse('https://evil.example/'), 9)['ok'], '읽지 못한 주소는 그대로 실패');
});

T::case('유튜브 블록 — 높이: 영상에 맞춤(폭에 맞춘 비율) / 직접 입력(그 높이로 고정, 영상은 폭에 맞춰 가운데)', function (): void {
    $url = 'https://youtu.be/dQw4w9WgXcQ';
    $auto = g7b_mb_view('youtube', ['url' => $url]);
    $fixed = g7b_mb_view('youtube', ['url' => $url, 'height_mode' => 'fixed', 'height' => 900]);
    // fixed: the box has the height (a CSS variable), no ratio of its own, and cuts what does not fit
    T::same('900px', $fixed['height_px'], '높이 값(px) — 스크립트가 CSS 변수로 넘긴다');
    T::true(str_contains($fixed['box_class'], 'gbuilder:h-[var(--gbuilder-yt-h,400px)]') && str_contains($fixed['box_class'], 'gbuilder:overflow-hidden') && str_contains($fixed['box_class'], 'gbuilder:bg-black'), '상자: 높이 고정·넘치는 곳 자름·검은 바탕');
    T::same([0, 0], [preg_match('/gbuilder:aspect-/', $fixed['box_class']), preg_match('/gbuilder:max-w-/', $fixed['box_class'])], '상자: 비율·최대 폭 없음');
    // the player and the thumbnail are the same box: as wide as the block, 16:9, centred up and down — so a flat block
    // cuts them at the top and bottom and a tall one leaves the black of the box above and below
    foreach (['player_class', 'thumb_class'] as $k) {
        foreach (['gbuilder:absolute', 'gbuilder:left-0', 'gbuilder:top-1/2', 'gbuilder:-translate-y-1/2', 'gbuilder:w-full', 'gbuilder:h-auto', 'gbuilder:aspect-video'] as $class) {
            T::true(in_array($class, explode(' ', $fixed[$k]), true), "직접 입력 {$k}: {$class}");
        }
        T::same(0, preg_match('/gbuilder:(inset-0|size-full|h-full)\b/', $fixed[$k]), "직접 입력 {$k}: 상자를 꽉 채우는 규칙 없음");
    }
    T::same(str_replace(' gbuilder:border-0', '', $fixed['player_class']), str_replace(' gbuilder:object-cover', '', $fixed['thumb_class']), '재생 전(썸네일)과 뒤(재생기)의 자리 규칙이 같음');
    T::true(str_contains($fixed['button_class'], 'gbuilder:inset-0'), '재생 단추는 상자 전체(초점 틀이 잘리지 않음)');
    // auto: as before — the box has the ratio and the player fills it
    T::true(str_contains($auto['player_class'], 'gbuilder:inset-0') && str_contains($auto['thumb_class'], 'gbuilder:inset-0') && ! str_contains($auto['box_class'], '--gbuilder-yt-h'), '영상에 맞춤: 상자가 비율을 갖고 재생기가 채움');
    // 4:3 keeps its ratio in both ways
    $classic = g7b_mb_view('youtube', ['url' => $url, 'aspect' => 'classic', 'height_mode' => 'fixed', 'height' => 300]);
    T::true(str_contains($classic['player_class'], 'gbuilder:aspect-[4/3]') && str_contains($classic['thumb_class'], 'gbuilder:aspect-[4/3]') && $classic['height_px'] === '300px', '4:3 직접 입력');
    // upright videos keep 360px and take no height
    foreach ([['url' => $url, 'aspect' => 'tall'], ['url' => 'https://www.youtube.com/shorts/aBcDeFgHiJk']] as $i => $props) {
        $tall = g7b_mb_view('youtube', $props + ['height_mode' => 'fixed', 'height' => 900]);
        T::same(g7b_mb_view('youtube', $props), $tall, '세로 영상은 높이 칸을 쓰지 않음 #'.$i);
        T::true(str_contains($tall['box_class'], 'gbuilder:max-w-[360px]') && $tall['height_px'] === '', '세로 영상 360px 그대로 #'.$i);
    }
    // values that did not pass the form (a raw call) fall back
    $raw = (new YoutubeBlock)->view(['url' => $url, 'height_mode' => 'fixed', 'height' => '900']);
    T::same('400px', $raw['height_px'], '높이가 정수가 아니면 기본 400');
    T::same('', (new YoutubeBlock)->view(['url' => $url, 'height_mode' => 'x', 'height' => 900])['height_px'], '모르는 방식은 영상에 맞춤');
    // a playlist (no thumbnail) takes a height like a video
    $list = g7b_mb_view('youtube', ['url' => 'https://www.youtube.com/playlist?list=PL1234567890abcdef', 'height_mode' => 'fixed', 'height' => 500]);
    T::same(['500px', false, true], [$list['height_px'], $list['has_thumb'], str_contains($list['player_class'], 'gbuilder:top-1/2')], '재생목록 + 직접 입력');
    // the map block draws as it did (the same page component and the same form builder are used by both)
    $map = g7b_mb_view('map', ['code' => G7B_MB_MAP, 'height' => 300]);
    T::same(['300px', 'gbuilder:absolute gbuilder:inset-0 gbuilder:size-full gbuilder:border-0', true], [$map['height_px'], $map['player_class'], str_contains($map['card_class'], 'gbuilder:h-[var(--gbuilder-map-h,400px)]')], '지도 블록 화면 데이터는 그대로');
    T::same(['height_mode' => 'auto', 'height' => 400], array_intersect_key(FieldSanitizer::sanitizeAll((new YoutubeBlock)->fields(), []), ['height_mode' => 1, 'height' => 1]), '새 블록의 기본값');
    // a block stored before the height fields existed (read without going through the form's defaults)
    $old = (new YoutubeBlock)->view(['url' => $url, 'aspect' => 'wide', 'start' => 0, 'title' => '', 'caption' => '']);
    T::same(['', true], [$old['height_px'], str_contains($old['box_class'], 'gbuilder:aspect-video')], '높이 칸이 없는 옛 블록은 영상에 맞춤');
    // every class of the set-height box has its rule in the built style sheet (a class put together at run time would have none)
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/dist/css/plugin.css');
    foreach (array_unique(explode(' ', $fixed['box_class'].' '.$fixed['player_class'].' '.$fixed['thumb_class'].' '.$classic['player_class'])) as $class) {
        $selector = '.'.preg_replace('/[^A-Za-z0-9_-]/', '\\\\$0', $class);
        T::true(str_contains($css, $selector.'{') || str_contains($css, $selector.' {') || str_contains($css, $selector.','), '스타일 규칙 있음: '.$class);
    }
    T::true(str_contains($css, 'var(--gbuilder-yt-h,'.YoutubeBlock::HEIGHT_DEFAULT.'px)'), '높이 변수의 기본값 = 칸의 기본값');
});

T::case('유튜브 블록 — 글자 색은 섹션 배경 톤을 따른다', function (): void {
    $p = ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'caption' => 'c'];
    // plain white or black, like an image's caption: on a mid-tone background a gray falls below 4.5:1
    foreach (['youtube' => $p, 'map' => ['code' => G7B_MB_MAP, 'caption' => 'c']] as $type => $props) {
        T::true(str_contains(g7b_mb_view($type, $props, 'on-dark')['caption_class'], 'gbuilder:text-white'), $type.': 어두운 배경');
        T::true(str_contains(g7b_mb_view($type, $props, 'on-light')['caption_class'], 'gbuilder:text-black'), $type.': 밝은 배경');
    }
    T::true(str_contains(g7b_mb_view('youtube', $p)['caption_class'], 'gbuilder:dark:text-gray-300'), '배경 없음: 어두운 모드 짝');
    T::true(str_contains(g7b_mb_view('youtube', $p, 'other')['caption_class'], 'gbuilder:dark:text-gray-300') && str_contains(g7b_mb_view('map', ['code' => G7B_MB_MAP, 'caption' => 'c'], 'other')['caption_class'], 'gbuilder:dark:text-gray-300'), '모르는 톤은 배경 없음처럼');
    // the script's map height pattern matches the server range (200–800)
    T::same(1, preg_match('~var MAP_HEIGHT = /(.+)/;~', (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/main.js'), $hm), '지도 높이 꼴 정의');
    T::same([1, 1, 0, 0, 0], array_map(static fn (string $v): int => (int) preg_match('~'.$hm[1].'~D', $v), ['200px', '800px', '199px', '801px', '80px']), '지도 높이 꼴: 200~800px');
});

T::case('지도 블록 — 저장: 붙여 넣은 코드가 아니라 다시 만든 주소 하나', function (): void {
    $f = (new MapBlock)->fields();
    T::same(['code', 'height', 'radius', 'title', 'caption'], array_keys($f), '칸');
    $iframe = '<iframe src="'.G7B_MB_MAP.'" width="600" height="450" sty'.'le="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>';
    $v = FieldSanitizer::sanitizeAll($f, ['code' => $iframe, 'height' => 500, 'radius' => 'lg']);
    T::same([G7B_MB_MAP, 500, 'lg'], [$v['code'], $v['height'], $v['radius']], '저장 값');
    T::same(false, str_contains(json_encode($v), 'iframe'), '원문은 남지 않음');
    $bad = FieldSanitizer::sanitizeAll($f, ['code' => '<iframe src="'.G7B_MB_MAP.'" onload="alert(1)"></iframe>', 'height' => 5000, 'radius' => 'full']);
    T::same(['', 400, 'md'], [$bad['code'], $bad['height'], $bad['radius']], '받지 않는 값은 기본값');
    T::same([200, 800, 400, 400], [
        FieldSanitizer::sanitizeAll($f, ['height' => 200])['height'], FieldSanitizer::sanitizeAll($f, ['height' => 800])['height'],
        FieldSanitizer::sanitizeAll($f, ['height' => 199])['height'], FieldSanitizer::sanitizeAll($f, ['height' => 801])['height'],
    ], '높이 200~800');
    T::same(['code'], FieldSanitizer::rejectedLinks($f, ['code' => 'https://maps.app.goo.gl/AbCd']), '받지 않은 코드는 저장 안내에 뜸');
});

T::case('지도 블록 — 화면 데이터: 다시 만든 주소·높이 변수·모서리', function (): void {
    $v = g7b_mb_view('map', ['code' => G7B_MB_MAP, 'height' => 320, 'radius' => 'none', 'title' => '오시는 길', 'caption' => '서울']);
    T::same([true, G7B_MB_MAP, '320px', '오시는 길', '서울', true], [$v['has_map'], $v['src'], $v['height_px'], $v['frame_title'], $v['caption'], $v['has_caption']], '값');
    T::true(str_contains($v['card_class'], 'gbuilder:h-[var(--gbuilder-map-h,400px)]') && str_contains($v['card_class'], 'gbuilder:rounded-none'), '높이는 변수로, 모서리 없음');
    T::true(str_contains(g7b_mb_view('map', ['code' => G7B_MB_MAP])['card_class'], 'gbuilder:rounded-lg'), '기본 모서리');
    foreach ([[], ['code' => ''], ['code' => 'https://www.google.com/maps/place/Seoul']] as $i => $props) {
        T::same(['wrap_class' => 'gbuilder:w-full', 'has_map' => false], g7b_mb_view('map', $props), '코드가 없거나 받지 않으면 그리지 않음 #'.$i);
    }
    $raw = (new MapBlock)->view(['code' => '<iframe src="'.G7B_MB_MAP.'"></iframe><script>alert(1)</script>', 'height' => '300']);
    T::same(false, $raw['has_map'], '출력 때 다시 검사');
    $raw = (new MapBlock)->view(['code' => G7B_MB_MAP.'&key=x']);
    T::same(false, $raw['has_map'], '허용하지 않은 질의 키가 붙은 저장 값');
    T::same('400px', (new MapBlock)->view(['code' => G7B_MB_MAP, 'height' => 9000])['height_px'], '범위 밖 높이는 기본값');
});

T::case('화면 전체 — 구성에서 화면 데이터까지: 정제된 주소만 나간다', function (): void {
    $registry = BlockRegistry::defaults();
    $doc = ['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'settings' => ['width' => 'outer'], 'columns' => [['id' => 'c1', 'blocks' => [
        ['id' => 'b1', 'type' => 'youtube', 'props' => ['url' => 'https://youtu.be/dQw4w9WgXcQ"><script>alert(1)</script>']],
        ['id' => 'b2', 'type' => 'youtube', 'props' => ['url' => 'https://youtu.be/dQw4w9WgXcQ']],
        ['id' => 'b3', 'type' => 'map', 'props' => ['code' => '<iframe src="'.G7B_MB_MAP.'"></iframe>']],
        ['id' => 'b4', 'type' => 'map', 'props' => ['code' => '<iframe src="https://evil.example/maps/embed?pb=!1m1"></iframe>']],
    ]]]]]];
    $result = (new PageSanitizer($registry))->sanitize($doc);
    $blocks = (new PageViewBuilder($registry))->build($result->config, 1)['sections'][0]['cols'][0]['blocks'];
    T::same([false, true, true, false], [$blocks[0]['has_video'], $blocks[1]['has_video'], $blocks[2]['has_map'], $blocks[3]['has_map']], '받은 것만 그림');
    $json = json_encode($blocks, JSON_UNESCAPED_SLASHES);
    T::same([0, 0, 0], [substr_count($json, 'script'), substr_count($json, 'evil.example'), substr_count($json, 'iframe')], '화면 데이터에 원문 조각 없음');
});

T::case('판정 안내 — 관리자 폼에 돌려주는 답: 상태 · 문구 키 · 본 값', function (): void {
    $cases = [
        ['youtube', 'https://youtu.be/dQw4w9WgXcQ', 'ok', 'media_youtube_video'],
        ['youtube', 'https://www.youtube.com/shorts/aBcDeFgHiJk', 'ok', 'media_youtube_vertical'],
        ['youtube', 'https://www.youtube.com/playlist?list=PL1234567890', 'ok', 'media_youtube_playlist'],
        ['youtube', 'https://www.youtube.com/@channel', 'bad', 'media_youtube_bad_shape'],
        ['youtube', 'https://vimeo.com/123', 'bad', 'media_youtube_bad_host'],
        ['youtube', 'javascript:alert(1)', 'bad', 'media_youtube_bad_scheme'],
        ['youtube', '', 'bad', 'media_youtube_bad_empty'],
        ['map', G7B_MB_MAP, 'ok', 'media_map_ok'],
        ['map', '<iframe src="'.G7B_MB_MAP.'"></iframe>', 'ok', 'media_map_ok'],
        ['map', 'https://maps.app.goo.gl/AbCdEf', 'hint', 'media_map_bad_hint_short'],
        ['map', 'https://www.google.com/maps/place/Seoul', 'hint', 'media_map_bad_hint_place'],
        ['map', 'https://www.google.com/maps/embed/v1/place?key=k&q=x', 'hint', 'media_map_bad_hint_key'],
        ['map', '<script>alert(1)</script>', 'bad', 'media_map_bad_markup'],
        ['map', 'https://evil.example/maps/embed?pb=!1m1', 'bad', 'media_map_bad_host'],
    ];
    foreach ($cases as $i => [$kind, $value, $state, $message]) {
        T::same(['state' => $state, 'message' => $message, 'value' => $value], MediaCheck::verdict($kind, $value), "#{$i} {$kind}");
    }
    foreach ([['vimeo', 'x'], [null, 'x'], ['youtube', null], ['map', ['x']], ['youtube', str_repeat('a', MediaCheck::MAX_INPUT + 1)], ['youtube', "\xFF"], ['map', "a\xFF"]] as $i => [$kind, $value]) {
        T::same(['state' => 'bad', 'message' => 'media_bad_input', 'value' => ''], MediaCheck::verdict($kind, $value), '읽을 수 없는 요청 #'.$i);
    }
    $root = dirname(__DIR__, 2);
    foreach (['ko', 'en'] as $lang) {
        $messages = require $root.'/lang/'.$lang.'/messages.php';
        foreach (MediaCheck::messages() as $key) {
            T::true(is_string($messages[$key] ?? null) && $messages[$key] !== '', "{$lang} 문구: {$key}");
        }
    }
    // every reason the checker can give has a message
    $seen = [];
    foreach (['', 'x y', 'ftp://youtu.be/a', 'https://a@youtu.be/b', 'https://x.example/', 'https://www.youtube.com/@a', 'https://youtu.be/short', 'https://youtu.be/dQw4w9WgXcQ?t=x'] as $in) {
        $seen[] = MediaCheck::verdict('youtube', $in)['message'];
    }
    foreach (['', '<b>', "https://www.google.com/maps/embed?pb=\u{AC00}", 'ftp://www.google.com/', 'https://a@www.google.com/', 'https://x.example/', 'https://www.google.com/x', 'https://www.google.com/maps/embed?pb=!1#a', 'https://www.google.com/maps/embed?x=1'] as $in) {
        $seen[] = MediaCheck::verdict('map', $in)['message'];
    }
    T::same([], array_values(array_diff($seen, MediaCheck::messages())), '사유마다 문구 키가 있음');
    T::same(17, count(array_unique($seen)), '위 입력이 서로 다른 사유 17가지를 냄');
});

T::case('레이아웃 — 유튜브·지도는 g7-builder.Embed 안에 봇용 링크, 주소는 화면 데이터 값만', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['resources/extensions/home.json', 'resources/extensions/page-show.json'] as $file) {
        $json = (string) file_get_contents($root.'/'.$file);
        $nodes = [];
        $walk = static function (array $node) use (&$walk, &$nodes): void {
            if (($node['name'] ?? '') === 'g7-builder.Embed') {
                $nodes[] = $node;
            }
            foreach ($node as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };
        $walk(json_decode($json, true, 64, JSON_THROW_ON_ERROR));
        T::same(2, count($nodes), $file.': Embed 노드 둘');
        [$yt, $map] = $nodes;
        T::same(['composite', "{{blk.type === 'youtube' && blk.has_video === true}}", 'youtube', '{{blk.embed}}', '{{blk.thumb}}'], [$yt['type'], $yt['if'], $yt['props']['kind'], $yt['props']['address'], $yt['props']['thumb']], $file.': 유튜브 노드');
        T::same(['composite', "{{blk.type === 'map' && blk.has_map === true}}", 'map', '{{blk.src}}', '{{blk.height_px}}'], [$map['type'], $map['if'], $map['props']['kind'], $map['props']['address'], $map['props']['mapHeight']], $file.': 지도 노드');
        // no value is passed under names the bot converter copies onto the box (src, href, height, width, alt)
        foreach (['src', 'href', 'height', 'width', 'alt'] as $attr) {
            T::same([false, false], [array_key_exists($attr, $yt['props']), array_key_exists($attr, $map['props'])], $file.': Embed prop 에 '.$attr.' 없음');
        }
        T::same('', $yt['children'][0]['children'][0]['props']['alt'], $file.': 링크 안 썸네일은 빈 대체 글(링크 글자가 이름)');
        // bots draw an unknown component as a box and copy attributes such as src and href: frame addresses never use those names
        T::same([false, false], [array_key_exists('src', $yt['props']) || array_key_exists('href', $yt['props']), array_key_exists('src', $map['props']) || array_key_exists('href', $map['props'])], $file.': 프레임 주소는 src·href 이름으로 넘기지 않음');
        T::same(['{{blk.link_text}}', '{{blk.link_text}}'], [$yt['children'][0]['children'][1]['text'], $map['children'][0]['text']], $file.': 봇 링크의 글자는 화면 데이터 값');
        T::same(false, array_key_exists('style', $yt['props']) || array_key_exists('style', $map['props']), $file.': 인라인 style 없음');
        // the height typed for a YouTube block goes to the page script by a name a bot does not carry over
        T::same('{{blk.height_px}}', $yt['props']['boxHeight'] ?? null, $file.': 유튜브 높이는 boxHeight 로(스크립트가 CSS 변수로 넘김)');
        // bots do not know this component and draw only its children: YouTube = the thumbnail inside the video link, map = the map link
        $link = $yt['children'][0];
        T::same(['A', '{{blk.watch}}', 'noopener noreferrer', 'Img', '{{blk.thumb}}', '{{blk.has_thumb === true}}'], [$link['name'], $link['props']['href'], $link['props']['rel'], $link['children'][0]['name'], $link['children'][0]['props']['src'], $link['children'][0]['if']], $file.': 유튜브 봇 링크');
        T::same(['A', '{{blk.src}}', 'noopener noreferrer'], [$map['children'][0]['name'], $map['children'][0]['props']['href'], $map['children'][0]['props']['rel']], $file.': 지도 봇 링크');
        T::same(0, substr_count($json, '"Iframe"') + substr_count($json, '"iframe"'), $file.': 레이아웃에 iframe 노드 없음');
        T::same(1, substr_count($json, '"data-testid": "gbuilder-media-caption"'), $file.': 캡션 노드 하나');
    }
});

T::case('화면 스크립트 — Embed: 서버가 만드는 꼴의 주소만 프레임으로, 유튜브는 누른 뒤에만', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['resources/js/main.js', 'dist/js/plugin.iife.js'] as $file) {
        $src = (string) file_get_contents($root.'/'.$file);
        T::true(str_contains($src, "registry.registerExtensionComponent(EMBED, Embed, { name: EMBED, type: 'composite' });"), $file.': 등록');
        T::true(str_contains($src, 'if (src.length > MAP_SRC_MAX || !MAP_SRC.test(src)) {') && str_contains($src, "if (props.kind !== 'youtube' || !YT_SRC.test(src)) {"), $file.': 주소 꼴 검사 뒤에만 그림');
        T::true(str_contains($src, 'var MAP_SRC_MAX = '.(strlen(Plugins\G7\Builder\Schema\MapEmbed::PREFIX) + Plugins\G7\Builder\Schema\MapEmbed::MAX_PB).';'), $file.': 지도 주소 길이 상한 = 서버와 같음');
        T::same(2, substr_count($src, "h('iframe', {"), $file.': 프레임을 만드는 곳은 둘(지도, 누른 뒤의 유튜브)');
        T::true(strpos($src, 'if (playing) {') < strpos($src, "allow: YT_ALLOW") && strpos($src, "allow: YT_ALLOW") < strpos($src, "'data-testid': 'gbuilder-youtube-play'"), $file.': 유튜브 프레임은 누른 상태에서만');
        // a press is remembered by address: another video on the same node starts again from the button
        T::true(str_contains($src, "var played = React.useState('');") && str_contains($src, "var playing = props.kind === 'youtube' && src !== '' && played[0] === src;") && str_contains($src, 'played[1](src);'), $file.': 누른 상태 = 누른 주소');
        T::true(str_contains($src, "broken[0] !== props.thumb") && str_contains($src, 'broken[1](thumb);'), $file.': 실패한 썸네일도 주소로 기억');
        T::true(str_contains($src, "props.kind === 'map' ? 'Map' : 'Video'") && str_contains($src, "embedText('', props.playLabel, 'Play')") && str_contains($src, "'aria-label': play + ': ' + title,"), $file.': 번역 키가 풀리지 않아도 이름이 비지 않음');
        T::same(0, substr_count($src, 'dangerouslySetInnerHTML') + substr_count($src, 'innerHTML') + substr_count($src, 'document.write'), $file.': HTML 글자 넣기 없음');
        T::true(str_contains($src, "referrerPolicy: 'no-referrer',") && str_contains($src, "loading: 'lazy',"), $file.': 썸네일은 참조 주소 없이·늦게');
        // both frames are sandboxed: scripts, own origin and new-window links only, plus presentation for YouTube; no top navigation, forms, downloads or modals
        T::true(str_contains($src, "var MAP_SANDBOX = 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox';"), $file.': 지도 sandbox 값');
        T::true(str_contains($src, "var YT_SANDBOX = 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation';"), $file.': 유튜브 sandbox 값');
        T::same([1, 1], [substr_count($src, 'sandbox: MAP_SANDBOX,'), substr_count($src, 'sandbox: YT_SANDBOX,')], $file.': 프레임마다 sandbox');
        T::same(0, substr_count($src, 'allow-top-navigation') + substr_count($src, 'allow-forms') + substr_count($src, 'allow-modals') + substr_count($src, 'allow-downloads'), $file.': 넓은 허용 없음');
        // the typed height: only a pixel value of the block's range becomes the box's CSS variable — before and after play
        T::true(str_contains($src, "box.style = { '--gbuilder-yt-h': props.boxHeight };") && str_contains($src, "typeof props.boxHeight === 'string' && YT_HEIGHT.test(props.boxHeight)"), $file.': 유튜브 높이는 CSS 변수 하나');
        T::true(strpos($src, "'--gbuilder-yt-h'") > strpos($src, "if (props.kind !== 'youtube' || !YT_SRC.test(src)) {") && strpos($src, "'--gbuilder-yt-h'") < strpos($src, 'if (playing) {'), $file.': 재생 전후가 같은 상자(누르기 전에 한 번 정함)');
        T::same(2, substr_count($src, 'box.style = '), $file.': 인라인 style 은 CSS 변수 둘뿐(지도 높이·유튜브 높이)');
    }
    $height = '~'.(preg_match('~var YT_HEIGHT = /(.+)/;~', (string) file_get_contents($root.'/resources/js/main.js'), $hm) === 1 ? $hm[1] : 'x^').'~D';
    foreach ([YoutubeBlock::HEIGHT_MIN, 199, 200, 999, 1000, 1199, YoutubeBlock::HEIGHT_MAX] as $px) {
        T::same(1, preg_match($height, $px.'px'), '스크립트가 받는 높이: '.$px);
    }
    foreach ([(YoutubeBlock::HEIGHT_MIN - 1).'px', (YoutubeBlock::HEIGHT_MAX + 1).'px', '400', '400px;color:red', '0400px', '40%', '', "400px\n"] as $bad) {
        T::same(0, preg_match($height, $bad), '스크립트가 받지 않는 높이: '.json_encode($bad));
    }
    // the script's address patterns accept the addresses the server makes and nothing else (the same regex checked in PHP)
    $js = (string) file_get_contents($root.'/resources/js/main.js');
    $rule = static function (string $name) use ($js): string {
        T::same(1, preg_match('~var '.$name.' = /(.+)/;~', $js, $m), $name.' 정의');

        return '~'.str_replace('~', '\~', $m[1]).'~D';
    };
    [$yt, $thumb, $map] = [$rule('YT_SRC'), $rule('YT_THUMB'), $rule('MAP_SRC')];
    foreach (['https://youtu.be/dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ?t=43200', 'https://www.youtube.com/shorts/aBcDeFgHiJk', 'https://www.youtube.com/playlist?list=PL1234567890abcdef'] as $in) {
        $r = YoutubeUrl::parse($in);
        T::same(1, preg_match($yt, $r['embed']), '스크립트가 받음: '.$r['embed']);
        if ($r['thumb'] !== '') {
            T::same(1, preg_match($thumb, $r['thumb']), '썸네일 꼴: '.$r['thumb']);
        }
    }
    T::same(1, preg_match($map, G7B_MB_MAP), '스크립트가 받음: 지도');
    foreach ([
        'https://www.youtube.com/embed/dQw4w9WgXcQ', 'http://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?start=42&autoplay=1',
        'https://www.youtube-nocookie.com.evil.example/embed/dQw4w9WgXcQ', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"onload="x', 'javascript:alert(1)',
        "https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ\n", 'https://www.youtube-nocookie.com/embed/videoseries?list=a&x=1',
    ] as $bad) {
        T::same(0, preg_match($yt, $bad), '스크립트가 받지 않음: '.json_encode($bad));
    }
    foreach ([
        'https://www.google.com/maps/embed?pb=!1m1&key=x', 'https://www.google.com/maps/embed/v1/place?key=k', 'https://www.google.com.evil.example/maps/embed?pb=!1m1',
        'https://www.google.com/maps/embed?pb=!1m1"onload="x', 'http://www.google.com/maps/embed?pb=!1m1', 'https://www.google.com/maps/embed?pb=', "https://www.google.com/maps/embed?pb=!1m1\n",
    ] as $bad) {
        T::same(0, preg_match($map, $bad), '스크립트가 받지 않음: '.json_encode($bad));
    }
});

T::case('관리자 칸 — 유튜브 높이: 「영상에 맞춤 / 직접 입력」, 직접 입력일 때만 px 칸, 안내 한 줄, 세로 영상에는 없음', function (): void {
    $root = dirname(__DIR__, 2);
    $tree = json_decode((string) file_get_contents($root.'/resources/layouts/admin/builder_page.json'), true, 64, JSON_THROW_ON_ERROR);
    // the node that holds a field (its `if` decides whether the field is drawn)
    $holder = static function (array $node, string $testId) use (&$holder): ?array {
        foreach ($node['children'] ?? [] as $child) {
            if (is_array($child) && ($child['props']['data-testid'] ?? '') === $testId) {
                return $node;
            }
        }
        foreach ($node as $child) {
            if (is_array($child) && ($found = $holder($child, $testId)) !== null) {
                return $found;
            }
        }

        return null;
    };
    // (the shorts mark is looked for in the path only: a `/shorts/` inside a parameter does not hide the fields)
    $upright = "((blk.props?.aspect ?? 'wide') === 'tall' || String(blk.props?.url ?? '').split('?')[0].split('#')[0].includes('/shorts/'))";
    $mode = g7b_one_node($tree, 'gbuilder-admin-f-youtube-height_mode');
    T::same(['Select', ['auto', 'fixed'], "{{blk.props?.height_mode ?? 'auto'}}"], [$mode['name'] ?? null, array_column($mode['props']['options'] ?? [], 'value'), $mode['props']['value'] ?? null], '높이 방식: 두 가지, 기본 영상에 맞춤');
    // the fields are in the settings table — dimmed (disabled) where 0.11.0 hid them, same conditions
    T::same(["{{!(!{$upright})}}", null], [$mode['props']['disabled'] ?? null, $holder($tree, 'gbuilder-admin-f-youtube-height_mode')['if'] ?? null], '세로 영상(모양 세로·쇼츠 주소)에는 높이 칸이 흐림(표 안 — 숨기지 않음)');
    $px = g7b_one_node($tree, 'gbuilder-admin-f-youtube-height');
    T::same(['number', YoutubeBlock::HEIGHT_MIN, YoutubeBlock::HEIGHT_MAX], [$px['props']['type'] ?? null, $px['props']['min'] ?? null, $px['props']['max'] ?? null], 'px 칸 범위');
    T::same("{{!((blk.props?.height_mode ?? 'auto') === 'fixed' && !{$upright})}}", $px['props']['disabled'] ?? null, 'px 칸은 직접 입력일 때만 쓰임(그 밖에는 흐림)');
    $note = g7b_one_node($tree, 'gbuilder-admin-note-youtube-height');
    // the note keeps 0.11.0's condition (hidden for an upright video) and starts with the field name
    T::same(['$t:g7-builder.admin.field.youtube.height', '$t:g7-builder.admin.youtube_height_note', g7b_open_if("{{blk.type === 'youtube' && !{$upright}}}")], [$note['children'][0]['text'] ?? null, $note['children'][2]['text'] ?? null, $note['if'] ?? null], '안내 한 줄은 높이 칸과 함께 늘 보임(방식과 상관없이), 세로 영상에는 없음');
    $ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true);
    $en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true);
    T::same('창이 넓어 높이가 모자라면 위아래가 잘리고(재생 막대가 가려질 수 있음), 남으면 검은 띠가 생깁니다.', $ko['admin']['youtube_height_note'] ?? null, '안내 문구(ko)');
    T::same(['영상에 맞춤', '직접 입력'], [$ko['admin']['option']['youtube']['height_mode']['auto'] ?? null, $ko['admin']['option']['youtube']['height_mode']['fixed'] ?? null], '선택지 문구(ko)');
    foreach ([$ko, $en] as $i => $words) {
        foreach ([$words['admin']['youtube_height_note'] ?? '', $words['admin']['field']['youtube']['height_mode'] ?? '', $words['admin']['field']['youtube']['height'] ?? '', $words['admin']['option']['youtube']['height_mode']['auto'] ?? '', $words['admin']['option']['youtube']['height_mode']['fixed'] ?? ''] as $j => $text) {
            T::true(is_string($text) && $text !== '', "문구 {$i}-{$j}");
        }
    }
});

T::case('관리자 칸 — 유튜브·지도 칸: 입력, 칸을 벗어나면 서버에 판정을 묻고, 그 칸·그 값의 답만 보임', function (): void {
    $root = dirname(__DIR__, 2);
    $layout = (string) file_get_contents($root.'/resources/layouts/admin/builder_page.json');
    foreach ([['youtube', 'url', 'Input', 'youtube'], ['map', 'code', 'Textarea', 'map']] as [$type, $name, $tag, $kind]) {
        $input = g7b_one_node(json_decode($layout, true, 64, JSON_THROW_ON_ERROR), "gbuilder-admin-f-{$type}-{$name}");
        T::same($tag, $input['name'], "{$type}: 입력 부품");
        $blur = array_values(array_filter($input['actions'], static fn (array $a): bool => ($a['type'] ?? '') === 'blur'));
        T::same(1, count($blur), "{$type}: 벗어날 때 액션 하나");
        T::same(['apiCall', true, '/api/plugins/g7-builder/admin/media-check', 'POST', $kind, '{{$event.target.value}}'], [
            $blur[0]['handler'], $blur[0]['auth_required'], $blur[0]['target'], $blur[0]['params']['method'], $blur[0]['params']['body']['kind'], $blur[0]['params']['body']['value'],
        ], "{$type}: 판정 요청");
        T::same("{{String(\$event.target.value ?? '').trim() !== ''}}", $blur[0]['if'], "{$type}: 빈 칸은 묻지 않음");
        $set = $blur[0]['onSuccess'][0]['params']['gbMedia'];
        T::same(["{{(blk.id + ':{$name}')}}", '{{response.data.value}}', '{{response.data.state}}', '{{response.message}}'], [$set['at'], $set['value'], $set['state'], $set['message']], "{$type}: 답을 그 칸 것으로 적음");
        foreach (['ok', 'bad'] as $which) {
            $line = g7b_one_node(json_decode($layout, true, 64, JSON_THROW_ON_ERROR), "gbuilder-admin-f-{$type}-{$name}-{$which}");
            T::true(str_contains($line['if'], "_local.gbMedia?.at === (blk.id + ':{$name}')") && str_contains($line['if'], "String(_local.gbMedia?.value ?? '').trim() === String(blk.props?.{$name} ?? '').trim()"), "{$type} {$which}: 그 칸·그 값일 때만(앞뒤 공백은 빼고 견줌)");
            T::same(['status', '{{_local.gbMedia?.message}}'], [$line['props']['role'], $line['text']], "{$type} {$which}: 문구");
        }
    }
    $routes = (string) file_get_contents($root.'/src/routes/api.php');
    T::true(str_contains($routes, "Route::post('media-check', [MediaCheckController::class, 'check'])\n        ->middleware('throttle:'.BuilderServiceProvider::MEDIA_CHECK_LIMIT)"), '판정 라우트: 요청 한도');
    // the closing line of the admin group (permission middleware) follows this route directly and is the file's last line
    T::same(1, preg_match("~->name\\('images\\.destroy'\\);\\n\\n    // [^\\n]+\\n    Route::post\\('media-check'[^;]+->name\\('media\\.check'\\);\\n\\}\\);\\n\$~D", $routes), '판정 라우트는 관리자 묶음 안의 마지막 라우트');
    T::same(1, substr_count($routes, "'media-check'"), '판정 라우트는 하나');
});
