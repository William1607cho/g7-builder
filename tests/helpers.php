<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;

/*
 * 코어 HTML 정제기(App\Seo\HtmlSanitizer) — 시험 컨테이너에 /core/HtmlSanitizer.php 로 읽기 전용 마운트했을 때만 읽는다.
 * 없으면 HTML 정제 시험은 건너뛴다(건너뜀 건수를 출력한다 — 통과로 세지 않는다).
 */
const G7B_CORE_SANITIZER = '/core/HtmlSanitizer.php';

if (is_file(G7B_CORE_SANITIZER)) {
    require_once __DIR__.'/stubs/CoreSeoStubs.php';
    require_once G7B_CORE_SANITIZER;
}

/**
 * 블록 하나만 든 구성을 정제해 그 블록을 돌려준다(1c 블록 시험 공용).
 *
 * @param  array<string, mixed>  $block
 * @return array<string, mixed>
 */
function g7b_one_block(array $block): array
{
    $doc = ['_meta' => ['version' => 1], 'sections' => [['id' => 's', 'columns' => [['id' => 'c', 'blocks' => [$block]]]]]];
    $r = (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc);
    T::true($r->ok, '정제 성공');

    return $r->config['sections'][0]['columns'][0]['blocks'][0] ?? [];
}
