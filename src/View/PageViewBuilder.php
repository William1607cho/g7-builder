<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\SectionSettings;
use Plugins\G7\Builder\Schema\TemplateOptions;

/**
 * 정제된 구성 → 화면 데이터(뼈대) — 순수 함수(HTTP·DB 없음).
 *
 * 사람 화면(overlay 데이터 소스)과 봇 화면(`core.seo.filter_context`)이 같은 결과를 받는다.
 * 순서·클래스 문자열·CSS 변수 값을 여기서 모두 정해 보낸다. 레이아웃 식은 표시에만 쓴다.
 *
 * 결과 모양:
 *   { has_sections, revision,
 *     sections: [ { id, testid, row_class, row_mobile_class, row_desktop_class, grid_class, grid_mobile_class,
 *                   vars: { cols, accent },
 *                   cols: [ { id, blocks: [ { id, type, …블록 화면 데이터 } ] } ] } ] }
 *
 * 게시판 글을 쓰는 블록(1c)은 여기서 `_data`(정제된 입력)만 남기고, 글 목록은 요청마다
 * {@see BlockDataService} 가 채운 뒤 `_data` 를 지운다. 이 결과(뼈대)는 사용자와 무관해 판 단위로 캐시한다.
 *
 * 섹션에 배경색이 있으면 그 섹션 블록의 글자 색은 배경 대비로 고른다({@see Contrast}).
 *
 * 봇 렌더러는 객체 `style` 을 내보내지 않는다(1a T1). 그래서 열 수·배경은 CSS 변수(사람 화면 React style)로만
 * 넘기고, 클래스에는 변수의 대체값을 적어 봇 화면은 1열·투명 배경으로 보이게 한다.
 *
 * 1c 구조: 옛 「안쪽 감싸개 + 열 격자」 두 단을 격자 한 단으로 합쳤다(블록 노드에 깊이를 남기려고 — 확장 깊이 상한 10).
 * 배경이 없으면 격자에 안쪽 여백을 두지 않아 블록 바깥 경계가 home-widgets 칸과 같은 자리에 온다.
 */
final class PageViewBuilder
{
    private const GRID_BASE = 'gbuilder:grid gbuilder:items-start gbuilder:grid-cols-[repeat(var(--gbuilder-cols,1),minmax(0,1fr))]';

    private const GRID_MOBILE_BASE = 'gbuilder:grid gbuilder:items-start gbuilder:grid-cols-1';

    /** 배경 있음: 색 상자(안쪽 여백·둥근 모서리) */
    private const GRID_ACCENT = 'gbuilder:gap-6 gbuilder:p-4 gbuilder:rounded-lg gbuilder:bg-[color:var(--gbuilder-accent,transparent)]';

    private const GRID_ACCENT_MOBILE = 'gbuilder:gap-4 gbuilder:p-4 gbuilder:rounded-lg gbuilder:bg-[color:var(--gbuilder-accent,transparent)]';

    /** 배경 없음: 칸 사이만(home-widgets 섹션 칸 사이 1.5rem 과 같다) */
    private const GRID_PLAIN = 'gbuilder:gap-6';

    private const GRID_PLAIN_MOBILE = 'gbuilder:gap-4';

    /** 0.9.0 전체 폭 + 배경: 창 끝까지 칠하는 띠(둥근 모서리 없음, 위아래 여백만 — 블록도 창 끝까지) */
    private const GRID_BAND = 'gbuilder:gap-6 gbuilder:py-4 gbuilder:bg-[color:var(--gbuilder-accent,transparent)]';

    private const GRID_BAND_MOBILE = 'gbuilder:gap-4 gbuilder:py-4 gbuilder:bg-[color:var(--gbuilder-accent,transparent)]';

    /**
     * 0.9.0 full width: blocks span the window. Blocks whose letters would touch the window edge keep the page frame's
     * side gutter inside their box (CSS `gbuilder-fb` — half of the section's `--gbuilder-gut`, 1rem / 2rem desktop).
     */
    private const FULL_GUTTER = 'gbuilder-fb';

