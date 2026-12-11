<?php

namespace Plugins\G7\Builder\Data\Blocks;

use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Schema\HtmlCleaner;

/**
 * HTML block data — cleaned once more on output (the output side of "once on save, once on output").
 * Taken from `data()` of the g7-home-widgets v0.5.0 HTML widget (the same cleaner, `HomeHtml::sanitize` there).
 */
final class HtmlData implements BlockData
{
    public function usesBoards(): bool
    {
        return false;
    }

    public function data(array $input, array $boards, Audience $audience): array
    {
        return ['html' => HtmlCleaner::clean($input['html'] ?? '')];
    }
}
