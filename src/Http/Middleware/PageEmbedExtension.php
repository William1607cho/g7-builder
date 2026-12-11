<?php

namespace Plugins\G7\Builder\Http\Middleware;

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
 * Plugin route middleware that adds the builder's template pieces (`data.gbuilder_embed`) to a general page's public
 * answer.
 *
 * It is attached in one place only, the `targets` of `plugin.php::getMiddleware()` (the page module's public read route,
 * `after_core`). Visitor requests and the bot renderer's data source requests (the server calling itself) both pass here.
 *
 * - When the answer is not a 200 JSON, has no `data`, or the body holds no code, the response object is **not touched**
 *   (bytes and headers as they are).
 * - When it adds, it adds the one field `data.gbuilder_embed` (`data.content` and the rest stay). Only that answer gets
 *   `Cache-Control: private, no-store` and `Authorization` in `Vary` (it carries blocks and notices for this viewer). The
 *   headers are set **before** the body is changed; if changing the body fails, the answer (data, body and original value)
 *   goes back to what it was and the headers stay.
 * - The bot renderer's call to itself (the signed header of {@see SeoRenderRequest}) is always read as a guest and
 *   carries no notice. When filling fails there, or the body of an answer it decided to add to cannot be changed, the
 *   answer is 503 — the core's bot renderer then takes this data source as temporarily down and does not put the page into
 *   the shared SEO cache.
 * - Any other exception on the builder's side ends with the original answer (503 only in the two cases above; the log
 *   holds only a reason key and the exception class).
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
     * Decides whether to change the answer, and changes it — otherwise gives back the very object it was given.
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
        // a notice only for someone entitled to it on the visitor screen (the bot's own call is a guest); decided here
        $notice = ! $loopback && PageEmbedder::noticeAllowed(self::builderManager($request), $data);
        // the bot self-call also opens every FAQ answer
        $embed = $embedder->embed($data, $loopback ? Audience::guest() : Audience::caller(), $notice, $loopback);

        if ($embed === null) {
            return $response;
        }

        if ($loopback && $embed['degraded']) {
            return self::degraded();
        }

        // the no-store headers come before the body is changed: if changing it fails, nothing goes out without them
        $original = (string) $response->getContent();
        $originalValue = $response->original;
        NoStoreResponse::apply($response);

        try {
            $payload['data']['gbuilder_embed'] = $embed;
            $response->setData($payload);
        } catch (Throwable $e) {
            // settle the answer first and log after it (a failing log does not change the answer)
            if ($loopback) {
                // the bot's own call ends the same way as a failed fill
                $response = self::degraded();
            } else {
                // a visitor gets the original answer back, with the no-store headers kept (adding had begun — the safe
                // side). setData() has already changed the data and the original value before it throws, so both are put
                // back, not only the body bytes.
                self::restore($response, $original, $originalValue);
            }
            self::warn('page embed response update failed', $e);
        }

        return $response;
    }

    /** Warning log — a failure to log is swallowed (it must not change the answer) */
    private static function warn(string $reason, Throwable $e): void
    {
        try {
            SafeLog::warning($reason, $e);
        } catch (Throwable) {
            // not logged — the answer is settled already
        }
    }

    /** The failed answer to the bot's own call: the core's bot renderer keeps that page out of the shared SEO cache */
    private static function degraded(): JsonResponse
    {
        $failed = new JsonResponse(['success' => false, 'message' => 'degraded', 'data' => null], self::DEGRADED_STATUS);
        NoStoreResponse::apply($failed);

        return $failed;
    }

    /** Puts the answer's data and body (setJson) and its original value back to what they were */
    private static function restore(JsonResponse $response, string $json, mixed $value): void
    {
        $response->setJson($json);
        $response->original = $value;
    }

    /** Does the requesting user hold the builder permission? When it cannot be told: no (no notice) */
    private static function builderManager(Request $request): bool
    {
        try {
            return BuilderPermission::heldBy($request->user());
        } catch (Throwable) {
            return false;
        }
    }
}
