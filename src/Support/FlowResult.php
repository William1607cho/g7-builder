<?php

namespace Plugins\G7\Builder\Support;

use Throwable;

/**
 * The result shape of the upload and delete flows ({@see IconUploadFlow}, {@see ImageUploadFlow}) — one place, read by
 * the admin controllers' answer ({@see \Plugins\G7\Builder\Http\Controllers\Admin\AdminAnswers}).
 */
final class FlowResult
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{status: int, message: string, data: array<string, mixed>, error: Throwable|null}
     */
    public static function make(int $status, string $message, array $data = [], ?Throwable $error = null): array
    {
        return ['status' => $status, 'message' => $message, 'data' => $data, 'error' => $error];
    }
}
