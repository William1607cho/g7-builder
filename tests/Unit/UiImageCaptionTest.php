<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Blocks\HeroBlock;
use Plugins\G7\Builder\Schema\Blocks\ImageBlock;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\FieldSanitizer;

/*
 * Image caption: position below (default, as before) or over the image; caption title (bold, not a heading) and
 * text; vertical place and overlay strength only over the image. Optional fields: older blocks keep their stored form
 * and their screen data byte for byte. Overlay strength is a CSS variable (bots: no layer, text stays).
 */

function g7b_img(array $props): array
{
    $b = new ImageBlock;

    return $b->view(FieldSanitizer::sanitizeAll($b->fields(), $props));
}

T::case('선택 칸 — 안 주면 저장 칸이 옛 그대로, 허용 밖 값은 기본값', function (): void {
    $b = new ImageBlock;
    $old = FieldSanitizer::sanitizeAll($b->fields(), ['src' => '/a.png', 'caption' => '설명']);
    T::same(['src', 'alt', 'decorative', 'caption', 'href', 'fit', 'radius', 'align', 'max_width'], array_keys($old), '옛 칸 아홉 그대로');
    $s = FieldSanitizer::sanitizeAll($b->fields(), ['caption_pos' => 'side', 'caption_title' => str_repeat('가', 80), 'caption_v' => 'left', 'overlay' => '40']);
    T::same(['below', 60, 'bottom', '60'], [$s['caption_pos'], mb_strlen($s['caption_title']), $s['caption_v'], $s['overlay']], '밖 값 → 기본값, 제목 60자');
});

T::case('제목 없음 + 이미지 아래 = 지금과 같은 화면 데이터(바이트)', function (): void {
    $base = ['src' => '/a.png', 'alt' => '대체', 'caption' => '설명', 'href' => '/x', 'radius' => 'lg', 'align' => 'left'];
    $before = g7b_img($base);
    T::same(json_encode($before), json_encode(g7b_img($base + ['caption_pos' => 'below', 'caption_title' => '', 'caption_v' => 'top', 'overlay' => '85'])), '새 칸이 기본·빈 값이면 같은 바이트');
    T::same(false, array_key_exists('overlay', $before) || array_key_exists('has_caption_title', $before), '새 키 없음');
});

T::case('이미지 아래 + 제목 — 굵은 글자(제목 태그 아님)·본문 그대로', function (): void {
    $v = g7b_img(['src' => '/a.png', 'caption' => '설명', 'caption_title' => '제목']);
    T::same([true, '제목', true, '설명'], [$v['has_caption_title'], $v['caption_title'], $v['has_caption'], $v['caption']], '제목·본문');
    T::true(str_contains($v['caption_title_class'], 'gbuilder:font-bold'), '굵은 글자');
});

T::case('겹침 — 아래 캡션 대신 덮개 상자(세로 위치·정렬·흰 글자), 진하기는 변수', function (): void {
    $v = g7b_img(['src' => '/a.png', 'caption' => '설명', 'caption_title' => '제목', 'caption_pos' => 'overlay', 'caption_v' => 'top', 'overlay' => '75', 'radius' => 'lg']);
    T::same([false, true], [$v['has_caption'], $v['overlay']], '아래 캡션 없음·덮개');
    T::true(str_contains($v['overlay_box_class'], 'gbuilder:bg-[rgba(0,0,0,0.75)]'), '진하기 75% — 히어로와 같은 클래스 표');
    T::same(['제목', '설명'], [$v['ov_title'], $v['ov_body']], '제목·본문');
    T::true(str_contains($v['overlay_box_class'], 'gbuilder:justify-start') && str_contains($v['overlay_box_class'], 'gbuilder:rounded-2xl') && str_contains($v['overlay_box_class'], 'gbuilder:pointer-events-none'), '위·모서리·링크 클릭 통과');
    T::same(false, str_contains($v['overlay_box_class'], 'var('), '덮개는 클래스(봇 화면에도 흰 글자 밑 덮개)');
    T::true(str_contains($v['ov_title_class'], 'gbuilder:text-white') && str_contains($v['ov_body_class'], 'gbuilder:text-white'), '흰 글자');
    T::true(str_contains($v['figure_class'], 'gbuilder:relative'), '그림 상자가 기준');
    foreach (HeroBlock::OVERLAYS as $o) {
        T::true(Contrast::whiteOnOverlay((int) $o / 100) >= 4.5, '흰 글자 대비 4.5 이상(흰 사진 위 하한): '.$o.'%');
    }
    T::same(false, g7b_img(['caption_pos' => 'overlay', 'caption' => 'x'])['overlay'] ?? false, '이미지가 없으면 덮개 없음');
});

T::case('관리자 — 세로 위치·덮개는 겹침일 때만 쓰임(그 밖에는 설정 표 안에서 흐림)', function (): void {
    $l = g7b_ts_layout();
    foreach (['caption_v', 'overlay'] as $name) {
        $node = g7b_ts_node($l, 'gbuilder-admin-f-image-'.$name);
        T::same(1, count($node), $name.' 칸 하나');
        T::same(["{{!((blk.props?.caption_pos ?? 'below') === 'overlay')}}", null], [$node[0]['props']['disabled'] ?? null, $node[0]['if'] ?? null], $name.' 겹침이 아니면 흐림(숨기지 않음)');
    }
    $json = (string) json_encode($l, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    T::same(0, substr_count($json, "\"if\":\"{{blk.type === 'image' && (blk.props?.caption_pos ?? 'below') === 'overlay'}}\""), '숨기는 조건은 없음');
    T::same(['caption_pos', 'caption_title', 'caption', 'caption_v', 'overlay'], array_values(array_intersect(array_keys((new ImageBlock)->fields()), ['caption_pos', 'caption_title', 'caption', 'caption_v', 'overlay'])), '칸 차례(위치·제목·본문·세로·덮개)');
});
