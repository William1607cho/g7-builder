<?php

namespace Plugins\G7\Builder\Support;

use App\Contracts\Extension\StorageInterface;
use Plugins\G7\Builder\Schema\ImageRef;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files of uploaded images in the plugin's own storage area (core plugin storage, category `images` —
 * `storage/app/plugins/g7-builder/images/`, next to the icons and apart from them). Outside the plugin code folder, so
 * updates, reinstalls and deactivation keep them; the plugin never deletes them by itself — only a builder manager
 * does, one image at a time (all its copies together).
 *
 * Every name is checked against the shape the server itself gives ({@see ImageRef::parse()}) before it reaches the storage.
 */
final class ImageStore implements ImageFileStore
{
    public const CATEGORY = 'images';

    private const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function __construct(private readonly StorageInterface $storage) {}

    /**
     * @param  array<string, string>  $files  file name => bytes
     * @return array{name: string, url: string, reused: bool}
     */
    public function put(string $base, array $files): array
    {
        $names = ImageRef::fileNames($base);
        if ($names === [] || array_keys($files) !== $names) {
            throw new \RuntimeException('image names');
        }
        $reused = $this->exists($base);

        if (! $reused) {
            // the 1280 copy is the one a reference points at: written last, so a reference never finds a half-written set
            // a set that could not be written whole is taken away again, whether the storage said no or threw
            try {
                foreach (array_reverse($names) as $name) {
                    if (! $this->storage->put(self::CATEGORY, $name, $files[$name])) {
                        throw new \RuntimeException('image write failed');
                    }
                }
            } catch (\Throwable $e) {
                foreach ($names as $written) {
                    try {
                        $this->storage->delete(self::CATEGORY, $written);
                    } catch (\Throwable) {
                        // keep taking the rest away
                    }
                }

                throw $e;
            }
        }

        return ['name' => $base, 'url' => ImageRef::PREFIX.$base, 'reused' => $reused];
    }

    public function exists(string $base): bool
    {
        return ImageRef::fileNames($base) !== [] && $this->storage->exists(self::CATEGORY, $base);
    }

    /**
     * Every stored image: base name with the number and total size of its files.
     *
     * @return list<array{name: string, files: int, bytes: int}> sorted by name
     */
    public function items(): array
    {
        $sizes = [];
        $root = rtrim($this->storage->getBasePath(self::CATEGORY), '/');
        foreach ($this->storage->files(self::CATEGORY) as $path) {
            $name = basename((string) $path);
            $p = ImageRef::parse($name);
            if ($p === null) {
                continue;
            }
            $size = @filesize($root.'/'.$name);
            $sizes[$p['base']][] = is_int($size) ? $size : 0;
        }
        $out = [];
        foreach ($sizes as $base => $list) {
            // an image is there when its 1280 copy is (a set is written with that copy last)
            if ($this->storage->exists(self::CATEGORY, $base)) {
                $out[] = ['name' => (string) $base, 'files' => count($list), 'bytes' => array_sum($list)];
            }
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $out;
    }

    public function delete(string $base): bool
    {
        $names = ImageRef::fileNames($base);
        if ($names === [] || ! $this->storage->exists(self::CATEGORY, $base)) {
            return false;
        }
        // the 1280 copy first: from then on the image is gone for every reference
        foreach ($names as $name) {
            $this->storage->delete(self::CATEGORY, $name);
        }

        return ! $this->storage->exists(self::CATEGORY, $base);
    }

    public function response(string $name): ?StreamedResponse
    {
        if (ImageRef::parse($name) === null) {
            return null;
        }

        return $this->storage->response(self::CATEGORY, $name, $name, self::headers($name));
    }

    /**
     * Response headers of an image file: the type from the checked name, never sniffed, and no script or page context
     * even when opened on its own. (The cache header is set where every builder response gets its headers.)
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
}
