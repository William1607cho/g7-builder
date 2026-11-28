<?php

use Plugins\G7\Builder\Data\WebzineItems;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\PageViewBuilder;

T::case('웹진 — 스키마 정제(기본 5·아이콘 newspaper)', function (): void {
    T::true(BlockRegistry::defaults()->has('webzine'), '등록부에 webzine');
    $b = g7b_one_block(['type' => 'webzine', 'props' => ['limit' => '0', 'icon' => 'newspaper']]);
    T::same(5, $b['props']['limit'], '개수 범위 밖 → 기본 5');
    T::same('newspaper', $b['props']['icon'], '아이콘');
    $rb = array_keys(BlockRegistry::defaults()->get('recent')->fields());
    T::same($rb, array_keys($b['props']), '최근 게시물과 같은 칸(애드온 없음 대체에서 제목·아이콘·게시판·개수 유지)');
});

T::case('웹진 — 카드 값 입히기(비밀글은 요약·썸네일·대체 이미지 비움)', function (): void {
    $items = [
        ['id' => 1, 'is_secret' => false, 'thumbnail' => '/o.jpg'],
        ['id' => 2, 'is_secret' => true, 'thumbnail' => '/leak.jpg'],
        ['id' => 3, 'is_secret' => false, 'thumbnail' => null],
    ];
    $in = WebzineItems::contractInput($items);
    T::same(null, $in[1]['thumbnail'], '계약 입력에서도 비밀글 썸네일 null');
    T::same(['id', 'is_secret', 'status', 'deleted_at', 'thumbnail'], array_keys($in[0]), '계약 입력 칸만');
    $cards = [1 => ['summary' => '요약', 'thumbnail' => '/w.webp'], 2 => ['summary' => '비밀 요약', 'thumbnail' => '/x.webp', 'fallback_image' => '/f.png'], 3 => ['summary' => 's3', 'thumbnail' => null, 'fallback_image' => '/f.png']];
    $out = WebzineItems::apply($items, $cards);
    T::same(['요약', '/w.webp', true, null], [$out[0]['summary'], $out[0]['thumbnail'], $out[0]['has_thumbnail'], $out[0]['fallback_image']], '일반 글 카드 값');
    T::same([null, null, false, null], [$out[1]['summary'], $out[1]['thumbnail'], $out[1]['has_thumbnail'], $out[1]['fallback_image']], '비밀글 → 모두 비움(자물쇠)');
    T::same(['/f.png', false], [$out[2]['fallback_image'], $out[2]['has_thumbnail']], '썸네일 없는 일반 글 → 대체 이미지');
    T::same('/o.jpg', WebzineItems::apply([$items[0]], [])[0]['thumbnail'], '카드 없음 → 원래 썸네일');
});

T::case('웹진 — 애드온 없으면 최근 게시물로(뼈대 칸 값 그대로 대체 가능)', function (): void {
    T::same('recent', BlockDataService::effectiveType('webzine', false), '대체 종류 recent');
    $doc = ['_meta' => ['version' => 1], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => [
        ['id' => 'w1', 'type' => 'webzine', 'props' => ['title' => '내 웹진', 'icon' => 'star', 'boards' => ['mode' => 'exclude', 'ids' => [4]], 'limit' => 3]],
    ]]]]]];
    $clean = (new \Plugins\G7\Builder\Schema\PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    $blk = (new PageViewBuilder(BlockRegistry::defaults()))->build($clean->config, 1)['sections'][0]['cols'][0]['blocks'][0];
    T::same(['내 웹진', 'star'], [$blk['title'], $blk['icon']], '사용자 제목·아이콘');
    T::same(['boards' => ['mode' => 'exclude', 'ids' => [4]], 'limit' => 3], $blk['_data'], '게시판·개수 입력 — 최근 게시물 제공자가 같은 키로 읽는다');
});
