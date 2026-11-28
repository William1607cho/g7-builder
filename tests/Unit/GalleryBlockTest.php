<?php

use Plugins\G7\Builder\Data\Blocks\GalleryData;
use Plugins\G7\Builder\Data\ThumbnailVariants;
use Plugins\G7\Builder\Schema\BlockRegistry;

T::case('갤러리 — 스키마 정제(기본 8·아이콘 images)', function (): void {
    T::true(BlockRegistry::defaults()->has('gallery'), '등록부에 gallery');
    $b = g7b_one_block(['type' => 'gallery', 'props' => ['limit' => 30]]);
    T::same(8, $b['props']['limit'], '개수 범위 밖 → 기본 8');
    T::same('images', $b['props']['icon'], '기본 아이콘 images');
});

T::case('갤러리 — 비밀글은 썸네일 비움(자물쇠)·썸네일 없는 글은 대체 틀', function (): void {
    $per = [['board' => ['id' => 5, 'slug' => 'pic', 'name' => '사진'], 'items' => [
        ['id' => 1, 'title' => 'a', 'created_at' => '2026-11-20', 'is_secret' => false, 'thumbnail' => '/storage/a.jpg'],
        ['id' => 2, 'title' => 's', 'created_at' => '2026-11-21', 'is_secret' => true, 'thumbnail' => '/storage/leak.jpg'],
        ['id' => 3, 'title' => 'n', 'created_at' => '2026-11-19', 'is_secret' => false, 'thumbnail' => null],
    ]]];
    $items = GalleryData::assemble($per, 8);
    T::same([2, 1, 3], array_column($items, 'id'), '최신순');
    T::same(null, $items[0]['thumbnail'], '비밀글 썸네일 null(원천 값이 있어도)');
    T::same(false, $items[0]['has_thumbnail'], '비밀글 → 대체 틀(화면 자물쇠)');
    T::same(true, $items[0]['is_secret'], '비밀글 표시 유지(제목만)');
    T::same(true, $items[1]['has_thumbnail'], '일반 글 썸네일 있음');
    T::same(false, $items[2]['has_thumbnail'], '썸네일 없는 글도 빼지 않음');
});

T::case('갤러리 — image-delivery 변환본(0.4.2 규칙 그대로)', function (): void {
    $blocks = ['0.0.0' => ['type' => 'gallery', 'items' => [
        ['id' => 1, 'thumbnail' => '/o.jpg', 'is_secret' => false],
        ['id' => 2, 'thumbnail' => null, 'is_secret' => true],
    ]], '0.0.1' => ['type' => 'recent', 'items' => [['id' => 9, 'thumbnail' => '/r.jpg']]]];
    T::same(['/o.jpg'], ThumbnailVariants::urls($blocks), '갤러리·웹진만, 비밀글·없는 글 제외');
    $found = ['/o.jpg' => ['available' => true, 'source' => ['width' => 800, 'mime' => 'image/jpeg'],
        'variants' => [240 => ['url' => '/v240.webp', 'width' => 240]]]];
    $out = ThumbnailVariants::apply($blocks, $found);
    T::same('/v240.webp', $out['0.0.0']['items'][0]['thumbnail'], '기본 240 변환본');
    T::same('/v240.webp 240w, /o.jpg 800w', $out['0.0.0']['items'][0]['thumbnail_srcset'], '960 없고 원본이 넓은 JPEG 면 원본을 후보로');
    T::same(null, $out['0.0.0']['items'][1]['thumbnail'], '비밀글 그대로 null');
    T::same('/r.jpg', $out['0.0.1']['items'][0]['thumbnail'], '최근글 블록은 건드리지 않음');
    T::same(null, ThumbnailVariants::apply($blocks, [])['0.0.0']['items'][0]['thumbnail_srcset'], '변환본 없으면 원본 그대로·srcset 없음');
});
