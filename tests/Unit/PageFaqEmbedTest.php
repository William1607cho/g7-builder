<?php

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Embed\PageEmbedder;
use Plugins\G7\Builder\View\BlockDataService;

/*
 * FAQ inside general pages: every template piece gets its own state key prefix (two pieces of the same template on one
 * page do not share open/closed state), and only the bot self-call gets every answer open.
 * Uses g7b_embed_env() from EmbedPublicTest (read earlier by file name order).
 */

/** @return PageEmbedder with one published template holding a FAQ block */
function g7b_faq_embedder(): PageEmbedder
{
    [$embeds, $editor, $bundles] = g7b_embed_env();
    $bundles->create('embed-faqt', 'FAQ 시험', 1);
    $doc = ['_meta' => ['version' => 2], 'sections' => [['id' => 's1', 'settings' => [], 'columns' => [['id' => 'c1', 'blocks' => [
        ['id' => 'b1', 'type' => 'faq', 'props' => ['items' => [['q' => '질문', 'a' => '답']]]],
    ]]]]]];
    $editor->saveDraft('embed-faqt', $doc, 1);
    $editor->publish('embed-faqt', 1);

    return new PageEmbedder($embeds, null, null, static fn (array $view, string $key, Audience $a): array => [BlockDataService::strip($view), false]);
}

/** @return list<array<string, mixed>> FAQ blocks of every bundle segment, in order */
function g7b_faq_blocks(array $embed): array
{
    $out = [];
    foreach ($embed['segments'] as $seg) {
        foreach ($seg['sections'] ?? [] as $sec) {
            foreach ($sec['cols'] as $col) {
                foreach ($col['blocks'] as $blk) {
                    if ($blk['type'] === 'faq') {
                        $out[] = $blk;
                    }
                }
            }
        }
    }

    return $out;
}

T::case('FAQ 페이지 조각 — 같은 템플릿 두 번이어도 상태 키가 조각마다 다름, 사람 요청은 모두 펼침 없음', function (): void {
    $body = '<p>[빌더페이지내용:faqt]</p><p>사이</p><p>[빌더페이지내용:faqt]</p>';
    $embed = g7b_faq_embedder()->embed(['id' => 11, 'content' => $body, 'content_mode' => 'html'], Audience::caller());
    $blocks = g7b_faq_blocks($embed);
    T::same(2, count($blocks), 'FAQ 2개');
    T::same(['p11e1-f-b1', 'p11e3-f-b1'], array_column($blocks, 'state_key'), '페이지 id + 조각 번호(본문 조각 순서) 접두 — 다른 페이지로 옮겨도 상태가 이어지지 않음');
    $noId = g7b_faq_blocks(g7b_faq_embedder()->embed(['content' => '<p>[빌더페이지내용:faqt]</p>', 'content_mode' => 'html'], Audience::caller()));
    T::same(['e1-f-b1'], array_column($noId, 'state_key'), 'id 가 없으면 조각 번호만');
    $strId = g7b_faq_blocks(g7b_faq_embedder()->embed(['id' => '12', 'content' => '<p>[빌더페이지내용:faqt]</p>', 'content_mode' => 'html'], Audience::caller()));
    T::same(['p12e1-f-b1'], array_column($strId, 'state_key'), '숫자 꼴 문자열 id 도 접두');
    $badId = g7b_faq_blocks(g7b_faq_embedder()->embed(['id' => '1-2', 'content' => '<p>[빌더페이지내용:faqt]</p>', 'content_mode' => 'html'], Audience::caller()));
    T::same(['e1-f-b1'], array_column($badId, 'state_key'), '숫자 아닌 id 는 키에 넣지 않음');
    T::same([false, false], [$blocks[0]['open_all'] ?? false, $blocks[1]['open_all'] ?? false], '사람 요청 → 모두 펼침 없음');
});

T::case('FAQ 페이지 조각 — 봇 자기 호출이면 모두 펼침', function (): void {
    $embed = g7b_faq_embedder()->embed(['content' => '<p>[빌더페이지내용:faqt]</p>', 'content_mode' => 'html'], Audience::guest(), false, true);
    T::same([true], array_column(g7b_faq_blocks($embed), 'open_all'), '모두 펼침');
});
