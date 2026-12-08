<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * `hero` — 히어로(1d-1). 작은 머리글(40자)·제목(80자)·부제(240자)·버튼 0~2개({@see ButtonItems} — 버튼 블록과 같은 칸·검사기).
 *
 * - 제목 단계 h1·h2(기본 h1 — 결정 D-12: 스테이징 홈에 h1 이 없다). 정렬 왼쪽·가운데, 높이 내용만큼·중간·크게(화면 꽉 채움 없음).
 * - 배경 없음 / 빌더 색(섹션 배경과 같은 색 칸, 서버가 대비 큰 글자 톤을 고른다) / 이미지(주소 입력 — D-6).
 * - 이미지 배경은 인라인 style 이 아니라 `<img>` 노드(object-cover, 절대 위치, 대체 글 빈 값 — 장식)로 깔고, 그 위에 검정 덮개
 *   (불투명도 55~85%, 기본 60%)를 깐다. 글자는 흰색 고정. 55% 는 흰 사진 위에서도 흰 글자 대비 4.5 이상인 하한이다
 *   ({@see Contrast::whiteOnOverlay()}, 단위 시험).
 * - 색 배경은 CSS 변수 `--gbuilder-accent`(봇 화면에는 style 이 나가지 않는다 — 수용, 1c D-8)로만.
 */
final class HeroBlock implements BlockType
{
    /** Dark layer strengths over a background image — the shared overlay table */
    public const OVERLAYS = OverlayCaption::LAYERS;

    private const HEIGHT = ['auto' => 'gbuilder:min-h-0', 'md' => 'gbuilder:min-h-[20rem]', 'lg' => 'gbuilder:min-h-[28rem]'];

    private const HEIGHT_MOBILE = ['auto' => 'gbuilder:min-h-0', 'md' => 'gbuilder:min-h-[16rem]', 'lg' => 'gbuilder:min-h-[22rem]'];

    private const ALIGN = ['left' => 'gbuilder:items-start gbuilder:text-left', 'center' => 'gbuilder:items-center gbuilder:text-center'];

    /** Layer classes (rgba values — the same translucency in every browser), from the shared overlay table */
    public const OVERLAY_CLASS = OverlayCaption::LAYER_CLASS;

    /** [머리글, 제목, 부제] 글자 톤 — '' = 배경 없음 */
    private const TONE = [
        '' => [
            'gbuilder:text-[color:var(--color-primary-700,#1d4ed8)] gbuilder:dark:text-[color:var(--color-primary-400,#60a5fa)]',
            'gbuilder:text-gray-900 gbuilder:dark:text-white',
            'gbuilder:text-gray-600 gbuilder:dark:text-gray-300',
        ],
        Contrast::ON_DARK => ['gbuilder:text-white', 'gbuilder:text-white', 'gbuilder:text-white'],
        Contrast::ON_LIGHT => ['gbuilder:text-black', 'gbuilder:text-black', 'gbuilder:text-black'],
    ];

    public function type(): string
    {
        return 'hero';
    }

