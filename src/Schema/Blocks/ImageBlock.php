<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * `image` — 이미지 한 장(1d-1). 이미지는 주소 입력(사이트 경로·https 만 — 결정 D-6, 업로드 보류).
 *
 * 칸: 이미지 주소, 대체 글(120자, 「장식 이미지」면 빈 대체 글), 캡션(120자), 링크(검사기), 맞춤(원본 비율·채우기),
 * 둥근 모서리 단계, 정렬, 최대 폭. `<img>` 는 `loading="lazy"`·`decoding="async"`.
 * 이미지 주소가 비면 아무것도 그리지 않는다(관리자 폼에 자리표시 안내). 링크가 있으면 「장식 이미지」여도 대체 글을 남긴다
 * (링크 이름이 비지 않게 — 결정 D-14). 출력 때 주소·링크를 한 번 더 검사한다.
 */
final class ImageBlock implements BlockType
{
    public const TEXT_MAX = 120;

    /** Caption title (bold text, not a heading) */
    public const TITLE_MAX = 60;

    /** Overlay caption: vertical place over the image */
    private const CAPTION_V = ['top' => 'gbuilder:justify-start', 'middle' => 'gbuilder:justify-center', 'bottom' => 'gbuilder:justify-end'];

    /**
     * Overlay: a black layer whose opacity is the CSS variable `--gbuilder-ov` (55–85%, like the hero; white text keeps
     * 4.5:1 over any photo from 55% — Contrast::whiteOnOverlay). Bots get no style objects: no layer, the text stays.
     */
    private const OVERLAY_BOX = 'gbuilder:absolute gbuilder:inset-0 gbuilder:flex gbuilder:flex-col gbuilder:gap-1 gbuilder:p-4 gbuilder:bg-[rgba(0,0,0,var(--gbuilder-ov,0))]';
    private const RADIUS = [
        'none' => 'gbuilder:rounded-none',
        'sm' => 'gbuilder:rounded',
        'md' => 'gbuilder:rounded-lg',
        'lg' => 'gbuilder:rounded-2xl',
        'full' => 'gbuilder:rounded-full',
    ];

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

    private const CAPTION_COLOR = [
        '' => 'gbuilder:text-gray-600 gbuilder:dark:text-gray-300',
        // 1d-2(4-7): 순수 흰·검정(서버 톤 판정과 같은 색)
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
            'alt' => ['kind' => 'text', 'max' => self::TEXT_MAX, 'default' => ''],
            'decorative' => ['kind' => 'bool', 'default' => false],
            // caption: below the image (default, as before) or over it — optional fields (older blocks unchanged)
            'caption_pos' => ['kind' => 'enum', 'values' => ['below', 'overlay'], 'default' => 'below', 'optional' => true],
            'caption_title' => ['kind' => 'text', 'max' => self::TITLE_MAX, 'default' => '', 'optional' => true],
            'caption' => ['kind' => 'text', 'max' => self::TEXT_MAX, 'default' => ''],
            'caption_v' => ['kind' => 'enum', 'values' => array_keys(self::CAPTION_V), 'default' => 'bottom', 'optional' => true, 'show_when' => ['caption_pos', 'overlay']],
            'overlay' => ['kind' => 'enum', 'values' => HeroBlock::OVERLAYS, 'default' => '60', 'optional' => true, 'show_when' => ['caption_pos', 'overlay']],
            'href' => ['kind' => 'link', 'default' => ''],
            'fit' => ['kind' => 'enum', 'values' => ['contain', 'cover'], 'default' => 'contain'],
            'radius' => ['kind' => 'enum', 'values' => array_keys(self::RADIUS), 'default' => 'md'],
            'align' => ['kind' => 'enum', 'values' => array_keys(self::ALIGN), 'default' => 'center'],
            'max_width' => ['kind' => 'enum', 'values' => array_keys(self::MAX_WIDTH), 'default' => 'full'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $src = LinkUrl::clean($props['src'] ?? '', LinkUrl::IMAGE);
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

        return self::captionView($view, $props, $tone, $radius);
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

        $v = self::CAPTION_V[$props['caption_v'] ?? ''] ?? self::CAPTION_V['bottom'];
        $layer = in_array($props['overlay'] ?? null, HeroBlock::OVERLAYS, true) ? $props['overlay'] : '60';

        // over the image: the caption below is not drawn; the figure (image only) holds the box, which lets clicks
        // through to a linked image; title and body in white
        return ['has_caption' => false, 'figure_class' => $view['figure_class'].' gbuilder:relative'] + $view + [
            'overlay' => true,
            'ov' => '0.'.$layer,
            'overlay_box_class' => self::OVERLAY_BOX.' gbuilder:pointer-events-none '.$v.' '.$radius,
            'has_ov_title' => $title !== '',
            'ov_title' => $title,
            'ov_title_class' => 'gbuilder:m-0 gbuilder:text-lg gbuilder:font-bold gbuilder:text-white',
            'has_ov_body' => $view['caption'] !== '',
            'ov_body' => $view['caption'],
            'ov_body_class' => 'gbuilder:m-0 gbuilder:text-sm gbuilder:text-white',
        ];
    }
}
