<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\HtmlCleaner;

/**
 * `html` — HTML typed in directly (no scripts). Absorbs the home-widgets `html` widget.
 *
 * Cleaning: on save by field kind `html` (core `App\Seo\HtmlSanitizer`), the same cleaner once more on output
 * ({@see \Plugins\G7\Builder\Data\Blocks\HtmlData}), then the screen engine HtmlContent (DOMPurify) or the bot
 * `html_content` render. Input comes only through the admin API (admin permission `g7-builder.pages.manage`).
 */
final class HtmlBlock extends DataBlock
{
    public function type(): string
    {
        return 'html';
    }

    protected function defaultIcon(): string
    {
        return 'code';
    }

    public function dataClass(): string
    {
        return \Plugins\G7\Builder\Data\Blocks\HtmlData::class;
    }

    protected function ownFields(): array
    {
        return [
            'html' => ['kind' => 'html', 'max' => HtmlCleaner::MAX_LENGTH, 'default' => ''],
        ];
    }
}
