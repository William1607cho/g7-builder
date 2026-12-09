<?php

namespace Plugins\G7\Builder\Support;

/**
 * Writing and deleting the files of uploaded images (bound to {@see ImageStore}; a fake in unit tests).
 */
interface ImageFileStore extends ImageFiles
{
    /**
     * The stored image that was made from the upload with this content key, if it is still there. The key is kept
     * where no public address reads it.
     *
     * @param  string  $key  64 hex digits (the content hash of the uploaded bytes)
     * @return string|null base name
     */
    public function find(string $key): ?string;

    /**
     * @param  array<string, string>  $files  file name => bytes (every copy of one image)
     * @param  string  $key  content key of the upload the copies were made from, remembered for {@see find()}
     * @return array{name: string, url: string}
     *
     * @throws \RuntimeException when the name is not a planned one, is already taken, or a file cannot be written
     */
    public function put(string $base, array $files, string $key): array;

    /** Whether any copy of the image is stored, even without the copy a reference points at (left by a failed delete). */
    public function any(string $base): bool;

    /**
     * Deletes every copy of the image and what was remembered about it.
     *
     * @return bool true only when there was something to delete and no copy is left
     */
    public function delete(string $base): bool;
}