    /**
     * 0.9.0 template setting "hide the title of linked pages" ({@see TemplateOptions}): every section row of a template
     * drawn inside a general page carries this mark while the setting is on. Builder CSS hides the page's title row and
     * published date in the page card that holds a marked section (the h1 stays in the document). Home never gets it.
     */
    public const HIDE_TITLE = 'gbuilder-ht';

    /**
     * 0.9.0 full width: the outer box of every block is square — the block wrapper, the picture of an image block, the
     * cards of a card grid and the box of a wide YouTube video (builder CSS `gbuilder-sq`: no rounded corners). Small
     * parts inside a block keep theirs.
     */
    public const SQUARE = 'gbuilder-sq';

    /** Content widths of the section widths (px) — what `sizes` tells the browser a picture can be at most */
    private const PICTURE_MAX = ['outer' => 1216, 'content' => 896];

    /** While true, the next uploaded picture is the first of the page (asked for at once, with high priority) */
    private bool $leadPicture = true;

    public function __construct(private readonly BlockRegistry $blocks) {}

    /**
     * 게시본이 없을 때의 화면 데이터.
     *
     * @return array{has_sections: false, revision: int, sections: list<never>}
     */
    public static function empty(): array
    {
        return ['has_sections' => false, 'revision' => 0, 'sections' => []];
    }

