<?php

namespace Plugins\G7\Builder\Schema;

use Plugins\G7\Builder\Support\PageKeys;

/**
 * Schema 1 → 2 (0.9.0 widths) — pure function, applied when a stored layout is read ({@see SchemaMigrator}).
 *
 * Until 0.8.0 a section had two widths: content and full. In home, content was drawn at the inner width of the
 * template's main area (1216px wide at most). 0.9.0 has three: full (the window), outer ("wide", up to 1216px) and
 * content (up to 896px). So that home looks the same after an update, the content width of a home layout becomes
 * outer — a section without a width counts as content. Templates other than home keep content (their content width
 * was the page body, 688px; now 896px). Full keeps its stored value; old values from early builds (narrow, normal, wide) are left for
 * the sanitizer, which turns them into content as before.
 *
 * The page the layout belongs to is the context: `home` converts; a template key, another key or no context
 * (bundled preset files — already schema 2) leaves the layout as it is.
 */
final class WidthScheme
{
    /**
     * @param  array<string, mixed>  $doc  a schema-1 layout (not sanitized yet)
     * @return array<string, mixed>
     */
    public static function upgrade(array $doc, ?string $pageKey): array
    {
        if ($pageKey === null || ! PageKeys::isHome($pageKey) || ! is_array($doc['sections'] ?? null) || ! array_is_list($doc['sections'])) {
            return $doc;
        }

        foreach ($doc['sections'] as $i => $section) {
            if (! is_array($section) || ($section !== [] && array_is_list($section))) {
                continue;
            }

            $settings = $section['settings'] ?? [];

            if (! is_array($settings) || ($settings !== [] && array_is_list($settings))) {
                continue;
            }

            $width = $settings['width'] ?? 'content';

            if ($width === 'content') {
                $settings['width'] = 'outer';
                $doc['sections'][$i]['settings'] = $settings;
            }
        }

        return $doc;
    }
}
