<?php

namespace Plugins\G7\Builder\Data;

/**
 * Where the gallery and webzine blocks get a board's posts with their thumbnails — {@see BoardGallerySource} is the
 * implementation. An interface for the same reason as {@see BoardSource} (tests put a fake in).
 */
interface GallerySource
{
    /**
     * @param  array{id: int, slug: string, name: string}  $board  a board already found readable for this audience
     * @return array<int, array<string, mixed>>
     */
    public function ofBoard(array $board, Audience $audience): array;
}
