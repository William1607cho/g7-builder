<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Store\IconUsage;
use Throwable;

/**
 * What an icon upload or delete answers — no HTTP here, so the decisions are testable. The controller turns the result
 * into the JSON response (message key in the plugin's `messages` file).
 *
 * @phpstan-type Result array{status: int, message: string, data: array<string, mixed>, error: Throwable|null}
 */
final class IconUploadFlow
{
    public function __construct(private readonly IconFileStore $files) {}

    /**
     * @param  callable|null  $encode  replaces the server encoder (tests)
     * @return Result
     */
    public function upload(string $bytes, string $extension, ?callable $encode = null): array
    {
        $check = IconImage::inspect($bytes, $extension);
        if (! $check['ok']) {
            return self::result(422, 'icon_rejected_'.$check['reason']);
        }

        $clean = IconImage::normalize($bytes, (string) $check['type'], $encode);
        if ($clean['bytes'] === null) {
            return self::result(422, 'icon_rejected_'.$clean['reason']);
        }

        try {
            $saved = $this->files->put($clean['bytes'], (string) $check['type']);
        } catch (Throwable $e) {
            return self::result(500, 'icon_save_failed', [], $e);
        }

        return $saved['reused'] ? self::result(200, 'icon_reused', $saved) : self::result(201, 'icon_uploaded', $saved);
    }

    /**
     * @param  string  $usage  {@see IconUsage} current · history · unused
     * @param  bool  $confirmed  `?confirm=history` was sent
     * @return Result
     */
    public function delete(string $name, string $usage, bool $confirmed): array
    {
        if (! $this->files->exists($name)) {
            return self::result(404, 'icon_not_found');
        }
        if ($usage === IconUsage::CURRENT) {
            return self::result(409, 'icon_in_use');
        }
        if ($usage === IconUsage::HISTORY && ! $confirmed) {
            return self::result(409, 'icon_history_confirm');
        }

        return $this->files->delete($name) ? self::result(200, 'icon_deleted', ['deleted' => true]) : self::result(404, 'icon_not_found');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Result
     */
    private static function result(int $status, string $message, array $data = [], ?Throwable $error = null): array
    {
        return ['status' => $status, 'message' => $message, 'data' => $data, 'error' => $error];
    }
}
