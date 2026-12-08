<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\YoutubeUrl;

/**
 * `youtube` — one YouTube video or playlist.
 *
 * - Address: {@see YoutubeUrl} (video, shorts, live, embed or a playlist on its own). An address that is not taken
 *   draws nothing.
 * - First there is only the thumbnail and a play button; the player (`www.youtube-nocookie.com`) is made when the
 *   button is pressed. A playlist has no thumbnail: a dark box with the play button.
 * - Shape: 16:9 (default), 4:3 or upright 9:16. A shorts address is always upright. Upright is at most 360px wide,
 *   the others at most 1216px, centred — also on a full-width section.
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

    /** shape => [box ratio, widest] */
    private const SHAPE = [
        'wide' => 'gbuilder:aspect-video gbuilder:max-w-[1216px]',
        'classic' => 'gbuilder:aspect-[4/3] gbuilder:max-w-[1216px]',
        'tall' => 'gbuilder:aspect-[9/16] gbuilder:max-w-[360px]',
    ];

    private const BOX = 'gbuilder:relative gbuilder:mx-auto gbuilder:w-full gbuilder:overflow-hidden gbuilder:rounded-xl gbuilder:bg-black';

    private const CAPTION = [
        Contrast::ON_DARK => 'gbuilder:text-gray-200',
        Contrast::ON_LIGHT => 'gbuilder:text-gray-700',
        '' => 'gbuilder:text-gray-600 gbuilder:dark:text-gray-300',
    ];

    public function type(): string
    {
        return 'youtube';
    }

    public function fields(): array
    {
        return [
            'url' => ['kind' => 'youtube', 'default' => ''],
            'aspect' => ['kind' => 'enum', 'values' => array_keys(self::SHAPE), 'default' => 'wide'],
            'start' => ['kind' => 'int', 'min' => 0, 'max' => YoutubeUrl::START_MAX, 'default' => 0, 'note' => 'youtube_start_note'],
            'title' => ['kind' => 'text', 'max' => self::TITLE_MAX, 'default' => ''],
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
        $shape = $read['vertical'] ? 'tall' : (isset(self::SHAPE[$str('aspect')]) ? $str('aspect') : 'wide');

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
            'box_class' => self::BOX.' '.self::SHAPE[$shape],
            'button_class' => 'gbuilder:group gbuilder:absolute gbuilder:inset-0 gbuilder:flex gbuilder:size-full gbuilder:cursor-pointer gbuilder:items-center gbuilder:justify-center gbuilder:border-0 gbuilder:bg-transparent gbuilder:p-0 gbuilder:focus-visible:outline-4 gbuilder:focus-visible:-outline-offset-4 gbuilder:focus-visible:outline-blue-400',
            'thumb_class' => 'gbuilder:absolute gbuilder:inset-0 gbuilder:size-full gbuilder:object-cover',
            'badge_class' => 'gbuilder:relative gbuilder:flex gbuilder:size-16 gbuilder:items-center gbuilder:justify-center gbuilder:rounded-full gbuilder:bg-black/75 gbuilder:text-white gbuilder:ring-2 gbuilder:ring-white/80 gbuilder:group-hover:bg-red-600',
            'icon_class' => 'gbuilder:ml-1 gbuilder:size-6',
            'player_class' => 'gbuilder:absolute gbuilder:inset-0 gbuilder:size-full gbuilder:border-0',
            // what a bot gets instead of the player: the thumbnail inside a link to the video
            'link_class' => 'gbuilder:flex gbuilder:size-full gbuilder:items-end gbuilder:justify-center gbuilder:p-3 gbuilder:text-sm gbuilder:text-white gbuilder:underline',
            'caption' => $str('caption'), 'has_caption' => $str('caption') !== '',
            'caption_class' => 'gbuilder:m-0 gbuilder:mx-auto gbuilder:mt-2 gbuilder:text-center gbuilder:text-sm '.($shape === 'tall' ? 'gbuilder:max-w-[360px]' : 'gbuilder:max-w-[1216px]').' '.(self::CAPTION[$tone ?? ''] ?? self::CAPTION['']),
        ];
    }
}
