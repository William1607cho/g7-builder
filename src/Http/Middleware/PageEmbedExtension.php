<?php

namespace Plugins\G7\Builder\Http\Middleware;

use App\Enums\PermissionType;
use App\Seo\SeoRenderRequest;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Embed\PageEmbedder;
use Plugins\G7\Builder\Support\BuilderPermission;
use Plugins\G7\Builder\Support\SafeLog;
use Throwable;

/**
 * 일반 페이지 공개 응답에 빌더 묶음 조각(`data.gbuilder_embed`)을 덧붙이는 플러그인 라우트 미들웨어.
 *
 * 붙는 곳은 `plugin.php::getMiddleware()` 의 `targets` 하나뿐이다(페이지 모듈 공개 조회 라우트, `after_core`).
 * 사람 화면 요청과 봇 렌더의 데이터 소스 요청(서버 자기 호출)이 모두 이 길을 지난다.
 *
 * - 응답이 200 JSON 이 아니거나, `data` 가 없거나, 본문에 코드가 없으면 응답 객체를 **건드리지 않는다**(바이트·머리글 그대로).
 * - 덧붙일 때는 `data.gbuilder_embed` 한 칸만 더한다(`data.content` 등 다른 칸은 그대로). 그 응답만 `Cache-Control: private, no-store`
 *   + `Vary` 에 `Authorization`(보는 사람별 블록·안내가 들기 때문). 머리글은 본문을 바꾸기 **전에** 붙이고, 본문 바꾸기가 실패하면
 *   응답(자료·본문·원래 값)은 덧붙이기 전으로 되돌리되 머리글은 남긴다.
 * - 봇 렌더 자기 호출({@see SeoRenderRequest} 서명 머리글)은 언제나 비회원 기준이고 안내를 싣지 않는다. 그 호출에서 채우기가 실패하거나
 *   덧붙이기로 정한 응답의 본문 바꾸기가 실패하면 503 을 돌려준다 — 코어 봇 렌더가 이 데이터 소스를 「일시 장애」로 치고 그 화면을
 *   공용 SEO 캐시에 넣지 않는다.
 * - 그 밖의 빌더 쪽 예외는 원본 응답으로 끝낸다(503 은 위 두 경우만, 로그는 사유 키·예외 클래스만).
 */
final class PageEmbedExtension
{
    public const DEGRADED_STATUS = 503;

    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        try {
            return self::apply($request, $response, app(PageEmbedder::class));
        } catch (Throwable $e) {
            SafeLog::warning('page embed middleware failed', $e);

            return $response;
        }
    }

    /**
     * 응답을 고칠지 정하고 고친다 — 고치지 않을 때는 받은 객체를 그대로 돌려준다.
     */
    public static function apply(Request $request, mixed $response, PageEmbedder $embedder): mixed
    {
        if (! $response instanceof JsonResponse || $response->getStatusCode() !== 200) {
            return $response;
        }

        $payload = $response->getData(true);
        $data = is_array($payload) ? ($payload['data'] ?? null) : null;
        if (! is_array($data)) {
            return $response;
        }

        $loopback = SeoRenderRequest::matches($request);
        // 안내는 사람 화면의 권한자에게만(봇 자기 호출은 비회원 — 붙이지 않음). 판정은 서버에서.
        $notice = ! $loopback && PageEmbedder::noticeAllowed(self::builderManager($request), $data);
        // the bot self-call also opens every FAQ answer
        $embed = $embedder->embed($data, $loopback ? Audience::guest() : Audience::caller(), $notice, $loopback);

        if ($embed === null) {
            return $response;
        }

        if ($loopback && $embed['degraded']) {
            return self::degraded();
        }

        // 본문을 바꾸기 전에 캐시 금지 머리글부터 — 본문을 바꾸다 예외가 나도 캐시 금지 없이 나가지 않는다(안전 쪽).
        $original = (string) $response->getContent();
        $originalValue = $response->original;
        NoStoreResponse::apply($response);

        try {
            $payload['data']['gbuilder_embed'] = $embed;
            $response->setData($payload);
        } catch (Throwable $e) {
            // 결과를 먼저 정하고 로그는 그 뒤에 남긴다(로그 기록이 실패해도 결과는 같다).
            if ($loopback) {
                // 봇 렌더 자기 호출은 채우기 실패와 같게 끝낸다.
                $response = self::degraded();
            } else {
                // 사람 요청은 원래 응답으로 되돌리고 캐시 금지 머리글은 남긴다(덧붙이기를 시작한 응답 — 판정할 수 없으면 안전 쪽).
                // setData() 는 예외 전에 자료·원래 값 칸을 이미 바꿔 두므로 본문 바이트만이 아니라 둘 다 되돌린다.
                self::restore($response, $original, $originalValue);
            }
            self::warn('page embed response update failed', $e);
        }

        return $response;
    }

    /** 경고 로그 — 로그 기록 실패는 삼킨다(응답 결과를 바꾸지 않게) */
    private static function warn(string $reason, Throwable $e): void
    {
        try {
            SafeLog::warning($reason, $e);
        } catch (Throwable) {
            // 기록하지 못함 — 결과는 이미 정해졌다
        }
    }

    /** 봇 렌더 자기 호출의 실패 응답 — 코어 봇 렌더가 「일시 장애」로 치고 공용 SEO 캐시에 넣지 않는다 */
    private static function degraded(): JsonResponse
    {
        $failed = new JsonResponse(['success' => false, 'message' => 'degraded', 'data' => null], self::DEGRADED_STATUS);
        NoStoreResponse::apply($failed);

        return $failed;
    }

    /** 응답의 자료·본문(setJson)과 원래 값 칸을 덧붙이기 전으로 되돌린다 */
    private static function restore(JsonResponse $response, string $json, mixed $value): void
    {
        $response->setJson($json);
        $response->original = $value;
    }

    /** 요청 사용자가 빌더 권한(관리자 권한 종류)을 가졌는가 — 판정 실패는 거짓(안내 없음 쪽) */
    private static function builderManager(Request $request): bool
    {
        try {
            $user = $request->user();

            return is_object($user) && method_exists($user, 'hasPermission')
                && $user->hasPermission(BuilderPermission::MANAGE, PermissionType::Admin) === true;
        } catch (Throwable) {
            return false;
        }
    }
}
