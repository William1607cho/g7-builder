<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Seo\SeoRenderRequest;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Embed\PageEmbedder;
use Plugins\G7\Builder\Http\Middleware\PageEmbedExtension;
use Plugins\G7\Builder\View\BlockDataService;

/*
 * 2b 5-2(C2) — 페이지 공개 응답 덧붙이기(미들웨어 + 채우기 본체). 가짜 본문·가짜 구성만 쓴다.
 * 묶음 환경은 EmbedPublicTest 의 g7b_embed_env()·g7b_embed_doc() 를 쓴다(파일 이름 순서상 먼저 읽힌다).
 */

require_once dirname(__DIR__).'/stubs/HttpStubs.php';

const G7B_EMBED_BODY = '<p>앞 문단</p><p>[빌더페이지내용:probe]</p><p>[g7-builder:probe]</p><p>뒤 문단</p><p>&nbsp;</p>';

/** 페이지 모듈 공개 응답 흉내 */
function g7b_page_response(string $content, string $mode = 'html', int $status = 200): JsonResponse
{
    $data = ['id' => 7, 'slug' => 'pagetest', 'title' => '시험', 'content' => $content, 'content_mode' => $mode, 'abilities' => ['can_update' => false]];

    return new JsonResponse(['success' => true, 'message' => '조회', 'data' => $data], $status,
        ['Cache-Control' => 'no-cache, private', 'Vary' => 'Accept-Encoding'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * 채우기 본체 — 묶음 probe 게시(판 1), drafty 는 초안만. 채우기는 기록만 하는 가짜(블록 데이터 없음).
 *
 * @param  list<array{0: string, 1: string}>  $calls  (키, 기준) 기록
 * @return PageEmbedder
 */
function g7b_embedder(array &$calls, ?Closure $clock = null, ?Closure $fill = null): PageEmbedder
{
    [$embeds, $editor, $bundles] = g7b_embed_env();
    $bundles->create('embed-probe', '빌더 probe', 1);
    $editor->saveDraft('embed-probe', g7b_embed_doc('빌더 probe 묶음'), 1);
    $editor->publish('embed-probe', 1);
    $editor->saveDraft('embed-probe', g7b_embed_doc('초안 글자 새면 안 됨'), 1);
    $bundles->create('embed-drafty', '초안만', 1);
    $editor->saveDraft('embed-drafty', g7b_embed_doc('초안만 글자'), 1);

    $fill ??= static function (array $view, string $key, Audience $audience) use (&$calls): array {
        $calls[] = [$key, $audience->name()];

        return [BlockDataService::strip($view), false];
    };

    return new PageEmbedder($embeds, null, $clock, $fill);
}

T::case('2b 5-2 코드 없는 페이지·비 200·비 JSON·text 모드 — 응답 객체·바이트·머리글 그대로', function (): void {
    $calls = [];
    $embedder = g7b_embedder($calls);
    foreach ([g7b_page_response('<p>그냥 글</p>'), g7b_page_response(G7B_EMBED_BODY, 'text'), g7b_page_response(G7B_EMBED_BODY, 'html', 404)] as $res) {
        $before = [$res->getContent(), $res->headers->all(), $res->getStatusCode()];
        $out = PageEmbedExtension::apply(new Request, $res, $embedder);
        T::true($out === $res, '같은 객체');
        T::same($before, [$out->getContent(), $out->headers->all(), $out->getStatusCode()], '본문·머리글·상태 그대로');
    }
    $plain = new stdClass;
    T::true(PageEmbedExtension::apply(new Request, $plain, $embedder) === $plain, '비 JSON 응답 그대로');
    $nodata = new JsonResponse(['success' => true, 'data' => null]);
    T::same((string) json_encode(['success' => true, 'data' => null]), PageEmbedExtension::apply(new Request, $nodata, $embedder)->getContent(), 'data 없음 그대로');
    T::same([], $calls, '채우기 0회');
});

T::case('2b 5-2 코드 있는 페이지 — gbuilder_embed 만 더하고 content 바이트 그대로, 손댄 응답 머리글', function (): void {
    $calls = [];
    $res = g7b_page_response(G7B_EMBED_BODY);
    $origData = $res->getData(true)['data'];
    $out = PageEmbedExtension::apply(new Request, $res, g7b_embedder($calls));
    $data = $out->getData(true)['data'];
    $embed = $data['gbuilder_embed'] ?? null;
    unset($data['gbuilder_embed']);
    T::same($origData, $data, '다른 칸은 그대로');
    T::same(G7B_EMBED_BODY, $data['content'], 'content 바이트 그대로');
    T::same(['html', 'bundle', 'bundle', 'html'], array_column($embed['segments'] ?? [], 'type'), '조각 순서');
    T::same('<p>앞 문단</p>', $embed['segments'][0]['html'] ?? null, '앞 조각');
    T::same('<p>뒤 문단</p><p>&nbsp;</p>', $embed['segments'][3]['html'] ?? null, '뒤 조각');
    T::same(['probe', 'probe'], [$embed['segments'][1]['name'], $embed['segments'][2]['name']], '묶음 이름');
    T::same(1, $embed['v'] ?? null, '판 1');
    T::same(false, $embed['degraded'] ?? null, '실패 표시 없음');
    T::same('빌더 probe 묶음', $embed['segments'][1]['sections'][0]['cols'][0]['blocks'][0]['title'] ?? null, '게시본 글자');
    T::true(! str_contains((string) $out->getContent(), '초안 글자 새면 안 됨'), '초안 글자 0');
    T::same('private, no-store', $out->headers->get('Cache-Control'), 'Cache-Control');
    T::same('Accept-Encoding, Authorization', $out->headers->get('Vary'), 'Vary 덧붙임');
    T::same([['embed-probe', 'caller']], $calls, '같은 이름 두 번 → 채우기 1회, 사람 화면은 호출자 기준');
});

T::case('2b 5-2 없는 이름 = 게시본 없음 — 같은 빈 조각(구별 칸 없음), 초안 글자 0', function (): void {
    $calls = [];
    $embedder = g7b_embedder($calls);
    $a = $embedder->embed(['content' => '<p>[빌더페이지내용:nope]</p>', 'content_mode' => 'html'], Audience::caller());
    $b = $embedder->embed(['content' => '<p>[빌더페이지내용:drafty]</p>', 'content_mode' => 'html'], Audience::caller());
    T::same(['type' => 'bundle', 'name' => 'nope', 'sections' => []], $a['segments'][0], '없는 이름');
    T::same(['type' => 'bundle', 'name' => 'drafty', 'sections' => []], $b['segments'][0], '게시본 없음');
    T::same(array_keys($a['segments'][0]), array_keys($b['segments'][0]), '같은 칸');
    T::same(false, $a['degraded'] || $b['degraded'], '실패 아님');
    T::same([], $calls, '빈 묶음은 채우기 0회');
});

T::case('2b 5-2 draft·preset 쿼리는 보지 않음 — 받는 값이 없다(게시본만)', function (): void {
    $calls = [];
    $embedder = g7b_embedder($calls);
    G7bRequest::$params = ['draft' => '1', 'preset' => 'landing'];
    G7bRequest::$qs = 'draft=1&preset=landing';
    $with = json_encode($embedder->embed(['content' => G7B_EMBED_BODY, 'content_mode' => 'html'], Audience::caller()), JSON_UNESCAPED_UNICODE);
    G7bRequest::$params = [];
    G7bRequest::$qs = null;
    $without = json_encode($embedder->embed(['content' => G7B_EMBED_BODY, 'content_mode' => 'html'], Audience::caller()), JSON_UNESCAPED_UNICODE);
    T::same($without, $with, '쿼리 있어도 같은 결과');
    T::true(! str_contains((string) $with, '초안'), '초안 글자 0');
});

T::case('2b 5-2 봇 렌더 자기 호출 — 비회원 기준, 실패면 503(캐시 금지 머리글)', function (): void {
    $calls = [];
    $loop = new Request([SeoRenderRequest::HEADER => SeoRenderRequest::TEST_SIGNATURE]);
    $out = PageEmbedExtension::apply($loop, g7b_page_response(G7B_EMBED_BODY), g7b_embedder($calls));
    T::same(200, $out->getStatusCode(), '성공이면 200');
    T::same([['embed-probe', 'guest']], $calls, '비회원 기준');
    $forged = new Request([SeoRenderRequest::HEADER => 'forged']);
    $calls = [];
    PageEmbedExtension::apply($forged, g7b_page_response(G7B_EMBED_BODY), g7b_embedder($calls));
    T::same([['embed-probe', 'caller']], $calls, '서명이 틀리면 일반 요청');
    $boom = static function (): array {
        throw new RuntimeException('가짜 실패');
    };
    $failed = PageEmbedExtension::apply($loop, g7b_page_response(G7B_EMBED_BODY), g7b_embedder($calls, null, $boom));
    T::same(PageEmbedExtension::DEGRADED_STATUS, $failed->getStatusCode(), '루프백 실패 → 503');
    T::same('private, no-store', $failed->headers->get('Cache-Control'), '503 도 캐시 금지');
    T::true(! str_contains($failed->getContent(), '가짜 실패'), '예외 메시지 노출 0');
    $human = PageEmbedExtension::apply(new Request, g7b_page_response(G7B_EMBED_BODY), g7b_embedder($calls, null, $boom));
    $embed = $human->getData(true)['data']['gbuilder_embed'];
    T::same(200, $human->getStatusCode(), '사람 화면은 200');
    T::same(true, $embed['degraded'], '사람 화면 실패 표시');
    T::same([[], []], [$embed['segments'][1]['sections'], $embed['segments'][2]['sections']], '사람 화면 빈 자리');
});

T::case('2b 5-2 시간 예산 — 넘긴 뒤 묶음은 빈 조각 + 실패 표시(채우기 안 함)', function (): void {
    $calls = [];
    $t = 0.0;
    $clock = static function () use (&$t): float {
        $now = $t;
        $t += 0.7;

        return $now;
    };
    $body = '<p>[빌더페이지내용:probe]</p><p>[빌더페이지내용:other]</p><p>[빌더페이지내용:third]</p>';
    $embed = g7b_embedder($calls, $clock)->embed(['content' => $body, 'content_mode' => 'html'], Audience::caller());
    T::same(true, $embed['degraded'], '실패 표시');
    T::same([['embed-probe', 'caller']], $calls, '예산 안 묶음만 채움');
    T::same([], $embed['segments'][2]['sections'], '예산 넘긴 묶음은 빈 조각');
    T::same(PageEmbedder::BUDGET_SECONDS, 1.2, '예산 1.2초');
});

T::case('2b 5-2 블록 일부 실패 — 그 묶음은 그리고 실패만 표시', function (): void {
    $calls = [];
    $partial = static fn (array $view): array => [BlockDataService::strip($view), true];
    $embed = g7b_embedder($calls, null, $partial)->embed(['content' => '<p>[빌더페이지내용:probe]</p>', 'content_mode' => 'html'], Audience::caller());
    T::same(true, $embed['degraded'], '실패 표시');
    T::same(1, count($embed['segments'][0]['sections']), '섹션은 그대로');
});
