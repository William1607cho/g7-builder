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
 *   page script adds the previous/next buttons, the dots, going round (after the last slide the first one follows in
 *   the same direction, and the other way before the first) and — only when switched on — the automatic advance.
 *   Automatic advance is off by default, has no pause button, and never runs for a reader who asked for reduced
 *   motion.
 * - The buttons and dots sit on the picture: an arrow at the middle of each side (a white mark on a dark, half
 *   see-through disc — 40px to see, 44px to press), the dots at the bottom centre (white with a soft shadow). An
 *   overlay caption keeps clear of them (room at the sides and above the dots).
 * - Buttons, dots, going round and automatic advance need at least two slides.
 * - Bots get every slide in order: picture (the 1280 copy of an uploaded image), alternative text, caption, link.
 *
 * On a full-width section the track spans the window with square corners; captions below the picture keep the side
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

    /** [caption text, caption title] per tone (the controls sit on the picture and do not follow the tone) */
    private const TONE = [
        Contrast::ON_DARK => ['gbuilder:text-white', 'gbuilder:text-white'],
        Contrast::ON_LIGHT => ['gbuilder:text-black', 'gbuilder:text-black'],
        '' => ['gbuilder:text-gray-600 gbuilder:dark:text-gray-300', 'gbuilder:text-gray-900 gbuilder:dark:text-gray-100'],
    ];

    /**
     * A focus ring that shows on any picture: a white line with a dark band outside it.
     */
    private const FOCUS_RING = 'gbuilder:focus-visible:outline-2 gbuilder:focus-visible:outline-offset-0 gbuilder:focus-visible:outline-white gbuilder:focus-visible:shadow-[0_0_0_4px_rgba(0,0,0,0.85)]';

    /** The edge of a dot: a thin dark line and a soft shadow around the white mark */
    private const DOT_EDGE = 'gbuilder:shadow-[0_0_0_1px_rgba(0,0,0,0.55),0_0_3px_rgba(0,0,0,0.7)]';

    /**
     * On phones a slide's picture is a small square: a long overlay caption is cut to a few lines there (with "…")
     * instead of running out of the picture at the top. The whole text stays in the page for screen readers.
     */
    private const CAPTION_TITLE_ON_PHONES = 'gbuilder:max-md:line-clamp-3';

    private const CAPTION_BODY_ON_PHONES = 'gbuilder:max-md:line-clamp-4';

    /** Room an overlay caption leaves for the controls: beside the arrows, above the dots (a little less on phones) */
    private const CAPTION_BESIDE_ARROWS = 'gbuilder:px-14';

    private const CAPTION_ABOVE_DOTS = 'gbuilder:pb-12 gbuilder:max-md:pb-10';

    /**
     * A frame over everything in the box, shown only while the box's direct child has keyboard focus: blue outside,
     * white inside, so it reads on any picture. It takes no clicks.
     */
    private const FOCUS_FRAME = 'gbuilder:after:pointer-events-none gbuilder:after:absolute gbuilder:after:inset-0 gbuilder:after:z-20 gbuilder:after:hidden gbuilder:after:rounded-[inherit] gbuilder:after:outline-4 gbuilder:after:-outline-offset-4 gbuilder:after:outline-blue-500 gbuilder:after:shadow-[inset_0_0_0_6px_white] gbuilder:has-[>:focus-visible]:after:block';

    /**
     * An arrow button on the picture: a 44px place to press at the middle of a side; what shows is the disc inside
     * ({@see BTN_MARK}).
     */
    private const BTN = 'gbuilder:group gbuilder:pointer-events-auto gbuilder:absolute gbuilder:top-1/2 gbuilder:flex gbuilder:size-11 gbuilder:-translate-y-1/2 gbuilder:cursor-pointer gbuilder:items-center gbuilder:justify-center gbuilder:rounded-full gbuilder:border-0 gbuilder:bg-transparent gbuilder:p-0 gbuilder:text-white';

    /** The disc of an arrow button: 40px, dark and half see-through (rgba, not a colour mix: see {@see OverlayCaption}) */
    private const BTN_MARK = 'gbuilder:flex gbuilder:size-10 gbuilder:items-center gbuilder:justify-center gbuilder:rounded-full gbuilder:bg-[rgba(0,0,0,0.55)] gbuilder:group-hover:bg-[rgba(0,0,0,0.75)]';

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
            // `row: settings` (admin form only): the dropdowns and switches are drawn as one table under the slides —
            // names on one line, controls on the next (stored data unchanged)
            'ratio' => ['kind' => 'enum', 'values' => array_keys(self::RATIO), 'default' => 'wide', 'row' => 'settings'],
            'fit' => ['kind' => 'enum', 'values' => ['cover', 'contain'], 'default' => 'cover', 'row' => 'settings'],
            'caption_pos' => ['kind' => 'enum', 'values' => ['below', 'overlay'], 'default' => 'below', 'row' => 'settings'],
            // vertical place and layer strength: the shared overlay caption fields, in use only over the picture
            ...OverlayCaption::fields(['caption_pos', 'overlay'], false, 'settings'),
            'autoplay' => ['kind' => 'bool', 'default' => false, 'note' => 'slider_autoplay_note', 'row' => 'settings'],
            // `off_unless` (admin form only): dimmed while autoplay is off — stored data unchanged
            'interval' => ['kind' => 'enum', 'values' => self::INTERVALS, 'default' => self::DEFAULT_INTERVAL, 'row' => 'settings', 'off_unless' => 'autoplay'],
            'arrows' => ['kind' => 'bool', 'default' => true, 'row' => 'settings'],
            'dots' => ['kind' => 'bool', 'default' => true, 'row' => 'settings'],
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

        $several = count($slides) > 1;
        $arrows = $several && ($props['arrows'] ?? true) !== false;
        $dots = $several && ($props['dots'] ?? true) !== false;
        // an overlay caption keeps clear of the controls that are drawn on the picture
        $room = ($arrows ? ' '.self::CAPTION_BESIDE_ARROWS : '').($dots ? ' '.self::CAPTION_ABOVE_DOTS : '');

        return [
            'wrap_class' => 'gbuilder:w-full',
            'has_slides' => true,
            'count' => count($slides),
            'slides' => self::numbered($slides, $room),
            'autoplay' => $several && ($props['autoplay'] ?? false) === true,
            'interval' => in_array($props['interval'] ?? null, self::INTERVALS, true) ? (int) $props['interval'] : (int) self::DEFAULT_INTERVAL,
            'arrows' => $arrows,
            'dots' => $dots,
        ] + self::classes($props, $tone);
    }

    /**
     * The slides with their place ("2 / 5"), the words of their link, and room for the controls in an overlay caption.
     *
     * @param  list<array<string, mixed>>  $slides
     * @return list<array<string, mixed>>
     */
    private static function numbered(array $slides, string $room): array
    {
        $count = count($slides);
        foreach ($slides as $i => $slide) {
            $label = ($i + 1).' / '.$count;
            $slide = ['label' => $label] + $slide + ['link_text' => $slide['alt'] !== '' ? $slide['alt'] : ($slide['title_text'] !== '' ? $slide['title_text'] : $label)];
            unset($slide['title_text']);
            if (($slide['overlay'] ?? false) === true) {
                $slide['overlay_box_class'] .= $room;
                $slide['ov_title_class'] .= ' '.self::CAPTION_TITLE_ON_PHONES;
                $slide['ov_body_class'] .= ' '.self::CAPTION_BODY_ON_PHONES;
            }
            $slides[$i] = $slide;
        }

        return $slides;
    }

    /**
     * The classes of the slider's parts.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    private static function classes(array $props, ?string $tone): array
    {
        [$text, $title] = self::TONE[$tone ?? ''] ?? self::TONE[''];
        $ratio = self::RATIO[is_string($props['ratio'] ?? null) ? $props['ratio'] : ''] ?? self::RATIO['wide'];

        return [
            'root_class' => 'gbuilder:flex gbuilder:w-full gbuilder:flex-col gbuilder:gap-2',
            // `card_class`: the outer corners turn square on a full-width section
            // While the track (its direct child) has keyboard focus, a frame is drawn over the pictures: the track's
            // own outline sits under its slides and may not show.
            // (`isolate`: the controls and the focus frame are layered inside the card only, never over the site's
            // own fixed header or menus)
            'card_class' => 'gbuilder:relative gbuilder:isolate gbuilder:w-full gbuilder:overflow-hidden gbuilder:rounded-xl '.self::FOCUS_FRAME,
            // side by side, one slide per view; plain scrolling and swiping work without the page script
            // (no smooth scrolling as a rule of the track: the script asks for it move by move, and the change of
            // place at the two ends must not be animated)
            'track_class' => 'gbuilder:flex gbuilder:w-full gbuilder:snap-x gbuilder:snap-mandatory gbuilder:overflow-x-auto gbuilder:[scrollbar-width:none] gbuilder:focus-visible:outline-4 gbuilder:focus-visible:-outline-offset-4 gbuilder:focus-visible:outline-blue-500',
            // the box of a copy the script puts before the first slide and after the last (one slide wide)
            'clone_class' => 'gbuilder:w-full gbuilder:shrink-0 gbuilder:snap-start',
            // the line that says the place after a move the reader made: for screen readers only
            'live_class' => 'gbuilder:sr-only',
            'slide_class' => 'gbuilder:relative gbuilder:flex gbuilder:w-full gbuilder:shrink-0 gbuilder:snap-start gbuilder:flex-col gbuilder:gap-2',
            // every slide 1:1 on narrow screens; `gbuilder-sf`: a slide's picture box is not drawn (and its picture not
            // asked for) while it is off screen — CSS `content-visibility: auto`, nothing marks slides
            'frame_class' => 'gbuilder:relative gbuilder:w-full gbuilder:overflow-hidden gbuilder:bg-gray-100 gbuilder:dark:bg-gray-800 '.$ratio.' gbuilder:max-md:aspect-square gbuilder-sf',
            'img_class' => 'gbuilder:block gbuilder:size-full '.(($props['fit'] ?? 'cover') === 'contain' ? 'gbuilder:object-contain' : 'gbuilder:object-cover'),
            'picture_class' => 'gbuilder:block gbuilder:size-full',
            // a link over the whole picture; its words are for screen readers and bots
            'link_class' => 'gbuilder:absolute gbuilder:inset-0 gbuilder:z-10 gbuilder:block gbuilder:overflow-hidden gbuilder:text-transparent gbuilder:focus-visible:outline-4 gbuilder:focus-visible:-outline-offset-4 gbuilder:focus-visible:outline-blue-400',
            'caption_title_class' => 'gbuilder:m-0 gbuilder:text-base gbuilder:font-bold '.$title,
            'caption_class' => 'gbuilder:m-0 gbuilder:text-sm '.$text,
            // The controls: a layer over the picture of the slide in view — the same shape as a slide's picture box, so
            // "the middle of a side" and "the bottom" are the picture's, whatever stands below it. The layer itself
            // takes no clicks (a linked picture stays clickable); the buttons do.
            'ctl_class' => 'gbuilder:pointer-events-none gbuilder:absolute gbuilder:inset-x-0 gbuilder:top-0 gbuilder:z-20 '.$ratio.' gbuilder:max-md:aspect-square',
            'btn_class' => self::BTN.' '.self::FOCUS_RING,
            'prev_class' => 'gbuilder:left-3 gbuilder:max-md:left-2',
            'next_class' => 'gbuilder:right-3 gbuilder:max-md:right-2',
            'btn_mark_class' => self::BTN_MARK,
            // (many dots on a narrow picture take a second row rather than run out of it)
            'dots_class' => 'gbuilder:pointer-events-auto gbuilder:absolute gbuilder:bottom-2 gbuilder:left-1/2 gbuilder:flex gbuilder:w-max gbuilder:max-w-full gbuilder:-translate-x-1/2 gbuilder:flex-wrap gbuilder:items-center gbuilder:justify-center',
            // A dot is a 24px button around a small white mark. Every mark has a thin dark edge and a soft shadow, so
            // it shows on a light picture too; the mark of the slide in view is solid white and larger, the others
            // are smaller and half see-through — told apart by size as well as by shade.
            'dot_class' => 'gbuilder:flex gbuilder:size-6 gbuilder:shrink-0 gbuilder:cursor-pointer gbuilder:items-center gbuilder:justify-center gbuilder:rounded-full gbuilder:border-0 gbuilder:bg-transparent gbuilder:p-0 '.self::FOCUS_RING,
            'dot_mark_class' => 'gbuilder:block gbuilder:size-2 gbuilder:rounded-full gbuilder:bg-[rgba(255,255,255,0.55)] '.self::DOT_EDGE,
            'dot_on_class' => 'gbuilder:block gbuilder:size-3.5 gbuilder:rounded-full gbuilder:bg-white '.self::DOT_EDGE,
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
