<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * `slider` — an image slider: {@see MIN}–{@see MAX} slides, one at a time.
 *
 * - A slide: an uploaded image ({@see UploadedPicture}, shown instead of the address) or an image by address, an
 *   alternative text, a caption title and text, and a link. A slide without a picture is not drawn.
 * - Captions: below the picture (default) or over it — the shared overlay caption ({@see OverlayCaption}); the place
 *   and the layer strength are set once for the block.
 * - Shape: 16:9 (default), 4:3, 1:1 or 21:9, filled or fitted. On narrow screens every slide is 1:1 (an uploaded
 *   image then uses its square copy).
 * - The slides sit side by side on a scroll-snap track, so they can be swiped or scrolled without any script. The
 *   page script adds the previous/next buttons, the dots and — only when switched on — the automatic advance with its
 *   pause button. Automatic advance is off by default and never runs for a reader who asked for reduced motion.
 * - Buttons, dots and automatic advance need at least two slides.
 * - Bots get every slide in order: picture (the 1280 copy of an uploaded image), alternative text, caption, link.
 *
 * On a full-width section the track spans the window with square corners; captions and the button row keep the side
 * gutter.
 */
final class SliderBlock implements BlockType
{
    public const MIN = 1;

    public const MAX = 12;

    public const TEXT_MAX = 120;

    public const TITLE_MAX = 60;

    public const INTERVALS = ['4', '6', '8'];

    public const DEFAULT_INTERVAL = '6';

    private const RATIO = [
        'wide' => 'gbuilder:aspect-video',
        'classic' => 'gbuilder:aspect-[4/3]',
        'square' => 'gbuilder:aspect-square',
        'cinema' => 'gbuilder:aspect-[21/9]',
    ];

    /** [caption text, caption title, buttons] per tone */
    private const TONE = [
        Contrast::ON_DARK => ['gbuilder:text-white', 'gbuilder:text-white', 'gbuilder:text-white gbuilder:border-white/60 gbuilder:hover:bg-white/15'],
        Contrast::ON_LIGHT => ['gbuilder:text-black', 'gbuilder:text-black', 'gbuilder:text-black gbuilder:border-black/50 gbuilder:hover:bg-black/10'],
        '' => [
            'gbuilder:text-gray-600 gbuilder:dark:text-gray-300', 'gbuilder:text-gray-900 gbuilder:dark:text-gray-100',
            'gbuilder:text-gray-800 gbuilder:border-gray-400 gbuilder:hover:bg-gray-100 gbuilder:dark:text-gray-100 gbuilder:dark:border-gray-500 gbuilder:dark:hover:bg-gray-700',
        ],
    ];

    /**
     * A frame over everything in the box, shown only while the box's direct child has keyboard focus: blue outside,
     * white inside, so it reads on any picture. It takes no clicks.
     */
    private const FOCUS_FRAME = "gbuilder:after:pointer-events-none gbuilder:after:absolute gbuilder:after:inset-0 gbuilder:after:z-20 gbuilder:after:hidden gbuilder:after:rounded-[inherit] gbuilder:after:content-[''] gbuilder:after:outline-4 gbuilder:after:-outline-offset-4 gbuilder:after:outline-blue-500 gbuilder:after:shadow-[inset_0_0_0_6px_white] gbuilder:has-[>:focus-visible]:after:block";

    /** The focus outline takes the button's own letter colour, which already contrasts with the section background */
    private const BTN = 'gbuilder:flex gbuilder:size-9 gbuilder:shrink-0 gbuilder:cursor-pointer gbuilder:items-center gbuilder:justify-center gbuilder:rounded-full gbuilder:border gbuilder:bg-transparent gbuilder:p-0 gbuilder:text-base gbuilder:leading-none gbuilder:focus-visible:outline-2 gbuilder:focus-visible:outline-offset-2 gbuilder:focus-visible:outline-current gbuilder:disabled:cursor-default gbuilder:disabled:opacity-40';

    public function type(): string
    {
        return 'slider';
    }

