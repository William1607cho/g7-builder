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

/**
 * 본문을 바꾸는 순간의 Cache-Control 을 남기는 응답(머리글 순서 시험). `$throw` 면 Laravel 의 인코딩 실패처럼
 * 원래 값·자료 칸을 이미 바꾼 뒤(본문은 그대로) 예외를 낸다.
 */
class G7bOrderResponse extends JsonResponse
{
    public ?string $cacheControlAtSet = null;

    public bool $throw = false;

    public function setData(mixed $data): static
    {
        $this->cacheControlAtSet = $this->headers->get('Cache-Control');
        if ($this->throw) {
            $this->original = $data;
            $this->data = (string) json_encode(['broken' => true], $this->options);

            throw new InvalidArgumentException('가짜 인코딩 실패 /secret/path');
        }

        return parent::setData($data);
    }
}

function g7b_order_response(string $content, bool $throw = false): G7bOrderResponse
{
    $plain = g7b_page_response($content);
    $res = new G7bOrderResponse($plain->getData(true), 200, ['Cache-Control' => 'no-cache, private', 'Vary' => 'Accept-Encoding'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $res->throw = $throw;

    return $res;
}

/**
 * 미들웨어 전체 경로(handle)의 머리글 순서·실패 경로 판정 — 어긋난 곳 목록(변이 시험도 같은 판정을 쓴다).
 *
 * @return list<string>
 */
function g7b_header_mismatches(string $class): array
{
    $bad = [];
    $calls = [];
    $GLOBALS['g7b_app'][PageEmbedder::class] = g7b_embedder($calls);
    $run = static fn (mixed $res): mixed => (new $class)->handle(new Request, static fn () => $res);

    // 1) 덧붙이는 응답 — 본문을 바꾸는 순간 이미 캐시 금지 머리글
    $ok = g7b_order_response(G7B_EMBED_BODY);
    $out = $run($ok);
    if ($ok->cacheControlAtSet !== 'private, no-store') {
        $bad[] = '본문을 바꿀 때 Cache-Control = '.var_export($ok->cacheControlAtSet, true);
    }
    if (($out->getData(true)['data']['gbuilder_embed'] ?? null) === null || $out->headers->get('Cache-Control') !== 'private, no-store') {
        $bad[] = '성공 — 덧붙임 또는 머리글 없음';
    }

    // 2) 본문 바꾸기 실패 — 같은 객체, 원래 본문 바이트, 캐시 금지 머리글은 남김(안전 쪽), 경고 로그(메시지 없음)
    $broken = g7b_order_response(G7B_EMBED_BODY, true);
    $orig = $broken->getContent();
    $origData = $broken->getData(true);
    $origValue = $broken->getOriginalContent();
    $before = count(Illuminate\Support\Facades\Log::$records);
    $out2 = $run($broken);
    $logs = array_slice(Illuminate\Support\Facades\Log::$records, $before);
    if ($out2 !== $broken || $out2->getContent() !== $orig || $out2->getStatusCode() !== 200) {
        $bad[] = '실패 — 원래 본문 그대로가 아님';
    }
    // 응답 객체 안의 자료·원래 값도 원래대로(바깥 미들웨어가 getData()·getOriginalContent() 로 다시 써도 원래 본문)
    if ($out2->getData(true) !== $origData) {
        $bad[] = '실패 — getData() 가 원래 배열과 다름';
    }
    if ($out2->getOriginalContent() !== $origValue) {
        $bad[] = '실패 — 원래 값 칸이 원래와 다름';
    }
    if ($out2->headers->get('Cache-Control') !== 'private, no-store' || $out2->headers->get('Vary') !== 'Accept-Encoding, Authorization') {
        $bad[] = '실패 — 캐시 금지 머리글 없음: '.var_export($out2->headers->all(), true);
    }
    if ($logs === [] || str_contains((string) json_encode($logs, JSON_UNESCAPED_UNICODE), '가짜 인코딩 실패')) {
        $bad[] = '실패 — 경고 로그 없음 또는 메시지 노출';
    }

    // 3) 손대지 않는 응답(코드 없음·비 200) — 머리글·본문 그대로
    foreach ([g7b_page_response('<p>그냥 글</p>'), g7b_page_response(G7B_EMBED_BODY, 'html', 404)] as $res) {
        $snap = [$res->getContent(), $res->headers->all()];
        $o = $run($res);
        if ([$o->getContent(), $o->headers->all()] !== $snap) {
            $bad[] = '손대지 않는 응답의 머리글·본문이 바뀜';
        }
    }
    unset($GLOBALS['g7b_app'][PageEmbedder::class]);

    return $bad;
}

T::case('페이지 API 덧붙이기 — 캐시 금지 머리글을 본문보다 먼저, 본문 바꾸기 실패면 원래 본문 + 머리글 남김', function (): void {
    T::same([], g7b_header_mismatches(PageEmbedExtension::class), '머리글 순서·실패 경로·손대지 않는 응답');
});

/**
 * 봇 렌더 자기 호출에서 본문 바꾸기가 실패할 때 — 어긋난 곳 목록(변이 시험도 같은 판정을 쓴다).
 *
 * @return list<string>
 */
function g7b_loopback_update_mismatches(string $class): array
{
    $bad = [];
    $calls = [];
    $loop = new Request([SeoRenderRequest::HEADER => SeoRenderRequest::TEST_SIGNATURE]);
    $broken = g7b_order_response(G7B_EMBED_BODY, true);
    $orig = $broken->getContent();
    $out = $class::apply($loop, $broken, g7b_embedder($calls));
    if ($out->getStatusCode() !== PageEmbedExtension::DEGRADED_STATUS) {
        $bad[] = '루프백 실패 — 상태 '.$out->getStatusCode();
    }
    if ($out->getContent() === $orig || str_contains($out->getContent(), '빌더페이지내용')) {
        $bad[] = '루프백 실패 — 원래 본문(코드 글자)이 나감';
    }
    if ($out->headers->get('Cache-Control') !== 'private, no-store') {
        $bad[] = '루프백 실패 — 캐시 금지 머리글 없음';
    }
    if (str_contains($out->getContent(), '가짜 인코딩 실패')) {
        $bad[] = '루프백 실패 — 예외 메시지 노출';
    }

    // 서명이 틀린 요청(사람 요청과 같음)은 원래 본문 200 그대로
    $forged = new Request([SeoRenderRequest::HEADER => 'forged']);
    $human = g7b_order_response(G7B_EMBED_BODY, true);
    $horig = $human->getContent();
    $hout = $class::apply($forged, $human, g7b_embedder($calls));
    if ($hout !== $human || $hout->getStatusCode() !== 200 || $hout->getContent() !== $horig) {
        $bad[] = '사람 요청 실패 — 원래 본문 200 이 아님';
    }

    // 루프백이라도 코드 없는 페이지는 손대지 않음(원래 경로 그대로)
    $plain = g7b_order_response('<p>그냥 글</p>', true);
    $psnap = [$plain->getContent(), $plain->headers->all(), $plain->getStatusCode()];
    $pout = $class::apply($loop, $plain, g7b_embedder($calls));
    if ($pout !== $plain || [$pout->getContent(), $pout->headers->all(), $pout->getStatusCode()] !== $psnap) {
        $bad[] = '코드 없는 페이지가 바뀜';
    }

    // 로그 기록까지 실패해도 결과는 같음(미들웨어 전체 경로)
    $GLOBALS['g7b_app'][PageEmbedder::class] = g7b_embedder($calls);
    $hb = g7b_order_response(G7B_EMBED_BODY, true);
    $hData = $hb->getData(true);
    $hValue = $hb->getOriginalContent();
    Illuminate\Support\Facades\Log::$fail = true;
    try {
        $lb = (new $class)->handle($loop, static fn () => g7b_order_response(G7B_EMBED_BODY, true));
        $ho = (new $class)->handle(new Request, static fn () => $hb);
        if ($lb->getStatusCode() !== PageEmbedExtension::DEGRADED_STATUS) {
            $bad[] = '로그 실패 — 루프백 상태 '.$lb->getStatusCode();
        }
        if ($ho->getStatusCode() !== 200 || $ho->getData(true) !== $hData || $ho->getOriginalContent() !== $hValue) {
            $bad[] = '로그 실패 — 사람 요청 되돌리기 안 됨';
        }
    } catch (Throwable) {
        $bad[] = '로그 실패 — 예외가 미들웨어 밖으로 나감';
    } finally {
        Illuminate\Support\Facades\Log::$fail = false;
        unset($GLOBALS['g7b_app'][PageEmbedder::class]);
    }

    return $bad;
}

T::case('봇 렌더 자기 호출 — 본문 바꾸기가 실패해도 503(채우기 실패와 같음), 사람 요청·코드 없는 페이지는 그대로', function (): void {
    T::same([], g7b_loopback_update_mismatches(PageEmbedExtension::class), '루프백 본문 바꾸기 실패');
});

T::case('봇 렌더 자기 호출 본문 바꾸기 실패 — 변이 시험: 503 분기 빠짐·늘 503·조건 뒤집힘·로그 먼저·로그 감싸기 빠짐이면 잡힌다', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Middleware/PageEmbedExtension.php');
    $branch = "            if (\$loopback) {\n                // 봇";
    $first = '            // 결과를 먼저 정하고';
    $warn = "self::warn('page embed response update failed', \$e);";
    $mutants = [
        'G7bLbMutNone' => [$branch, "            if (false) {\n                // 봇"],
        'G7bLbMutAlways' => [$branch, "            if (true) {\n                // 봇"],
        'G7bLbMutInverted' => [$branch, "            if (! \$loopback) {\n                // 봇"],
        'G7bLbMutLogFirst' => [$first, "            SafeLog::warning('page embed response update failed', \$e);\n".$first],
        'G7bLbMutBareLog' => [$warn, "SafeLog::warning('page embed response update failed', \$e);"],
    ];
    foreach ($mutants as $ns => [$from, $to]) {
        $code = str_replace('namespace Plugins\\G7\\Builder\\Http\\Middleware;', "namespace {$ns};\nuse Plugins\\G7\\Builder\\Http\\Middleware\\NoStoreResponse;", $src, $nsCount);
        $code = str_replace($from, $to, $code, $count);
        T::same([1, 1], [$nsCount, $count], "{$ns}: 이름공간·변이 자리 있음");
        eval('?>'.$code);
        T::true(g7b_loopback_update_mismatches($ns.'\\PageEmbedExtension') !== [], "변이 {$ns} 잡힘");
    }
});

T::case('페이지 API 덧붙이기 — 변이 시험: 머리글을 뒤로·본문 되돌리기 빠짐·늘 머리글이면 잡힌다', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Http/Middleware/PageEmbedExtension.php');
    $mutants = [
        'G7bMwMutLate' => [["        NoStoreResponse::apply(\$response);\n\n        try {", '$response->setData($payload);'], ['        try {', '$response->setData($payload); NoStoreResponse::apply($response);']],
        'G7bMwMutNoRestore' => [['self::restore($response, $original, $originalValue);'], ['']],
        'G7bMwMutBytesOnly' => [['self::restore($response, $original, $originalValue);'], ['$response->setContent($original);']],
        'G7bMwMutNoValue' => [['$response->original = $value;'], ['']],
        'G7bMwMutAlways' => [["        if (\$embed === null) {"], ["        NoStoreResponse::apply(\$response);\n        if (\$embed === null) {"]],
    ];
    foreach ($mutants as $ns => [$from, $to]) {
        $code = str_replace('namespace Plugins\\G7\\Builder\\Http\\Middleware;', "namespace {$ns};\nuse Plugins\\G7\\Builder\\Http\\Middleware\\NoStoreResponse;", $src, $nsCount);
        $code = str_replace($from, $to, $code, $count);
        T::same([1, true], [$nsCount, $count >= count($from)], "{$ns}: 이름공간·변이 자리 있음");
        eval('?>'.$code);
        T::true(g7b_header_mismatches($ns.'\\PageEmbedExtension') !== [], "변이 {$ns} 잡힘");
    }
});
