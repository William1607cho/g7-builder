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
            'caption' => ['kind' => 'text', 'max' => self::TEXT_MAX, 'default' => ''],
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

        return [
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
    }
}
