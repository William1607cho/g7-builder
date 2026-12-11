<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * `text` block — a title and body (plain text).
 *
 * - Title: one line, 200 chars
 * - Body: several lines, 5000 chars (line breaks show on screen through `whitespace-pre-line`)
 * - Size: sm, md, lg
 * - Alignment: left, center, right
 */
final class TextBlock implements BlockType
{
    /** size → title class */
    private const TITLE_SIZE = [
        'sm' => 'gbuilder:text-lg',
        'md' => 'gbuilder:text-2xl',
        'lg' => 'gbuilder:text-4xl',
    ];

    /** size → body class */
    private const BODY_SIZE = [
        'sm' => 'gbuilder:text-sm',
        'md' => 'gbuilder:text-base',
        'lg' => 'gbuilder:text-lg',
    ];

    /** alignment → wrapper class */
    private const ALIGN = [
        'left' => 'gbuilder:text-left',
        'center' => 'gbuilder:text-center',
        'right' => 'gbuilder:text-right',
    ];

    private const TITLE_BASE = 'gbuilder:font-bold gbuilder:leading-tight';

    private const BODY_BASE = 'gbuilder:whitespace-pre-line gbuilder:leading-relaxed';

    /**
     * Text colour — no background (template accent, dark marker) / over a dark background / over a light background.
     *
     * Measured against a 4.5:1 contrast target: the title without a background moved from accent 600 (#cf5730, 3.97 on
     * the page) to 700 (#ab4b2b, about 5.3), and body text over a light background from gray-900 (4.28 on #cf5730) to
     * gray-950 like the title (4.85).
     * Tone text is plain white or black — exactly the colours of the server tone check ({@see Contrast::toneFor()}) — so
     * even borderline backgrounds (#757575 to #767676) keep 4.5:1 or more (the better of white and black is at least
     * about 4.58). gray-950 and gray-100 gave 4.19 to 4.43 there.
     */
    private const TITLE_COLOR = [
        '' => 'gbuilder:text-[color:var(--color-primary-700,#1d4ed8)] gbuilder:dark:text-[color:var(--color-primary-400,#60a5fa)]',
        Contrast::ON_DARK => 'gbuilder:text-white',
        Contrast::ON_LIGHT => 'gbuilder:text-black',
    ];

    private const BODY_COLOR = [
        '' => 'gbuilder:text-gray-700 gbuilder:dark:text-gray-300',
        Contrast::ON_DARK => 'gbuilder:text-white',
        Contrast::ON_LIGHT => 'gbuilder:text-black',
    ];

    public function type(): string
    {
        return 'text';
    }

    public function fields(): array
    {
        return [
            'title' => ['kind' => 'text', 'max' => 200, 'default' => ''],
            'body' => ['kind' => 'multiline', 'max' => 5000, 'default' => ''],
            // `row: settings` (admin form only): the two dropdowns are drawn as one table after the body — names on one
            // line, dropdowns on the next (stored data unchanged)
            'size' => ['kind' => 'enum', 'values' => ['sm', 'md', 'lg'], 'default' => 'md', 'row' => 'settings'],
            'align' => ['kind' => 'enum', 'values' => ['left', 'center', 'right'], 'default' => 'left', 'row' => 'settings'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $size = isset(self::TITLE_SIZE[$props['size'] ?? '']) ? $props['size'] : 'md';
        $align = isset(self::ALIGN[$props['align'] ?? '']) ? $props['align'] : 'left';
        $tone = isset(self::TITLE_COLOR[$tone ?? '']) ? (string) $tone : '';
        $title = (string) ($props['title'] ?? '');
        $body = (string) ($props['body'] ?? '');

        return [
            'title' => $title,
            'body' => $body,
            'has_title' => $title !== '',
            'has_body' => $body !== '',
            'wrap_class' => 'gbuilder:flex gbuilder:flex-col gbuilder:gap-2 '.self::ALIGN[$align],
            'title_class' => self::TITLE_BASE.' '.self::TITLE_COLOR[$tone].' '.self::TITLE_SIZE[$size],
            'body_class' => self::BODY_BASE.' '.self::BODY_COLOR[$tone].' '.self::BODY_SIZE[$size],
        ];
    }
}
