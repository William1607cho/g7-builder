<?php

namespace Plugins\G7\Builder\View;

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\SectionSettings;
use Plugins\G7\Builder\Schema\TemplateOptions;

/**
 * Sanitized layout → screen data (the skeleton) — no HTTP, no DB.
 *
 * Visitor pages (the overlay's data source) and bot pages (`core.seo.filter_context`) get the same result. The order,
 * the class strings and the CSS variable values are all decided here; layout expressions only draw them.
 *
 * Shape:
 *   { has_sections, revision,
 *     sections: [ { id, testid, row_class, row_mobile_class, row_desktop_class, grid_class, grid_mobile_class,
 *                   vars: { cols, accent },
 *                   cols: [ { id, blocks: [ { id, type, …the block's screen data } ] } ] } ] }
 *
 * A block with board data leaves only `_data` (its sanitized input) here; {@see BlockDataService} fills in the posts per
 * request and removes `_data`. The skeleton does not depend on the reader, so it is cached per revision.
 *
 * On a section with a background colour the letters of its blocks take the tone that contrasts with it ({@see Contrast}).
 *
 * The bot renderer writes no `style` objects: the column count and the background go out as CSS variables (React `style`
 * on visitor pages), and the classes name a fallback, so a bot page shows one column on a transparent background.
 *
 * A section is one grid (no inner wrapper: block nodes need the depth — an extension may nest 10 deep at most).
 */
final class PageViewBuilder
{
    private const GRID_BASE = 'gbuilder:grid gbuilder:items-start gbuilder:grid-cols-[repeat(var(--gbuilder-cols,1),minmax(0,1fr))]';

    private const GRID_MOBILE_BASE = 'gbuilder:grid gbuilder:items-start gbuilder:grid-cols-1';

    /** With a background: a coloured box (padding, rounded corners) */
    private const GRID_ACCENT = 'gbuilder:gap-6 gbuilder:p-4 gbuilder:rounded-lg gbuilder:bg-[color:var(--gbuilder-accent,transparent)]';

    private const GRID_ACCENT_MOBILE = 'gbuilder:gap-4 gbuilder:p-4 gbuilder:rounded-lg gbuilder:bg-[color:var(--gbuilder-accent,transparent)]';

    /** Without one: only the gaps between the columns and blocks (1.5rem) */
    private const GRID_PLAIN = 'gbuilder:gap-6';

    private const GRID_PLAIN_MOBILE = 'gbuilder:gap-4';

    /** Full width with a background: a band to the window's edges (square, padding above and below only) */
    private const GRID_BAND = 'gbuilder:gap-6 gbuilder:py-4 gbuilder:bg-[color:var(--gbuilder-accent,transparent)]';

    private const GRID_BAND_MOBILE = 'gbuilder:gap-4 gbuilder:py-4 gbuilder:bg-[color:var(--gbuilder-accent,transparent)]';

    /**
     * Full width: blocks span the window. Blocks whose letters would touch the window edge keep the page frame's
     * side gutter inside their box (CSS `gbuilder-fb` — half of the section's `--gbuilder-gut`, 1rem / 2rem desktop).
     */
    private const FULL_GUTTER = 'gbuilder-fb';

    /**
     * Template setting "hide the title of linked pages" ({@see TemplateOptions}): every section row of a template
     * drawn inside a general page carries this mark while the setting is on. Builder CSS hides the page's title row and
     * published date in the page card that holds a marked section (the h1 stays in the document). Home never gets it.
     */
    public const HIDE_TITLE = 'gbuilder-ht';

    /**
     * Full width: the outer box of every block is square — the block wrapper, the picture of an image block, the
     * cards of a card grid and the box of a wide YouTube video (builder CSS `gbuilder-sq`: no rounded corners). Small
     * parts inside a block keep theirs.
     */
    public const SQUARE = 'gbuilder-sq';

    /** Blocks that are one picture or frame: on a full-width section it spans the window */
    private const FRAME_BLOCKS = ['image', 'youtube', 'map', 'slider'];

    private readonly PagePictures $pictures;

    public function __construct(private readonly BlockRegistry $blocks)
    {
        $this->pictures = new PagePictures;
    }

    /**
     * Screen data while nothing is published.
     *
     * @return array{has_sections: false, revision: int, sections: list<never>}
     */
    public static function empty(): array
    {
        return ['has_sections' => false, 'revision' => 0, 'sections' => []];
    }

