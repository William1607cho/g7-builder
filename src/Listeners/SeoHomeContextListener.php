<?php

namespace Plugins\G7\Builder\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Support\PreviewGate;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\FaqState;
use Plugins\G7\Builder\View\PresetPageService;
use Plugins\G7\Builder\View\PublishedPageService;

/**
 * 봇 화면 홈 빌더 데이터 주입 — `core.seo.filter_context` 필터(home-widgets `SeoHomeContextListener` 방식).
 *
 * 봇 렌더는 레이아웃 `meta.seo.data_sources`(템플릿 소유)만 부르므로 overlay 데이터 소스(`gbuilder_page`)는 불리지 않는다.
 * 대신 이 필터가 공개 API 와 같은 서비스 결과를 같은 키·같은 모양(`{success, data}`)으로 넣는다. 자기 사이트로의 HTTP 요청은 없다.
 *
 * 1d-1: 언제나 비회원 기준({@see Audience::guest()})으로 채운다. 코어 SEO 미들웨어는 봇 UA 이면 로그인 세션이 실린 요청에도
 * 돌고(웹 가드 = 세션), 결과를 사용자와 무관한 키(사이트 주소|URL|로케일)로 공용 캐시에 담는다 — 요청 인증 상태로 채우면
 * 회원 전용 게시판 글이 그 캐시를 거쳐 비회원 봇에게 나갈 수 있다(REPORT 4-1 판정). 요청의 인증 상태는 바꾸지 않는다.
 *
 * 1d-2(명령서 4-5): `?preset=<id>` 가 허용 목록 값이면 게시본 대신 그 프리셋을 같은 키·같은 모양으로 넣는다(비회원 기준 그대로,
 * DB 쓰기 없음). 그 밖의 값은 없는 것과 같다. noindex 는 {@see SeoDraftNoindexListener} 가 붙인다. `draft` 는 봇에게 늘 무시된다.
 */
class SeoHomeContextListener implements HookListenerInterface
{
    /** overlay 데이터 소스 id 와 같아야 한다 */
    public const CONTEXT_KEY = 'gbuilder_page';

    public static function getSubscribedHooks(): array
    {
        return [
            'core.seo.filter_context' => [
                'method' => 'fill',
                'type' => 'filter',
                'priority' => 25,
            ],
        ];
    }

    public function handle(...$args): void {}

    /**
     * @param  array<string, mixed>  $context  봇 렌더 컨텍스트
     * @param  array<string, mixed>  $meta  layoutName 등
     * @return array<string, mixed>
     */
    public function fill(array $context, array $meta = []): array
    {
        if (($meta['layoutName'] ?? null) !== 'home') {
            return $context;
        }

        try {
            // 다듬기(TrimStrings) 전 원문으로 판정 — 공개 API 와 같은 규칙(4-5)
            // bundled ids and slot numbers 1–4; a bot is never privileged, so a slot is always its bundled default
            $preset = PreviewGate::decide(PreviewGate::rawQuery(request()->server('QUERY_STRING'), 'preset'), null, null, static fn (object $u): bool => false)['preset'];
            $view = $preset === null ? null : app(PresetPageService::class)->view($preset);
            $tag = $view === null ? null : app(PresetPageService::class)->cacheTag((string) $preset);

            if ($view === null || $tag === null) {
                $view = app(PublishedPageService::class)->view('home');
                $tag = BlockDataCache::NO_PRESET;
            }
            // 게시판 블록 데이터도 같은 서비스로 채운다(봇 = 비회원 기준을 명시, 정렬·자르기는 서버에서 끝).
            $service = app(BlockDataService::class);
            // the bot page shows every FAQ answer open
            $view = FaqState::openAll($service->fill($view, 'home', (int) ($view['revision'] ?? 0), false, Audience::guest(), $tag));
            $context[self::CONTEXT_KEY] = ['success' => true, 'data' => $view];

            // 1e: 로그인 봇이 `g` 없이 빈 칸을 그림 / 1e-2(4-4 #5): 블록 채우기가 예외로 끝나 빈 칸을 그림
            if (app(BlockDataCache::class)->guestMissed() || $service->blocksFailed()) {
                self::markDegraded(request());
            }
        } catch (\Throwable $e) {
            // 봇 렌더 전체를 깨뜨리지 않는다 — 빌더 노드 없이 그려진다(overlay 루트 조건이 거짓).
            SafeLog::warning('bot home context failed', $e);
            // 1e-2(4-4 #5): 채우기가 예외로 끝나 빌더 칸 없이 그린 렌더도 공용 SEO 캐시에 넣지 않게 표시한다(그 응답만).
            // 1e-3(1e-2 검토 F6): 이 catch 는 블록 채우기뿐 아니라 게시본 읽기·프리셋 판정의 예외에도 걸린다 — 일부러 그대로 둔다.
            // 어느 쪽이든 결과는 「빌더 칸 없이 그린 렌더」라, 공용 캐시에 남기지 않는 쪽이 안전하다(캐시를 덜 쓰는 쪽, DECISIONS D-12).
            // 잃는 것은 그 응답 하나의 캐시 저장뿐이고 다음 미스가 다시 그린다.
            self::markDegradedSafely();
        }

        return $context;
    }

    /** 예외 경로에서 부르는 표시 — 표시 자체가 실패해도 봇 렌더를 깨뜨리지 않는다 */
    private static function markDegradedSafely(): void
    {
        try {
            self::markDegraded(request());
        } catch (\Throwable) {
            // 요청 객체를 얻지 못하면 표시할 곳이 없다
        }
    }

    /**
     * 1e(명령서 4-5, 1d-2 검토 보통 #2): 로그인 세션이 실린 봇 요청에서 빌더 비회원 칸(`g`)이 없어 빈 블록으로 그렸으면, 이 렌더를
     * 코어 요청 속성 `seo_render_degraded` 에 더한다 — 코어 SEO 미들웨어·재생성기는 이 값이 비어 있지 않은 렌더를 공용 SEO 캐시에
     * 넣지 않는다(이번 봇에게만 보내고 다음 미스가 다시 그린다. 코어 `SeoMiddleware::handle()`·`SeoRenderer` 가 필터 전에 이 속성을
     * 비운다). 그 응답 하나에만 적용된다. 코어 값(다른 데이터 소스 id)은 지우지 않고 뒤에 더한다.
     */
    public static function markDegraded(object $request): void
    {
        $attributes = $request->attributes ?? null;
        if (! is_object($attributes) || ! method_exists($attributes, 'get') || ! method_exists($attributes, 'set')) {
            return;
        }

        $current = $attributes->get('seo_render_degraded', []);
        $current = is_array($current) ? $current : [];
        if (! in_array(self::CONTEXT_KEY, $current, true)) {
            $current[] = self::CONTEXT_KEY;
        }
        $attributes->set('seo_render_degraded', $current);
    }
}
