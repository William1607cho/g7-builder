<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\YoutubeUrl;

/**
 * `youtube` — one YouTube video or playlist.
 *
 * - Address: {@see YoutubeUrl} (video, shorts, live, embed or a playlist on its own). An address that is not taken
 *   draws nothing.
 * - First there is only the thumbnail and a play button; the player (`www.youtube-nocookie.com`) is made when the
 *   button is pressed. A playlist has no thumbnail: a dark box with the play button.
 * - Shape: 16:9 (default), 4:3 or upright 9:16. A shorts address is always upright. Upright is at most 360px wide,
 *   centred; the others are as wide as the place they are in (the section's width and the column's).
 * - Height (not for upright): "fit the video" (default — the height that goes with the width) or a height in
 *   pixels ({@see HEIGHT_MIN}–{@see HEIGHT_MAX}). With a set height the video stays as wide as the block and is
 *   centred up and down: a block flatter than the video cuts it at the top and bottom, a taller one leaves the black
 *   of the box above and below. The thumbnail and the player follow the same rule, so pressing play moves nothing.
 *   When the video is cut, the player's bar is cut with it (the admin form says so); the player frame gets keyboard
 *   focus when play is pressed. A bot, which draws no player, gets the box at the default height whatever was set.
 * - Start time in seconds (0 = the one in the address, if any). No autoplay field.
 * - Title: the name of the player frame and of the play button (empty: a default from the language file).
 * - Bots get the thumbnail, a link to the video and the caption — no frame.
 *
 * Every address on the page is put together from the checked id; the typed address is only kept to be read again.
 */
final class YoutubeBlock implements BlockType
{
    public const TEXT_MAX = 120;

    public const TITLE_MAX = 100;

    public const HEIGHT_MIN = 160;

    public const HEIGHT_MAX = 1200;

    public const HEIGHT_DEFAULT = 400;

    /**
     * In use in the admin form only while the video is not upright (the shape field, or a shorts address — looked for
     * in the path only, before any `?` or `#`).
     */
    private const UPRIGHT = "(blk.props?.aspect ?? 'wide') === 'tall' || String(blk.props?.url ?? '').split('?')[0].split('#')[0].includes('/shorts/')";

    /** shape => ratio */
    private const RATIO = [
        'wide' => 'gbuilder:aspect-video',
        'classic' => 'gbuilder:aspect-[4/3]',
        'tall' => 'gbuilder:aspect-[9/16]',
    ];

    private const BOX = 'gbuilder:relative gbuilder:mx-auto gbuilder:w-full gbuilder:overflow-hidden gbuilder:rounded-xl gbuilder:bg-black';

    /** The player or the thumbnail filling a box that has the video's ratio */
    private const FILL = 'gbuilder:absolute gbuilder:inset-0 gbuilder:size-full';

    /** The player or the thumbnail in a box of a set height: as wide as the box, its own ratio, centred up and down */
    private const CENTRED = 'gbuilder:absolute gbuilder:left-0 gbuilder:top-1/2 gbuilder:h-auto gbuilder:w-full gbuilder:-translate-y-1/2';

    public function type(): string
    {
        return 'youtube';
    }

