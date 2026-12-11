<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * `image` — one image, uploaded or given by address (a site path or https only).
 * An uploaded image ({@see UploadedPicture}) is shown instead of the address when one is set: a `<picture>` with the
 * stored copies, 1:1 on narrow screens.
 *
 * Fields: image address, alt text (120 chars, empty for a decorative image), caption (120 chars), link (checked),
 * fit (original ratio or fill), corner radius, alignment and maximum width. The page's first picture loads at once with
 * high priority, any later one lazily (decided in {@see \Plugins\G7\Builder\View\PageViewBuilder}).
 * Nothing is drawn while the address is empty (the admin form shows a placeholder hint). A linked image keeps its alt
 * text even when marked decorative, so the link always has a name. Address and link are checked again on output.
 */
final class ImageBlock implements BlockType
{
    public const TEXT_MAX = 120;

    /** Caption title (bold text, not a heading) */
    public const TITLE_MAX = 60;

    /** Corner steps of a picture-like box (also the map's, {@see MapBlock}) */
    public const CORNERS = [
        'none' => 'gbuilder:rounded-none',
        'sm' => 'gbuilder:rounded',
        'md' => 'gbuilder:rounded-lg',
        'lg' => 'gbuilder:rounded-2xl',
    ];

    private const RADIUS = self::CORNERS + ['full' => 'gbuilder:rounded-full'];

    private const MAX_WIDTH = [
        'sm' => 'gbuilder:max-w-sm',
        'md' => 'gbuilder:max-w-xl',
        'lg' => 'gbuilder:max-w-3xl',
        'full' => 'gbuilder:max-w-full',
    ];

    private const ALIGN = [
        'left' => 'gbuilder:mr-auto gbuilder:items-start gbuilder:text-left',
        'center' => 'gbuilder:mx-auto gbuilder:items-center gbuilder:text-center',
        'right' => 'gbuilder:ml-auto gbuilder:items-end gbuilder:text-right',
    ];

    /** Letters of a caption below a picture, map or video, per tone of the section background ('' = none) */
    public const CAPTION_COLOR = [
        '' => 'gbuilder:text-gray-600 gbuilder:dark:text-gray-300',
        // plain white or black: the tone check promises 4.5:1 for these two only, not for a gray
        Contrast::ON_DARK => 'gbuilder:text-white',
        Contrast::ON_LIGHT => 'gbuilder:text-black',
    ];

    public function type(): string
    {
        return 'image';
    }

