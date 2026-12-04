<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Template settings (layout top-level `options`, schema 2) — fields that belong to the whole template, not a section.
 *
 * - `hide_page_title` (bool, default on): while a template drawn inside a general page has it on, that page's title row
 *   (title, version badge) and published date are hidden on screen (the h1 stays in the document; builder CSS). Home has
 *   no linked page, so the field is not used there.
 *
 * Fields are kept only when given (`optional`): layouts saved without them keep their exact stored form and read as the
 * defaults. The admin form generator reads these declarations too.
 */
final class TemplateOptions
{
    /** Top-level key in the layout */
    public const KEY = 'options';

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function fields(): array
    {
        return [
            'hide_page_title' => ['kind' => 'bool', 'default' => true, 'optional' => true],
        ];
    }

    /**
     * Whether a template hides the title of the general page it is drawn in — missing or malformed means on.
     *
     * @param  array<string, mixed>  $config  a sanitized layout
     */
    public static function hidePageTitle(array $config): bool
    {
        $value = is_array($config[self::KEY] ?? null) ? ($config[self::KEY]['hide_page_title'] ?? null) : null;

        return is_bool($value) ? $value : true;
    }
}
