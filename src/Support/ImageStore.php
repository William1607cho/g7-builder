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
 *
 * Which upload an image was made from is remembered apart from the files, in the category {@see INDEX}: one empty
 * entry `<content hash of the upload>.<base name>.ref` per image (the ending keeps an entry from being taken for a picture). Visitors are only ever answered from {@see CATEGORY}
 * and only for a checked image name ({@see response()}), so no public address tells whether a given file was uploaded.
 */
final class ImageStore implements ImageFileStore
{
    public const CATEGORY = 'images';

    /** Not served anywhere: content hash of an upload → the image made from it */
    public const INDEX = 'image-index';

    private const KEY_PATTERN = '/^[a-f0-9]{64}$/D';

    /** An index entry: content hash, base name, {@see ENTRY_END} */
    private const ENTRY_PATTERN = '/^([a-f0-9]{64})\.(.+)\.ref$/D';

    private const ENTRY_END = '.ref';

    private const TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function __construct(private readonly StorageInterface $storage) {}

    /**
     * @param  array<string, string>  $files  file name => bytes
     * @return array{name: string, url: string}
     */
    public function put(string $base, array $files, string $key): array
    {
        $names = ImageRef::fileNames($base);
        if ($names === [] || array_keys($files) !== $names || preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \RuntimeException('image names');
        }
        // names are random, so a name that is there belongs to another image: never written over
        if ($this->storage->exists(self::CATEGORY, $base)) {
            throw new \RuntimeException('image name taken');
        }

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

        // remembered last and only for a whole set; when this cannot be written the image is stored all the same —
        // the same file uploaded again is then simply stored once more
        try {
            $this->storage->put(self::INDEX, $key.'.'.$base.self::ENTRY_END, '');
        } catch (\Throwable) {
            // nothing to undo
        }

        return ['name' => $base, 'url' => ImageRef::PREFIX.$base];
    }

    public function exists(string $base): bool
    {
        return ImageRef::fileNames($base) !== [] && $this->storage->exists(self::CATEGORY, $base);
    }

    public function find(string $key): ?string
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            return null;
        }
        foreach ($this->entries() as $entry) {
            if (preg_match(self::ENTRY_PATTERN, $entry, $m) === 1 && $m[1] === $key) {
                $base = $m[2];
                if ($this->exists($base)) {
                    return $base;
                }
                // an entry whose image is gone finds nothing and is not kept on record
                $this->forget($entry);
            }
        }

        return null;
    }

    /** Takes one index entry away; a failure leaves an entry that finds nothing. */
    private function forget(string $entry): void
    {
        try {
            $this->storage->delete(self::INDEX, $entry);
        } catch (\Throwable) {
            // nothing more to do
        }
    }

    /**
     * @return list<string> names of the files in the index category (entries are `<64 hex>.<base name>.ref`)
     */
    private function entries(): array
    {
        try {
            $paths = $this->storage->files(self::INDEX);
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($paths as $path) {
            $out[] = basename((string) $path);
        }

        return $out;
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

    /**
     * Whether any copy of the image is stored — also the copies a delete that failed half-way left behind (they have no
     * 1280 copy, so {@see exists()} says no and the list does not show them, but they would still be served).
     */
    public function any(string $base): bool
    {
        foreach (ImageRef::fileNames($base) as $name) {
            if ($this->storage->exists(self::CATEGORY, $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deletes every copy. Also takes away what an earlier delete could not ({@see any()}), so trying again clears it.
     */
    public function delete(string $base): bool
    {
        $names = ImageRef::fileNames($base);
        if (! $this->any($base)) {
            return false;
        }
        // what was remembered about it goes first, so the upload it came from is not kept on record whatever happens next
        foreach ($this->entries() as $entry) {
            if (preg_match(self::ENTRY_PATTERN, $entry, $m) === 1 && $m[2] === $base) {
                $this->forget($entry);
            }
        }
        // the 1280 copy first: from then on the image is gone for every reference. A copy that cannot be deleted does
        // not stop the rest from being deleted — a copy left behind would still be served but no longer be listed
        foreach ($names as $name) {
            try {
                $this->storage->delete(self::CATEGORY, $name);
            } catch (\Throwable) {
                // keep deleting the rest; what is left is found below
            }
        }
        // deleted only when no copy is left, whatever the storage said about each delete
        foreach ($names as $name) {
            if ($this->storage->exists(self::CATEGORY, $name)) {
                return false;
            }
        }

        return true;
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
