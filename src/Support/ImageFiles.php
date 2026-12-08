<?php

namespace Plugins\G7\Builder\Support;

/**
 * Whether the files of an uploaded image are still there, by base name (bound to {@see ImageStore}; a fake in unit tests).
 */
interface ImageFiles
{
    public function exists(string $base): bool;
}
