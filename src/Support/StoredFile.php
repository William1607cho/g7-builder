<?php

namespace Plugins\G7\Builder\Support;

/**
 * Response headers of an uploaded file served to visitors (icons and images alike) — one place for the policy: the
 * image type from the checked name, never sniffed, and no script or page context even when opened on its own. (The
 * cache header is set where every builder response gets its headers.)
 */
final class StoredFile
{
    private const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    /**
     * @return array<string, string>
     */
    public static function headers(string $name): array
    {
        return [
            'Content-Type' => self::TYPES[pathinfo($name, PATHINFO_EXTENSION)] ?? 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];
    }
}
