<?php

namespace Plugins\G7\Builder\Support;

/**
 * First check of an uploaded file, shared by {@see IconImage} and {@see ImageUpload} — pure function: not empty, not
 * over the byte limit, and a file name extension of one of the taken types. The reasons are the same words both use
 * (they end message keys: `empty`, `too_large`, `type`).
 */
final class UploadCheck
{
    /**
     * @param  array<string, array{0: list<string>}>  $types  type => [extensions, …]
     * @return array{reason: string|null, type: string|null}
     */
    public static function first(string $bytes, string $extension, int $maxBytes, array $types): array
    {
        if ($bytes === '') {
            return ['reason' => 'empty', 'type' => null];
        }
        if (strlen($bytes) > $maxBytes) {
            return ['reason' => 'too_large', 'type' => null];
        }

        $ext = strtolower($extension);
        $type = null;
        foreach ($types as $t => [$exts]) {
            if (in_array($ext, $exts, true)) {
                $type = $t;
            }
        }

        return $type === null ? ['reason' => 'type', 'type' => null] : ['reason' => null, 'type' => $type];
    }
}
