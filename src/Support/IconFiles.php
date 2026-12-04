<?php

namespace Plugins\G7\Builder\Support;

/**
 * Whether an uploaded icon file is still there (bound to {@see IconStore}; a fake in unit tests).
 */
interface IconFiles
{
    public function exists(string $name): bool;
}