    public function fields(): array
    {
        return [
            'src' => ['kind' => 'image', 'default' => ''],
            // an uploaded image (shown instead of the address) and the place its square copy is cut at
            ...UploadedPicture::fields('src'),
            'alt' => ['kind' => 'text', 'max' => self::TEXT_MAX, 'default' => ''],
            // `row: settings` (admin form only): the switch and the dropdowns are drawn as one table where the first of
            // them is declared — names on one line, controls on the next (stored data unchanged)
            // `hint` (admin form only): the long explanation, out of the field name
            'decorative' => ['kind' => 'bool', 'default' => false, 'row' => 'settings', 'hint' => 'image_decorative_hint'],
            // caption: below the image (default, as before) or over it — optional fields (older blocks unchanged)
            'caption_pos' => ['kind' => 'enum', 'values' => ['below', 'overlay'], 'default' => 'below', 'optional' => true, 'row' => 'settings'],
            'caption_title' => ['kind' => 'text', 'max' => self::TITLE_MAX, 'default' => '', 'optional' => true],
            'caption' => ['kind' => 'text', 'max' => self::TEXT_MAX, 'default' => ''],
            // vertical place and layer strength: the shared overlay caption fields, in use only over the image
            ...OverlayCaption::fields(['caption_pos', 'overlay'], true, 'settings'),
            'href' => ['kind' => 'link', 'default' => ''],
            'fit' => ['kind' => 'enum', 'values' => ['contain', 'cover'], 'default' => 'contain', 'row' => 'settings'],
            'radius' => ['kind' => 'enum', 'values' => array_keys(self::RADIUS), 'default' => 'md', 'row' => 'settings'],
            'align' => ['kind' => 'enum', 'values' => array_keys(self::ALIGN), 'default' => 'center', 'row' => 'settings'],
            'max_width' => ['kind' => 'enum', 'values' => array_keys(self::MAX_WIDTH), 'default' => 'full', 'row' => 'settings'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $pic = UploadedPicture::view($props['upload'] ?? null, $props['focus'] ?? null);
        $src = $pic !== null ? $pic['src'] : LinkUrl::clean($props['src'] ?? '', LinkUrl::IMAGE);
        $href = LinkUrl::clean($props['href'] ?? '', LinkUrl::LINK);
        $alt = is_string($props['alt'] ?? null) ? $props['alt'] : '';
        $caption = is_string($props['caption'] ?? null) ? $props['caption'] : '';
        $decorative = ($props['decorative'] ?? false) === true && $href === '';
        $radius = self::RADIUS[$props['radius'] ?? ''] ?? self::RADIUS['md'];
        $align = self::ALIGN[$props['align'] ?? ''] ?? self::ALIGN['center'];
        $maxWidth = self::MAX_WIDTH[$props['max_width'] ?? ''] ?? self::MAX_WIDTH['full'];
        $cover = ($props['fit'] ?? 'contain') === 'cover';

        $view = [
            'wrap_class' => 'gbuilder:w-full',
            'has_image' => $src !== '',
            'src' => $src,
            'alt' => $decorative ? '' : $alt,
            'has_link' => $href !== '',
            'href' => $href,
            'figure_class' => 'gbuilder:flex gbuilder:w-full gbuilder:flex-col gbuilder:gap-2 '.$maxWidth.' '.$align,
            'img_class' => 'gbuilder:block gbuilder:h-auto gbuilder:w-full '.($cover ? 'gbuilder:aspect-video gbuilder:object-cover' : 'gbuilder:object-contain').' '.$radius,
            'has_caption' => $caption !== '',
            'caption' => $caption,
            'caption_class' => 'gbuilder:m-0 gbuilder:text-sm '.(self::CAPTION_COLOR[$tone ?? ''] ?? self::CAPTION_COLOR['']),
        ];

        $view = self::captionView($view, $props, $tone, $radius);
        if ($pic === null) {
            // an image by address has no width/height: with "fit: contain" it keeps a 16:9 box until it has loaded
            // (`aspect-ratio: auto 16/9` — its own shape after that), so the page does not grow from nothing
            if (! $cover && $src !== '') {
                $view['img_class'] .= ' gbuilder:aspect-[auto_16/9]';
            }

            return $view;
        }
        if ($pic['square'] !== '') {
            $view['img_class'] .= ' '.UploadedPicture::NARROW_SQUARE;
        }

        return $view + ['has_picture' => true, 'pic' => $pic];
    }

    /**
     * Caption title and overlay. Nothing is added for a block with no title placed below the image — its screen data
     * stays exactly as before.
     *
     * @param  array<string, mixed>  $view
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private static function captionView(array $view, array $props, ?string $tone, string $radius): array
    {
        $title = is_string($props['caption_title'] ?? null) ? $props['caption_title'] : '';
        $overlay = ($props['caption_pos'] ?? 'below') === 'overlay' && $view['has_image'];

        if (! $overlay) {
            return $title === '' ? $view : $view + [
                'has_caption_title' => true,
                'caption_title' => $title,
                'caption_title_class' => 'gbuilder:m-0 gbuilder:text-base gbuilder:font-bold '.(self::CAPTION_COLOR[$tone ?? ''] ?? self::CAPTION_COLOR['']),
            ];
        }

        // over the image: the caption below is not drawn; the figure (image only) holds the box, which lets clicks
        // through to a linked image; title and body in white
        return ['has_caption' => false, 'figure_class' => $view['figure_class'].' gbuilder:relative'] + $view
            + OverlayCaption::view($title, $view['caption'], $props['caption_v'] ?? null, $props['overlay'] ?? null, $radius);
    }
}
