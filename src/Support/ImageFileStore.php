<?php

namespace Plugins\G7\Builder\Support;

/**
 * Writing and deleting the files of uploaded images (bound to {@see ImageStore}; a fake in unit tests).
 */
interface ImageFileStore extends ImageFiles
{
    /**
     * @param  array<string, string>  $files  file name => bytes (every copy of one image)
     * @return array{name: string, url: string, reused: bool}
     */
    public function put(string $base, array $files): array;

    /** Deletes every copy of the image. */
    public function delete(string $base): bool;
}