    public function fields(): array
    {
        return [
            'eyebrow' => ['kind' => 'text', 'max' => 40, 'default' => ''],
            'title' => ['kind' => 'text', 'max' => 80, 'default' => ''],
            'subtitle' => ['kind' => 'multiline', 'max' => 240, 'default' => ''],
            'buttons' => ButtonItems::listField(0, 2),
            'heading' => ['kind' => 'enum', 'values' => ['h1', 'h2'], 'default' => 'h1'],
            'align' => ['kind' => 'enum', 'values' => array_keys(self::ALIGN), 'default' => 'center'],
            'height' => ['kind' => 'enum', 'values' => array_keys(self::HEIGHT), 'default' => 'md'],
            'background' => ['kind' => 'enum', 'values' => ['none', 'color', 'image'], 'default' => 'none'],
            // show_when: admin form only (the field shows while the background kind matches) — stored data unchanged
            'bg_color' => ['kind' => 'color', 'default' => '', 'show_when' => ['background', 'color']],
            'bg_image' => ['kind' => 'image', 'default' => '', 'show_when' => ['background', 'image']],
            // an uploaded background image (used instead of the address) and the place its square copy is cut at
            ...UploadedPicture::fields('bg_image', 'bg_', ['background', 'image']),
            'overlay' => ['kind' => 'enum', 'values' => self::OVERLAYS, 'default' => OverlayCaption::DEFAULT_LAYER, 'show_when' => ['background', 'image']],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $str = static fn (string $k): string => is_string($props[$k] ?? null) ? $props[$k] : '';
        $mode = $str('background');
        $pic = $mode === 'image' ? UploadedPicture::view($props['bg_upload'] ?? null, $props['bg_focus'] ?? null) : null;
        $image = $pic !== null ? $pic['src'] : ($mode === 'image' ? LinkUrl::clean($props['bg_image'] ?? '', LinkUrl::IMAGE) : '');
        $color = $mode === 'color' && preg_match('/^#[0-9a-f]{6}$/', $str('bg_color')) === 1 ? $str('bg_color') : '';
        $own = $image !== '' ? Contrast::ON_DARK : ($color !== '' ? Contrast::toneFor($color) : $tone);
        [$eyebrowTone, $titleTone, $subTone] = self::TONE[$own ?? ''] ?? self::TONE[''];
        $hasBg = $image !== '' || $color !== '';
        $align = isset(self::ALIGN[$str('align')]) ? $str('align') : 'center';
        $height = isset(self::HEIGHT[$str('height')]) ? $str('height') : 'md';
        $overlay = OverlayCaption::layer($str('overlay'));
        $buttons = ButtonItems::view($props['buttons'] ?? [], $own);
        $base = 'gbuilder:relative gbuilder:z-10 gbuilder:flex gbuilder:flex-col gbuilder:justify-center gbuilder:gap-4 '.self::ALIGN[$align];

        // an uploaded background with a square copy: the banner is 1:1 on narrow screens (taller content still grows it)
        $narrow = $pic !== null && $pic['square'] !== '' ? ' gbuilder:max-md:aspect-square' : '';
        // an uploaded background adds its picture data; a background by address keeps its screen data exactly as before
        $uploaded = $pic !== null ? ['has_bg_picture' => true, 'pic' => ['loading' => 'eager'] + $pic] : [];

        return $uploaded + [
            'wrap_class' => 'gbuilder:relative gbuilder:isolate gbuilder:w-full gbuilder:overflow-hidden'.($hasBg ? ' gbuilder:rounded-xl' : '').$narrow,
            'has_content' => $str('title') !== '' || $str('eyebrow') !== '' || $str('subtitle') !== '' || $buttons !== [],
            'content_class' => $base.' '.self::HEIGHT[$height].' '.($hasBg ? 'gbuilder:px-8 gbuilder:py-12' : 'gbuilder:py-8'),
            'content_mobile_class' => $base.' '.self::HEIGHT_MOBILE[$height].' '.($hasBg ? 'gbuilder:px-4 gbuilder:py-8' : 'gbuilder:py-6'),
            'eyebrow' => $str('eyebrow'), 'has_eyebrow' => $str('eyebrow') !== '',
            'eyebrow_class' => 'gbuilder:m-0 gbuilder:text-sm gbuilder:font-semibold gbuilder:tracking-wide '.$eyebrowTone,
            'title' => $str('title'), 'has_title' => $str('title') !== '',
            'is_h1' => $str('heading') !== 'h2', 'is_h2' => $str('heading') === 'h2',
            'title_class' => 'gbuilder:m-0 gbuilder:text-5xl gbuilder:font-bold gbuilder:leading-tight '.$titleTone,
            'title_mobile_class' => 'gbuilder:m-0 gbuilder:text-3xl gbuilder:font-bold gbuilder:leading-tight '.$titleTone,
            'subtitle' => $str('subtitle'), 'has_subtitle' => $str('subtitle') !== '',
            'subtitle_class' => 'gbuilder:m-0 gbuilder:max-w-2xl gbuilder:whitespace-pre-line gbuilder:text-lg gbuilder:leading-relaxed '.$subTone,
            'buttons' => $buttons, 'has_buttons' => $buttons !== [],
            ...ButtonBlock::groupClasses($align === 'center' ? 'center' : 'left', true),
            'has_bg_image' => $image !== '', 'bg_src' => $image,
            'bg_img_class' => 'gbuilder:absolute gbuilder:inset-0 gbuilder:size-full gbuilder:object-cover',
            'overlay_class' => 'gbuilder:absolute gbuilder:inset-0 '.self::OVERLAY_CLASS[$overlay],
            'has_color' => $color !== '', 'accent' => $color,
            'color_class' => 'gbuilder:absolute gbuilder:inset-0 gbuilder:bg-[color:var(--gbuilder-accent,transparent)]',
        ];
    }
}