    public function fields(): array
    {
        $item = [
            'src' => ['kind' => 'image', 'default' => ''],
            // an uploaded image (shown instead of the address) and the place its square copy is cut at
            ...UploadedPicture::fields('src', '', null, false),
            'alt' => ['kind' => 'text', 'max' => self::TEXT_MAX, 'default' => ''],
            'caption_title' => ['kind' => 'text', 'max' => self::TITLE_MAX, 'default' => ''],
            'caption' => ['kind' => 'text', 'max' => self::TEXT_MAX, 'default' => ''],
            'href' => ['kind' => 'link', 'default' => ''],
        ];
        $empty = array_map(static fn (array $f): mixed => $f['default'], $item);

        return [
            // drawn as "picture box · fields · up, down, remove" rows; a new slider starts with two empty slides
            'items' => ['kind' => 'list', 'min' => self::MIN, 'max' => self::MAX, 'row' => 'image_tile', 'item' => $item, 'default' => [$empty, $empty]],
            'ratio' => ['kind' => 'enum', 'values' => array_keys(self::RATIO), 'default' => 'wide'],
            'fit' => ['kind' => 'enum', 'values' => ['cover', 'contain'], 'default' => 'cover'],
            'caption_pos' => ['kind' => 'enum', 'values' => ['below', 'overlay'], 'default' => 'below'],
            // vertical place and layer strength: the shared overlay caption fields, shown only over the picture
            ...OverlayCaption::fields(['caption_pos', 'overlay']),
            'autoplay' => ['kind' => 'bool', 'default' => false, 'note' => 'slider_autoplay_note'],
            'interval' => ['kind' => 'enum', 'values' => self::INTERVALS, 'default' => self::DEFAULT_INTERVAL],
            'arrows' => ['kind' => 'bool', 'default' => true],
            'dots' => ['kind' => 'bool', 'default' => true],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $over = ($props['caption_pos'] ?? 'below') === 'overlay';
        $slides = [];
        foreach (is_array($props['items'] ?? null) ? $props['items'] : [] as $item) {
            if (count($slides) >= self::MAX) {
                break;
            }
            $slide = is_array($item) ? self::slide($item, $over, $props['caption_v'] ?? null, $props['overlay'] ?? null) : null;
            if ($slide !== null) {
                $slides[] = $slide;
            }
        }
        if ($slides === []) {
            return ['wrap_class' => 'gbuilder:w-full', 'has_slides' => false];
        }

        $count = count($slides);
        foreach ($slides as $i => $slide) {
            $label = ($i + 1).' / '.$count;
            $slides[$i] = ['n' => $i + 1, 'label' => $label] + $slide + ['link_text' => $slide['alt'] !== '' ? $slide['alt'] : ($slide['title_text'] !== '' ? $slide['title_text'] : $label)];
            unset($slides[$i]['title_text']);
        }
        $several = $count > 1;
        [$text, $title, $button] = self::TONE[$tone ?? ''] ?? self::TONE[''];
        $ratio = self::RATIO[is_string($props['ratio'] ?? null) ? $props['ratio'] : ''] ?? self::RATIO['wide'];
        $interval = in_array($props['interval'] ?? null, self::INTERVALS, true) ? (int) $props['interval'] : (int) self::DEFAULT_INTERVAL;

        return [
            'wrap_class' => 'gbuilder:w-full',
            'has_slides' => true,
            'count' => $count,
            'slides' => $slides,
            'autoplay' => $several && ($props['autoplay'] ?? false) === true,
            'interval' => $interval,
            'arrows' => $several && ($props['arrows'] ?? true) !== false,
            'dots' => $several && ($props['dots'] ?? true) !== false,
            'root_class' => 'gbuilder:flex gbuilder:w-full gbuilder:flex-col gbuilder:gap-2',
            // `card_class`: the outer corners turn square on a full-width section
            // While the track (its direct child) has keyboard focus, a frame is drawn over the pictures: the track's
            // own outline sits under its slides and may not show.
            'card_class' => 'gbuilder:relative gbuilder:w-full gbuilder:overflow-hidden gbuilder:rounded-xl '.self::FOCUS_FRAME,
            // side by side, one slide per view; plain scrolling and swiping work without the page script
            'track_class' => 'gbuilder:flex gbuilder:w-full gbuilder:snap-x gbuilder:snap-mandatory gbuilder:overflow-x-auto gbuilder:scroll-smooth gbuilder:motion-reduce:scroll-auto gbuilder:[scrollbar-width:none] gbuilder:focus-visible:outline-4 gbuilder:focus-visible:-outline-offset-4 gbuilder:focus-visible:outline-blue-500',
            // the line that says the place after a move the reader made: for screen readers only
            'live_class' => 'gbuilder:sr-only',
            'slide_class' => 'gbuilder:relative gbuilder:flex gbuilder:w-full gbuilder:shrink-0 gbuilder:snap-start gbuilder:flex-col gbuilder:gap-2',
            // every slide 1:1 on narrow screens
            'frame_class' => 'gbuilder:relative gbuilder:w-full gbuilder:overflow-hidden gbuilder:bg-gray-100 gbuilder:dark:bg-gray-800 '.$ratio.' gbuilder:max-md:aspect-square',
            'img_class' => 'gbuilder:block gbuilder:size-full '.(($props['fit'] ?? 'cover') === 'contain' ? 'gbuilder:object-contain' : 'gbuilder:object-cover'),
            'picture_class' => 'gbuilder:block gbuilder:size-full',
            // a link over the whole picture; its words are for screen readers and bots
            'link_class' => 'gbuilder:absolute gbuilder:inset-0 gbuilder:z-10 gbuilder:block gbuilder:overflow-hidden gbuilder:text-transparent gbuilder:focus-visible:outline-4 gbuilder:focus-visible:-outline-offset-4 gbuilder:focus-visible:outline-blue-400',
            'caption_title_class' => 'gbuilder:m-0 gbuilder:text-base gbuilder:font-bold '.$title,
            'caption_class' => 'gbuilder:m-0 gbuilder:text-sm '.$text,
            'bar_class' => 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:justify-center gbuilder:gap-2',
            'btn_class' => self::BTN.' '.$button,
            'dots_class' => 'gbuilder:flex gbuilder:flex-wrap gbuilder:items-center gbuilder:justify-center',
            // a dot is a 24px button around a small mark; the mark of the slide in view is solid
            'dot_class' => 'gbuilder:flex gbuilder:size-6 gbuilder:cursor-pointer gbuilder:items-center gbuilder:justify-center gbuilder:rounded-full gbuilder:border-0 gbuilder:bg-transparent gbuilder:p-0 gbuilder:focus-visible:outline-2 gbuilder:focus-visible:outline-current '.$title,
            'dot_mark_class' => 'gbuilder:block gbuilder:size-2.5 gbuilder:rounded-full gbuilder:border gbuilder:border-current',
            'dot_on_class' => 'gbuilder:block gbuilder:size-2.5 gbuilder:rounded-full gbuilder:border gbuilder:border-current gbuilder:bg-current',
        ];
    }

    /**
     * One slide, or null when it has no picture.
     *
     * @param  array<mixed>  $item
     * @return array<string, mixed>|null
     */
    private static function slide(array $item, bool $over, mixed $place, mixed $layer): ?array
    {
        $str = static fn (string $k): string => is_string($item[$k] ?? null) ? $item[$k] : '';
        $pic = UploadedPicture::view($item['upload'] ?? null, $item['focus'] ?? null);
        $src = $pic !== null ? $pic['src'] : LinkUrl::clean($item['src'] ?? '', LinkUrl::IMAGE);
        if ($src === '') {
            return null;
        }
        $href = LinkUrl::clean($item['href'] ?? '', LinkUrl::LINK);
        $title = $str('caption_title');
        $body = $str('caption');
        $onPicture = $over && ($title !== '' || $body !== '');

        $slide = [
            'src' => $src,
            'alt' => $str('alt'),
            'has_picture' => $pic !== null,
            // which slide loads at once, and first, is set where the block is placed in its section
            'loading' => 'lazy',
            'priority' => 'auto',
            'has_link' => $href !== '',
            'href' => $href,
            'has_caption_title' => ! $over && $title !== '',
            'caption_title' => $title,
            'has_caption' => ! $over && $body !== '',
            'caption' => $body,
            'overlay' => false,
            'title_text' => $title,
        ];
        if ($pic !== null) {
            $slide['pic'] = $pic;
        }

        return $onPicture ? OverlayCaption::view($title, $body, $place, $layer) + $slide : $slide;
    }
}