    public function fields(): array
    {
        return [
            'url' => ['kind' => 'youtube', 'default' => ''],
            // `row: settings` (admin form only): the shape, the height pair and the start time are drawn as one table
            // after the address, title and caption (stored data unchanged). In the table the height pair is dimmed for an
            // upright video instead of hidden; the height note keeps its old condition (not shown for an upright video)
            'aspect' => ['kind' => 'enum', 'values' => array_keys(self::RATIO), 'default' => 'wide', 'row' => 'settings'],
            // a block saved without these reads as "fit the video"
            'height_mode' => ['kind' => 'enum', 'values' => ['auto', 'fixed'], 'default' => 'auto', 'hide_when' => self::UPRIGHT, 'row' => 'settings'],
            'height' => ['kind' => 'int', 'min' => self::HEIGHT_MIN, 'max' => self::HEIGHT_MAX, 'default' => self::HEIGHT_DEFAULT, 'show_when' => ['height_mode', 'fixed'], 'hide_when' => self::UPRIGHT, 'note' => 'youtube_height_note', 'note_always' => true, 'row' => 'settings'],
            'start' => ['kind' => 'int', 'min' => 0, 'max' => YoutubeUrl::START_MAX, 'default' => 0, 'note' => 'youtube_start_note', 'row' => 'settings'],
            // the note under it says what the title names (admin form only)
            'title' => ['kind' => 'text', 'max' => self::TITLE_MAX, 'default' => '', 'note' => 'youtube_title_note'],
            'caption' => ['kind' => 'text', 'max' => self::TEXT_MAX, 'default' => ''],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $str = static fn (string $k): string => is_string($props[$k] ?? null) ? $props[$k] : '';
        $read = YoutubeUrl::from(YoutubeUrl::parse($props['url'] ?? null), is_int($props['start'] ?? null) ? $props['start'] : 0);
        if (! $read['ok']) {
            return ['wrap_class' => 'gbuilder:w-full', 'has_video' => false];
        }
        $shape = $read['vertical'] ? 'tall' : (isset(self::RATIO[$str('aspect')]) ? $str('aspect') : 'wide');
        $tall = $shape === 'tall';
        $fixed = ! $tall && ($props['height_mode'] ?? 'auto') === 'fixed';
        $height = is_int($props['height'] ?? null) && $props['height'] >= self::HEIGHT_MIN && $props['height'] <= self::HEIGHT_MAX ? $props['height'] : self::HEIGHT_DEFAULT;
        // a set height: the box has the height and the player (or the thumbnail) keeps the ratio inside it
        // (the class is written out in full: the style sheet is built from the class names found in the source)
        $box = $fixed ? 'gbuilder:h-[var(--gbuilder-yt-h,400px)]' : self::RATIO[$shape].($tall ? ' gbuilder:max-w-[360px]' : '');
        $media = $fixed ? self::CENTRED.' '.self::RATIO[$shape] : self::FILL;

        return [
            'wrap_class' => 'gbuilder:w-full',
            'has_video' => true,
            'is_playlist' => $read['kind'] === 'playlist',
            'shape' => $shape,
            'embed' => $read['embed'],
            'watch' => $read['watch'],
            'thumb' => $read['thumb'], 'has_thumb' => $read['thumb'] !== '',
            'frame_title' => $str('title'),
            // the words of the link a bot gets: the title, or the service's own name (the same in every language)
            'link_text' => $str('title') !== '' ? $str('title') : 'YouTube',
            // the pixel value the page script hands to the box as a CSS variable ('' = the box has the video's ratio)
            'height_px' => $fixed ? $height.'px' : '',
            'box_class' => self::BOX.' '.$box,
            'button_class' => 'gbuilder:group gbuilder:absolute gbuilder:inset-0 gbuilder:flex gbuilder:size-full gbuilder:cursor-pointer gbuilder:items-center gbuilder:justify-center gbuilder:border-0 gbuilder:bg-transparent gbuilder:p-0 gbuilder:focus-visible:outline-4 gbuilder:focus-visible:-outline-offset-4 gbuilder:focus-visible:outline-blue-400',
            'thumb_class' => $media.' gbuilder:object-cover',
            'badge_class' => 'gbuilder:relative gbuilder:flex gbuilder:size-16 gbuilder:items-center gbuilder:justify-center gbuilder:rounded-full gbuilder:bg-black/75 gbuilder:text-white gbuilder:ring-2 gbuilder:ring-white/80 gbuilder:group-hover:bg-red-600',
            'icon_class' => 'gbuilder:ml-1 gbuilder:size-6',
            'player_class' => $media.' gbuilder:border-0',
            // what a bot gets instead of the player: the thumbnail inside a link to the video
            'link_class' => 'gbuilder:flex gbuilder:size-full gbuilder:items-end gbuilder:justify-center gbuilder:p-3 gbuilder:text-sm gbuilder:text-white gbuilder:underline',
            'caption' => $str('caption'), 'has_caption' => $str('caption') !== '',
            'caption_class' => 'gbuilder:m-0 gbuilder:mx-auto gbuilder:mt-2 gbuilder:text-center gbuilder:text-sm '.($tall ? 'gbuilder:max-w-[360px] ' : '').(ImageBlock::CAPTION_COLOR[$tone ?? ''] ?? ImageBlock::CAPTION_COLOR['']),
        ];
    }
}
