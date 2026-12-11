<?php

namespace Plugins\G7\Builder\Http\Controllers\Admin;

use App\Helpers\ResponseHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Support\SafeLog;

/**
 * Small helpers the builder's admin controllers share: the signed-in user's id, whole numbers from a request, a write that
 * answers when it fails, and the answer to an upload or delete flow result ({@see \Plugins\G7\Builder\Support\FlowResult}).
 */
trait AdminAnswers
{
    /** Language namespace of the answers' messages */
    private const DOMAIN = 'g7-builder';

    /** Largest whole number taken from a request: 9 digits */
    private const INT_MAX = 999999999;

    /** The signed-in user's id as an int, null when there is none or it is not a number */
    private function userId(Request $request): ?int
    {
        $id = $request->user()?->id;

        return is_int($id) ? $id : (is_numeric($id) ? (int) $id : null);
    }

    /**
     * A whole number from `$min` to {@see INT_MAX}, or its digits as a string (no leading zero); anything else is null.
     */
    private static function intInput(mixed $value, int $min): ?int
    {
        if (is_string($value) && strlen($value) <= 9 && ctype_digit($value) && ($value === '0' || $value[0] !== '0')) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= $min && $value <= self::INT_MAX ? $value : null;
    }

    /**
     * A flow result as the API answer: success under 300, error otherwise, message key `messages.<message>` of the plugin.
     *
     * @param  array{status: int, message: string, data: array<string, mixed>}  $result
     */
    private function answer(array $result): JsonResponse
    {
        $key = 'messages.'.$result['message'];

        return $result['status'] < 300
            ? ResponseHelper::success($key, $result['data'], $result['status'], domain: self::DOMAIN)
            : ResponseHelper::error($key, $result['status'], domain: self::DOMAIN);
    }

    /**
     * Runs a write and gives its answer; an exception becomes the "could not save" answer. The log holds the reason key,
     * the exception's class and its code only (no SQL, no bound values).
     *
     * @param  \Closure(): JsonResponse  $write
     */
    private function write(string $reason, \Closure $write): JsonResponse
    {
        try {
            return $write();
        } catch (\Throwable $e) {
            SafeLog::error($reason, $e);

            return ResponseHelper::error('messages.bundle_write_failed', 500, domain: self::DOMAIN);
        }
    }
}
