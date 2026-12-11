<?php

namespace Plugins\G7\Builder\Support;

/**
 * Told after every write of a layout, so the caches of it can be cleared. The editing service only knows this interface
 * (unit tests put a fake in); {@see PageInvalidator} is the one real implementation.
 */
interface Invalidator
{
    /** The published layout changed (published, saved directly or deleted) */
    public function published(string $pageKey): void;

    /** Only the draft changed; the published layout is the same */
    public function draftChanged(string $pageKey): void;
}
