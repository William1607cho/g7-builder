<?php

namespace Plugins\G7\Builder\Support;

/**
 * Writing and deleting uploaded icon files (bound to {@see IconStore}; a fake in unit tests).
 */
interface IconFileStore extends IconFiles
{
    /**
     * @return array{name: string, url: string, reused: bool}
     */
    public function put(string $bytes, string $type): array;

    public function delete(string $name): bool;
}