    /**
     * @param  array<string, mixed>  $config  a layout {@see \Plugins\G7\Builder\Schema\PageSanitizer} has sanitized
     * @param  int  $revision  published revision
     * @param  bool  $embed  a template drawn inside a general page, not home — its hero title is an h2 (the page title is the h1)
     * @return array<string, mixed>
     */
    public function build(array $config, int $revision, bool $embed = false): array
    {
        $sections = [];
        $mark = $embed && TemplateOptions::hidePageTitle($config) ? ' '.self::HIDE_TITLE : '';

        foreach (array_values($config['sections'] ?? []) as $i => $section) {
            $this->pictures->section($i, $section['settings'] ?? []);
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
                if ($this->blocks->has((string) ($block['type'] ?? ''))) {
                    $view = $this->block($block, $tone, $widthKey, $border['class'] ?? '', $embed);
                    $blocks[] = $this->pictures->place($view, $widthKey, count($section['columns'] ?? []));
                }
            }

            $columns[] = [
                'id' => (string) ($column['id'] ?? ''),
                'blocks' => $blocks,
            ];
        }

        $id = (string) ($section['id'] ?? '');
        [$grid, $gridMobile] = self::gridClasses($widthKey === 'full', $accent !== '');

        return [
            'id' => $id,
            'testid' => 'gbuilder-sec-'.$id,
            'row_class' => $row.$mark,
            // the phone value replaces the whole class (the engine's `responsive` rule): a hidden section has only the
            // hiding class there, and the title mark stays
            'row_mobile_class' => (! empty($settings['hide_mobile']) ? PagePictures::HIDDEN : $row).$mark,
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
     * One block's screen data in its section: the block's own, with the section's card border and width, the open state
     * key of a question list and the title level of a hero.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function block(array $block, ?string $tone, string $widthKey, string $borderClass, bool $embed): array
    {
        $view = [
            'id' => (string) $block['id'],
            'type' => (string) $block['type'],
        ] + $this->blocks->get((string) $block['type'])->view($block['props'] ?? [], $tone);

        if ($borderClass !== '' && isset($view['wrap_class'])) {
            // block card border of the section (outside of the card only)
            $view['wrap_class'] .= ' '.$borderClass;
        }

        if ($widthKey === 'full') {
            $view = self::fullWidth($view);
        }

        if ($view['type'] === 'faq') {
            // page-local open/closed state key of this block (a page piece adds its number in front — FaqState)
            $view['state_key'] = 'f-'.$view['id'];
        }

        if ($embed && $view['type'] === 'hero') {
            // inside a general page the page title is the h1
            $view['is_h1'] = false;
            $view['is_h2'] = true;
        }

        return $view;
    }

    /**
     * A block on a full-width section: its outer boxes span the window with square corners (inner buttons and thumbnails
     * keep theirs); letters without a box of their own, and a caption below a picture, keep the page's side gutter.
     *
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    private static function fullWidth(array $view): array
    {
        if (isset($view['wrap_class']) && self::lettersAtEdge($view)) {
            $view['wrap_class'] .= ' '.self::FULL_GUTTER;
        }

        foreach (['wrap_class', 'img_class', 'card_class'] as $k) {
            if (isset($view[$k])) {
                $view[$k] .= ' '.self::SQUARE;
            }
        }

        // a YouTube box spans the window too — except an upright one, which stays a centred card
        if ($view['type'] === 'youtube' && isset($view['box_class']) && ($view['shape'] ?? '') !== 'tall') {
            $view['box_class'] .= ' '.self::SQUARE;
        }

        // an overlay caption has its own padding; a slider's controls sit on the picture
        if (in_array($view['type'], self::FRAME_BLOCKS, true) && ($view['overlay'] ?? false) !== true) {
            foreach (['caption_class', 'caption_title_class'] as $k) {
                if (isset($view[$k])) {
                    $view[$k] .= ' '.self::FULL_GUTTER;
                }
            }
        }

        return $view;
    }

    /**
     * Grid classes of a section: [wide, phone]. On a full-width section a background is a band to the window's edges (no
     * side padding on the grid), elsewhere a rounded box.
     *
     * @return array{0: string, 1: string}
     */
    private static function gridClasses(bool $full, bool $accent): array
    {
        [$wide, $phone] = match (true) {
            ! $accent => [self::GRID_PLAIN, self::GRID_PLAIN_MOBILE],
            $full => [self::GRID_BAND, self::GRID_BAND_MOBILE],
            default => [self::GRID_ACCENT, self::GRID_ACCENT_MOBILE],
        };

        return [self::GRID_BASE.' '.$wide, self::GRID_MOBILE_BASE.' '.$phone];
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
        if (preg_match('/^#[0-9a-f]{6}$/D', $color) !== 1) {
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