    /**
     * @param  array<string, mixed>  $config  {@see \Plugins\G7\Builder\Schema\PageSanitizer} 가 정제한 구성
     * @param  int  $revision  게시 판 번호
     * @param  bool  $embed  홈이 아닌 템플릿(일반 페이지 본문 안) — 히어로 제목은 h2(페이지 제목 h1 과 겹치지 않게)
     * @return array<string, mixed>
     */
    public function build(array $config, int $revision, bool $embed = false): array
    {
        $sections = [];
        $mark = $embed && TemplateOptions::hidePageTitle($config) ? ' '.self::HIDE_TITLE : '';

        $this->leadPicture = true;

        foreach (array_values($config['sections'] ?? []) as $i => $section) {
            if ($i > 0) {
                // only a picture in the first section can be the one a visitor sees first
                $this->leadPicture = false;
            }
            $sections[] = $this->section($section, $embed, $mark);
        }

        return [
            'has_sections' => $sections !== [],
            'revision' => $revision,
            'sections' => $sections,
        ];
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    private function section(array $section, bool $embed, string $mark): array
    {
        $settings = $section['settings'] ?? [];
        $padding = SectionSettings::PADDING[$settings['padding'] ?? ''] ?? SectionSettings::PADDING[SectionSettings::DEFAULT_PADDING];
        $widthKey = isset(SectionSettings::WIDTH[$settings['width'] ?? '']) ? $settings['width'] : SectionSettings::DEFAULT_WIDTH;
        $row = SectionSettings::WIDTH[$widthKey].' '.$padding;
        $rowDesktop = SectionSettings::WIDTH_DESKTOP[$widthKey].' '.$padding;
        $accent = is_string($settings['background'] ?? null) ? $settings['background'] : '';
        $tone = Contrast::toneFor($accent);
        $border = self::border($settings, $widthKey === 'full');
        $columns = [];

        foreach ($section['columns'] ?? [] as $column) {
            $blocks = [];

            foreach ($column['blocks'] ?? [] as $block) {
                if (! $this->blocks->has((string) ($block['type'] ?? ''))) {
                    continue;
                }

                $view = [
                    'id' => (string) $block['id'],
                    'type' => (string) $block['type'],
                ] + $this->blocks->get((string) $block['type'])->view($block['props'] ?? [], $tone);

                if ($border !== null && isset($view['wrap_class'])) {
                    // block card border of the section (outside of the card only)
                    $view['wrap_class'] .= ' '.$border['class'];
                }

                if ($widthKey === 'full' && isset($view['wrap_class']) && self::lettersAtEdge($view)) {
                    $view['wrap_class'] .= ' '.self::FULL_GUTTER;
                }

                if ($widthKey === 'full') {
                    // the outer boxes span the window: square corners (inner buttons and thumbnails keep theirs)
                    foreach (['wrap_class', 'img_class', 'card_class'] as $k) {
                        if (isset($view[$k])) {
                            $view[$k] .= ' '.self::SQUARE;
                        }
                    }
                    // a YouTube box spans the window too — except an upright one, which stays a centred card
                    if ($view['type'] === 'youtube' && isset($view['box_class']) && ($view['shape'] ?? '') !== 'tall') {
                        $view['box_class'] .= ' '.self::SQUARE;
                    }
                }

                if ($widthKey === 'full' && in_array($view['type'], ['image', 'youtube', 'map', 'slider'], true)) {
                    // the picture spans the window; a caption below it (and the slider's button row) keeps the gutter
                    // (an overlay caption has its own padding)
                    foreach (['caption_class', 'caption_title_class', 'bar_class'] as $k) {
                        if (isset($view[$k]) && ($view['overlay'] ?? false) !== true) {
                            $view[$k] .= ' '.self::FULL_GUTTER;
                        }
                    }
                }

                $view = $this->pictures($view, $widthKey, count($section['columns'] ?? []));

                if ($view['type'] === 'faq') {
                    // page-local open/closed state key of this block (a page piece adds its number in front — FaqState)
                    $view['state_key'] = 'f-'.$view['id'];
                }

                if ($embed && $view['type'] === 'hero') {
                    // 페이지 제목(h1)과 겹치지 않게 템플릿의 히어로 제목은 h2(0.8.0)
                    $view['is_h1'] = false;
                    $view['is_h2'] = true;
                }

                $blocks[] = $view;
            }

            $columns[] = [
                'id' => (string) ($column['id'] ?? ''),
                'blocks' => $blocks,
            ];
        }

        $id = (string) ($section['id'] ?? '');
        $hasAccent = $accent !== '';

        if ($widthKey === 'full') {
            // 0.9.0: the section, its background and every block in it span the window (no side padding on the grid)
            $grid = self::GRID_BASE.' '.($hasAccent ? self::GRID_BAND : self::GRID_PLAIN);
            $gridMobile = self::GRID_MOBILE_BASE.' '.($hasAccent ? self::GRID_BAND_MOBILE : self::GRID_PLAIN_MOBILE);
        } else {
            $grid = self::GRID_BASE.' '.($hasAccent ? self::GRID_ACCENT : self::GRID_PLAIN);
            $gridMobile = self::GRID_MOBILE_BASE.' '.($hasAccent ? self::GRID_ACCENT_MOBILE : self::GRID_PLAIN_MOBILE);
        }

        return [
            'id' => $id,
            'testid' => 'gbuilder-sec-'.$id,
            'row_class' => $row.$mark,
            // 모바일 구간 값은 기본 클래스를 통째로 바꾼다(엔진 responsive 규칙) — 숨김이면 숨김 클래스만(제목 숨김 표식은 남김).
            'row_mobile_class' => (! empty($settings['hide_mobile']) ? 'gbuilder:hidden' : $row).$mark,
            'row_desktop_class' => $rowDesktop.$mark,
            'grid_class' => $grid,
            'grid_mobile_class' => $gridMobile,
            // border variables only when a border colour is set (sections without one keep their exact output)
            'vars' => [
                'cols' => (string) count($columns),
                'accent' => $accent,
            ] + ($border['vars'] ?? []),
            'cols' => $columns,
        ];
    }

    /**
     * The pictures of one block placed in its section, and whether the block took the place of the page's first picture.
     *
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    private function pictures(array $view, string $widthKey, int $columns): array
    {
        if (is_array($view['pic'] ?? null)) {
            // an uploaded picture: how wide it can be here, and whether it is the first one of the page
            $view['pic'] = self::placePicture($view['pic'], $widthKey, $columns, $this->leadPicture);
            $this->leadPicture = false;
        } elseif (($view['has_image'] ?? false) === true || ($view['has_bg_image'] ?? false) === true) {
            // a picture by address comes first: no uploaded picture after it is the first one any more
            $this->leadPicture = false;
        } elseif (is_array($view['slides'] ?? null)) {
            // a slider: only its first slide can be the first picture; the others wait until they are near the screen
            foreach ($view['slides'] as $n => $slide) {
                $first = $n === 0 && $this->leadPicture;
                if (is_array($slide['pic'] ?? null)) {
                    $view['slides'][$n]['pic'] = self::placePicture($slide['pic'], $widthKey, $columns, $first);
                }
                $view['slides'][$n]['loading'] = $first ? 'eager' : 'lazy';
                $view['slides'][$n]['priority'] = $first ? 'high' : 'auto';
            }
            $this->leadPicture = false;
        }

        return $view;
    }

    /**
     * Picture data placed in its section: `sizes` from the section width and the number of columns (the columns sit
     * side by side from 768px up; below that the square copy is used), and the first picture of the page loads at once.
     *
     * @param  array<string, mixed>  $pic
     * @return array<string, mixed>
     */
    private static function placePicture(array $pic, string $widthKey, int $columns, bool $lead): array
    {
        $n = max(1, $columns);
        if (($pic['srcset'] ?? '') !== '') {
            $share = (int) ceil(100 / $n).'vw';
            $max = self::PICTURE_MAX[$widthKey] ?? 0;
            $pic['sizes'] = $max > 0 ? '(min-width: '.$max.'px) '.(int) ceil($max / $n).'px, '.$share : $share;
        }
        if ($lead) {
            $pic['loading'] = 'eager';
            $pic['priority'] = 'high';
        }

        return $pic;
    }

    /**
     * Blocks without a box of their own around their letters: text, buttons, a hero without a background, a flat
     * feature grid, flat number highlights, FAQ lines. Cards (board lists, HTML, card grid, card numbers, FAQ cards),
     * images, a hero with a background, the call-to-action band (its own padded box) and the spacer go edge to edge.
     *
     * @param  array<string, mixed>  $view
     */
    private static function lettersAtEdge(array $view): bool
    {
        return match ($view['type']) {
            'text', 'button', 'social' => true,
            'hero' => ($view['has_bg_image'] ?? false) !== true && ($view['has_color'] ?? false) !== true,
            'grid' => ! str_contains((string) ($view['card_class'] ?? ''), 'gbuilder:p-5'),
            'stats', 'faq' => ($view['is_card'] ?? false) !== true,
            default => false,
        };
    }

    /**
     * Section block border: class + variables, or null when no colour is set (values outside the lists: defaults).
     * In a full-width section the radius class is left out (square blocks); the variable still carries the stored value.
     *
     * @param  array<string, mixed>  $settings
     * @return array{class: string, vars: array{bc: string, bw: string, br: string}}|null
     */
    private static function border(array $settings, bool $full = false): ?array
    {
        $color = is_string($settings['border_color'] ?? null) ? $settings['border_color'] : '';
        if (preg_match('/^#[0-9a-f]{6}$/', $color) !== 1) {
            return null;
        }
        $width = in_array($settings['border_width'] ?? null, SectionSettings::BORDER_WIDTHS, true) ? $settings['border_width'] : '1';
        $style = in_array($settings['border_style'] ?? null, SectionSettings::BORDER_STYLES, true) ? $settings['border_style'] : 'solid';
        $radius = in_array($settings['border_radius'] ?? null, SectionSettings::BORDER_RADII, true) ? $settings['border_radius'] : '0';

        return [
            'class' => SectionSettings::BORDER_BASE_CLASS.' '.SectionSettings::BORDER_STYLE_CLASS[$style].($radius !== '0' && ! $full ? ' '.SectionSettings::BORDER_RADIUS_CLASS : ''),
            'vars' => ['bc' => $color, 'bw' => $width.'px', 'br' => $radius.'px'],
        ];
    }
}
