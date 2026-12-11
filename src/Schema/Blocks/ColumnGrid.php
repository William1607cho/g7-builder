<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * What the item grid blocks share ({@see GridBlock}, {@see StatsBlock}) — phone column classes, the card look (also the
 * board cards', {@see DataBlock}) and the letter tones on a background (also the hero's, {@see HeroBlock}). Their desktop
 * column steps differ (they start at different block widths) and stay in each block.
 */
final class ColumnGrid
{
    public const COLS_MOBILE = ['1' => 'gbuilder:grid-cols-1', '2' => 'gbuilder:grid-cols-2'];

    public const CARD = 'gbuilder:rounded-xl gbuilder:border gbuilder:border-gray-100 gbuilder:bg-white gbuilder:p-5 gbuilder:shadow-sm gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    /** Letter tones of a flat item or a hero ([small, title, text]) on a background (pure white or black — the colours {@see Contrast::toneFor()} picks) */
    public const ON_BACKGROUND = [
        Contrast::ON_DARK => ['gbuilder:text-white', 'gbuilder:text-white', 'gbuilder:text-white'],
        Contrast::ON_LIGHT => ['gbuilder:text-black', 'gbuilder:text-black', 'gbuilder:text-black'],
    ];

    /** The phone column classes for a field value (`$fallback`'s when the value is not known) */
    public static function mobile(mixed $value, string $fallback): string
    {
        return self::COLS_MOBILE[(string) $value] ?? self::COLS_MOBILE[$fallback];
    }
}
