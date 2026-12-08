<?php

use Plugins\G7\Builder\Schema\Blocks\HeroBlock;
use Plugins\G7\Builder\Schema\Blocks\ImageBlock;
use Plugins\G7\Builder\Schema\Blocks\OverlayCaption;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\FieldSanitizer;

/*
 * Overlay caption as one shared part: the dark layer table, the vertical place, the box and the white text.
 * The image block and the hero read the same tables, so a layer strength means the same thing everywhere.
 */

T::case('덮개 진하기 표 — 한 곳에서 정하고 히어로·이미지가 같은 표를 읽는다', function (): void {
    T::same(['55', '60', '65', '70', '75', '80', '85'], OverlayCaption::LAYERS, '진하기 단계');
    T::same(OverlayCaption::LAYERS, HeroBlock::OVERLAYS, '히어로 단계 = 공용 단계');
    T::same(OverlayCaption::LAYER_CLASS, HeroBlock::OVERLAY_CLASS, '히어로 클래스 표 = 공용 표');
    T::same(OverlayCaption::LAYERS, array_map('strval', array_keys(OverlayCaption::LAYER_CLASS)), '단계마다 클래스 하나');
    foreach (OverlayCaption::LAYERS as $o) {
        T::same('gbuilder:bg-[rgba(0,0,0,'.((int) $o / 100).')]', OverlayCaption::LAYER_CLASS[$o], '반투명 검정 '.$o.'%');
        T::true(Contrast::whiteOnOverlay((int) $o / 100) >= 4.5, '흰 글자 대비 4.5 이상: '.$o.'%');
    }
});

T::case('진하기·세로 위치 — 허용 밖 값은 기본값', function (): void {
    T::same(['60', '60', '60', '85'], [OverlayCaption::layer(null), OverlayCaption::layer('40'), OverlayCaption::layer(60), OverlayCaption::layer('85')], '진하기');
    T::same(['60', '60', '60'], [OverlayCaption::layer(true), OverlayCaption::layer('060'), OverlayCaption::layer('6e1')], '같아 보이는 값도 표의 글자와 다르면 기본값');
    T::same(['top', 'middle', 'bottom'], array_keys(OverlayCaption::PLACES), '세로 위치 셋');
    T::same([OverlayCaption::PLACES['bottom'], OverlayCaption::PLACES['bottom'], OverlayCaption::PLACES['top']],
        [OverlayCaption::place(null), OverlayCaption::place('left'), OverlayCaption::place('top')], '세로 위치');
});

T::case('칸 선언 — 세로 위치·진하기 두 칸(선택 칸, 겹침일 때만 보임)', function (): void {
    $f = OverlayCaption::fields(['caption_pos', 'overlay']);
    T::same(['caption_v', 'overlay'], array_keys($f), '두 칸');
    T::same(['kind' => 'enum', 'values' => ['top', 'middle', 'bottom'], 'default' => 'bottom', 'optional' => true, 'show_when' => ['caption_pos', 'overlay']], $f['caption_v'], '세로 위치 칸');
    T::same(['kind' => 'enum', 'values' => OverlayCaption::LAYERS, 'default' => '60', 'optional' => true, 'show_when' => ['caption_pos', 'overlay']], $f['overlay'], '진하기 칸');
    $img = (new ImageBlock)->fields();
    T::same([$f['caption_v'], $f['overlay']], [$img['caption_v'], $img['overlay']], '이미지 블록 칸 = 공용 칸');
});

T::case('화면 데이터 — 상자·제목·본문 일곱 키, 이미지 블록이 그대로 쓴다', function (): void {
    $v = OverlayCaption::view('제목', '설명', 'top', '75', 'gbuilder:rounded-2xl');
    T::same(['overlay', 'overlay_box_class', 'has_ov_title', 'ov_title', 'ov_title_class', 'has_ov_body', 'ov_body', 'ov_body_class'], array_keys($v), '키 차례');
    T::same('gbuilder:absolute gbuilder:inset-0 gbuilder:flex gbuilder:flex-col gbuilder:gap-1 gbuilder:p-4 gbuilder:bg-[rgba(0,0,0,0.75)] gbuilder:pointer-events-none gbuilder:justify-start gbuilder:rounded-2xl', $v['overlay_box_class'], '상자 클래스');
    T::same([true, true, '제목', '설명'], [$v['overlay'], $v['has_ov_title'], $v['ov_title'], $v['ov_body']], '제목·본문');
    T::same(['gbuilder:m-0 gbuilder:text-lg gbuilder:font-bold gbuilder:text-white', 'gbuilder:m-0 gbuilder:text-sm gbuilder:text-white'], [$v['ov_title_class'], $v['ov_body_class']], '흰 글자');
    $e = OverlayCaption::view('', '', null, null, 'gbuilder:rounded-lg');
    T::same([false, false], [$e['has_ov_title'], $e['has_ov_body']], '빈 제목·본문');
    T::true(str_contains($e['overlay_box_class'], 'gbuilder:bg-[rgba(0,0,0,0.6)]') && str_contains($e['overlay_box_class'], 'gbuilder:justify-end'), '기본값 60%·아래');

    $b = new ImageBlock;
    $props = ['src' => '/a.png', 'caption' => '설명', 'caption_title' => '제목', 'caption_pos' => 'overlay', 'caption_v' => 'top', 'overlay' => '75', 'radius' => 'lg'];
    $view = $b->view(FieldSanitizer::sanitizeAll($b->fields(), $props));
    T::same($v, array_intersect_key($view, $v), '이미지 블록 덮개 키 = 공용 부품 결과');
    T::same(array_keys($v), array_slice(array_keys($view), -count($v)), '덮개 키는 화면 데이터 끝에 같은 차례로');
});
