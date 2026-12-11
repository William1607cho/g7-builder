<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;

/*
 * Image block (by address; uploads are tested apart).
 */

T::case('4-5 이미지 — 스키마(주소는 사이트 경로·https 만, 대체 글·캡션 120자, 링크 검사기)', function (): void {
    T::true(BlockRegistry::defaults()->has('image'), '등록부에 image');
    $b = g7b_one_block(['type' => 'image', 'props' => []]);
    T::same(['src' => '', 'alt' => '', 'decorative' => false, 'caption' => '', 'href' => '', 'fit' => 'contain', 'radius' => 'md', 'align' => 'center', 'max_width' => 'full'], $b['props'], '기본값');
    $x = g7b_one_block(['type' => 'image', 'props' => [
        'src' => 'http://evil.example/a.png', 'alt' => '<img src=x onerror=alert(1)>'.str_repeat('가', 130), 'caption' => str_repeat('나', 130),
        'href' => 'data:text/html;base64,PHNjcmlwdD4=', 'fit' => 'stretch', 'radius' => 'xl', 'align' => 'top', 'max_width' => '100vw',
    ]]);
    T::same('', $x['props']['src'], 'http 이미지 주소 거부(https·사이트 경로만)');
    T::same(false, str_contains($x['props']['alt'], '<img'), '대체 글 태그 지움');
    T::same(120, mb_strlen($x['props']['alt']), '대체 글 120자');
    T::same(120, mb_strlen($x['props']['caption']), '캡션 120자');
    T::same('', $x['props']['href'], '위험 링크 빈 값');
    T::same(['contain', 'md', 'center', 'full'], [$x['props']['fit'], $x['props']['radius'], $x['props']['align'], $x['props']['max_width']], '목록 밖 값 → 기본');
    T::same('/storage/a.png', g7b_one_block(['type' => 'image', 'props' => ['src' => '/storage/a.png']])['props']['src'], '사이트 경로 허용');
});

T::case('4-5 이미지 — 화면 데이터(빈 주소는 그리지 않음, 장식 이미지, 링크, 이중 검사)', function (): void {
    $blk = BlockRegistry::defaults()->get('image');
    T::same(false, $blk->view(['src' => ''])['has_image'], '빈 주소 → 그리지 않음');
    T::same(false, $blk->view(['src' => 'javascript:alert(1)'])['has_image'], '저장 뒤 바뀐 위험 값도 출력 때 거부');
    $v = $blk->view(['src' => 'https://example.com/a.webp', 'alt' => '설명', 'decorative' => true, 'caption' => '캡션', 'fit' => 'cover', 'radius' => 'full', 'align' => 'right', 'max_width' => 'sm']);
    T::same(['', true, false], [$v['alt'], $v['has_image'], $v['has_link']], '장식 이미지 → 빈 대체 글');
    foreach (['gbuilder:object-cover', 'gbuilder:aspect-video', 'gbuilder:rounded-full'] as $c) {
        T::true(str_contains($v['img_class'], $c), '이미지 클래스 '.$c);
    }
    T::true(str_contains($v['figure_class'], 'gbuilder:max-w-sm') && str_contains($v['figure_class'], 'gbuilder:ml-auto'), '최대 폭·오른쪽 정렬');
    T::same([true, '캡션'], [$v['has_caption'], $v['caption']], '캡션');
    $linked = $blk->view(['src' => '/storage/a.png', 'alt' => '바로가기 그림', 'decorative' => true, 'href' => '/boards/free']);
    T::same(['바로가기 그림', true, '/boards/free'], [$linked['alt'], $linked['has_link'], $linked['href']], '링크가 있으면 장식이어도 대체 글을 남긴다');
    T::same(false, $blk->view(['src' => '/a.png', 'href' => 'vbscript:x'])['has_link'], '위험 링크는 출력 때도 뺌');
    T::true(str_contains($blk->view(['src' => '/a.png', 'caption' => 'c'], Contrast::ON_DARK)['caption_class'], 'gbuilder:text-white'), '어두운 배경 섹션 캡션 톤(1d-2 순수 흰색)');
});

T::case('4-5 이미지 — overlay: lazy·async, 빈 주소면 노드 없음', function (): void {
    $json = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/home.json');
    T::same(1, substr_count($json, "\"if\": \"{{blk.type === 'image' && blk.has_image === true}}\""), '이미지 노드는 주소가 있을 때만');
    $find = static function (mixed $v) use (&$find): ?array {
        if (is_array($v)) {
            if (($v['if'] ?? null) === "{{blk.type === 'image' && blk.has_image === true}}") {
                return $v;
            }
            foreach ($v as $c) {
                if (($hit = $find($c)) !== null) {
                    return $hit;
                }
            }
        }

        return null;
    };
    $node = $find(json_decode($json, true));
    $imgs = [];
    $walk = static function (array $n) use (&$walk, &$imgs): void {
        if (($n['name'] ?? '') === 'Img') {
            $imgs[] = $n['props'];
        }
        foreach ($n['children'] ?? [] as $c) {
            $walk($c);
        }
    };
    $walk($node ?? []);
    T::same(4, count($imgs), 'Img 4개(링크 있음·없음 × 주소 이미지·올린 이미지)');
    // an image by address: the two nodes as before; an uploaded image: the same node inside a picture, loading from the server
    $byAddress = array_values(array_filter($imgs, static fn (array $p): bool => $p['src'] === '{{blk.src}}'));
    $uploaded = array_values(array_filter($imgs, static fn (array $p): bool => $p['src'] !== '{{blk.src}}'));
    T::same([2, 2], [count($byAddress), count($uploaded)], '주소 이미지 2 · 올린 이미지 2');
    // an image by address follows the first picture rule (lazy unless the page builder says it is the first)
    T::same(["{{blk.img_loading ?? 'lazy'}}", "{{blk.img_loading ?? 'lazy'}}"], array_column($byAddress, 'loading'), 'loading=서버 값(기본 lazy)');
    T::same([['src', 'alt', 'loading', 'fetchPriority', 'decoding', 'className'], ['src', 'alt', 'loading', 'fetchPriority', 'decoding', 'className']], array_map('array_keys', $byAddress), '주소 이미지 노드 속성(우선순위 추가)');
    T::same(['async', 'async', 'async', 'async'], array_column($imgs, 'decoding'), 'decoding=async');
    T::same(['{{blk.alt}}', '{{blk.alt}}', '{{blk.alt}}', '{{blk.alt}}'], array_column($imgs, 'alt'), '대체 글은 서버 값');
    foreach ($uploaded as $p) {
        T::same(["{{blk.pic?.loading ?? 'lazy'}}", "{{blk.pic?.priority ?? 'auto'}}", "{{blk.pic?.width ?? 0}}", "{{blk.pic?.height ?? 0}}", "{{blk.pic?.srcset ?? ''}}", "{{blk.pic?.sizes ?? ''}}"],
            [$p['loading'], $p['fetchPriority'], $p['width'], $p['height'], $p['srcSet'], $p['sizes']], '올린 이미지: 불러오기·우선순위·가로세로·폭 목록은 서버 값');
    }
});
