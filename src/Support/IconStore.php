<?php

namespace Plugins\G7\Builder\Support;

use App\Contracts\Extension\StorageInterface;
use Plugins\G7\Builder\Schema\IconRef;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Uploaded icon files in the plugin's own storage area (core plugin storage, category `icons` —
 * `storage/app/plugins/g7-builder/icons/`). Outside the plugin code folder, so updates, reinstalls and deactivation keep
 * them; the plugin never deletes them by itself — only a builder manager does, one file at a time.
 *
 * Every name is checked against {@see IconRef::NAME_PATTERN} before it reaches the storage.
 */
final class IconStore implements IconFileStore
{
    public const CATEGORY = 'icons';

    private const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function __construct(private readonly StorageInterface $storage) {}

    /**
     * @return array{name: string, url: string, reused: bool}
     */
    public function put(string $bytes, string $type): array
    {
        $name = IconImage::fileName($bytes, $type);
        $reused = $this->storage->exists(self::CATEGORY, $name);

        if (! $reused && ! $this->storage->put(self::CATEGORY, $name, $bytes)) {
            throw new \RuntimeException('icon write failed');
        }

        return ['name' => $name, 'url' => IconRef::PREFIX.$name, 'reused' => $reused];
    }

    public function exists(string $name): bool
    {
        return self::valid($name) && $this->storage->exists(self::CATEGORY, $name);
    }

    /**
     * @return list<string> file names, sorted
     */
    public function names(): array
    {
        $out = [];
        foreach ($this->storage->files(self::CATEGORY) as $path) {
            $name = basename((string) $path);
            if (self::valid($name)) {
                $out[] = $name;
            }
        }
        sort($out);

        return $out;
    }

    public function delete(string $name): bool
    {
        return self::valid($name) && $this->storage->delete(self::CATEGORY, $name);
    }

    public function response(string $name): ?StreamedResponse
    {
        if (! self::valid($name)) {
            return null;
        }
        return $this->storage->response(self::CATEGORY, $name, $name, self::headers($name));
    }

    /**
     * Response headers of an icon file: the image type from the checked name, never sniffed, and no script or page
     * context even when opened on its own. (The cache header is set where every builder response gets its headers.)
     *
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

    private static function valid(string $name): bool
    {
        return preg_match(IconRef::NAME_PATTERN, $name) === 1;
    }
}
