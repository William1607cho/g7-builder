<?php

namespace Plugins\G7\Builder\Schema;

/**
 * HTML block cleaning — handed to the core `App\Seo\HtmlSanitizer` (the same cleaner as the home-widgets HTML widget).
 * Taken from the g7-home-widgets v0.5.0 HTML widget class (copied; only the namespace changed).
 *
 * The core cleaner ports the DOMPurify settings of the browser HtmlContent: script, style, iframe, svg and similar
 * elements are removed whole, on* attributes are removed, schemes outside the allow list (javascript: …) are removed,
 * and data: is kept only for non-SVG images.
 *
 * When: on save (sanitizer field kind `html`), on read (the published layout is cleaned again) and on output
 * ({@see \Plugins\G7\Builder\Data\Blocks\HtmlData}) the same cleaner runs again. The screen then passes it through the
 * engine HtmlContent (DOMPurify) once more.
 *
 * The core class is internal and may go away (a point to check after core:update). Without it an empty string comes
 * back (nothing shown — the safe side).
 */
final class HtmlCleaner
{
    public const MAX_LENGTH = 20000;

    public const SANITIZER = 'App\\Seo\\HtmlSanitizer';

    public static function available(): bool
    {
        return class_exists(self::SANITIZER);
    }

    public static function clean(mixed $html, int $max = self::MAX_LENGTH): string
    {
        if (! is_string($html) || $html === '' || ! self::available()) {
            return '';
        }

        $class = self::SANITIZER;
        $sanitizer = function_exists('app') ? app($class) : new $class;

        return (string) $sanitizer->sanitize(mb_substr($html, 0, max(1, $max)));
    }
}
