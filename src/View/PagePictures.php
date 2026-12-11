<?php

namespace Plugins\G7\Builder\View;

/**
 * The pictures of one page's screen data: which one a visitor sees first (asked for at once, with high priority — every
 * other one is lazy), and how wide an uploaded picture can be where it stands.
 *
 * {@see PageViewBuilder} tells it when a section starts and hands it each block in page order.
 */
final class PagePictures
{
    /** Content widths of the section widths (px) — what `sizes` tells the browser a picture can be at most */
    private const MAX_WIDTH = ['outer' => 1216, 'content' => 896];

    /** Page side gutters around a body or wide section (2 × 2rem on desktop, px) — below the section's maximum width */
    private const PAGE_GUTTERS_PX = 64;

    /** Gap between the columns of a section (1.5rem, px) */
    private const COLUMN_GAP_PX = 24;

    /**
     * Board picture blocks and how many of their thumbnails load at once when the block holds the page's first picture:
     * the gallery's first row (4 on wide screens — 2 on phones, so 2 more small ones), the webzine's first line.
     */
    private const LEAD_ITEMS = ['gallery' => 4, 'webzine' => 1];

    /** The phone class of a section hidden on phones */
    public const HIDDEN = 'gbuilder:hidden';

    /** How the first picture is asked for */
    private const AT_ONCE = ['loading' => 'eager', 'priority' => 'high'];

    /** How every other picture is */
    private const LATER = ['loading' => 'lazy', 'priority' => 'auto'];

    /** While true, the next picture is the first of the page */
    private bool $lead = true;

    /**
     * A section starts. Only a picture in the first section can be the one a visitor sees first — and not when that
     * section is hidden on phones (they would ask for a picture they never show, at once).
     *
     * @param  array<string, mixed>  $settings
     */
    public function section(int $index, array $settings): void
    {
        $this->lead = $index === 0 && empty($settings['hide_mobile']);
    }

    /**
     * The pictures of one block placed in its section, and whether the block took the place of the page's first picture.
     *
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    public function place(array $view, string $widthKey, int $columns): array
    {
        if (is_array($view['pic'] ?? null)) {
            // an uploaded picture: how wide it can be here, and whether it is the first one of the page
            $view['pic'] = self::sized($view['pic'], $widthKey, $columns);
            if ($this->lead) {
                $view['pic'] = array_replace($view['pic'], self::AT_ONCE);
            }
            $this->lead = false;
        } elseif (($view['has_image'] ?? false) === true || ($view['has_bg_image'] ?? false) === true) {
            // a picture by address (image, banner background)
            $view['img_loading'] = $this->lead ? 'eager' : 'lazy';
            $view['img_priority'] = $this->lead ? 'high' : 'auto';
            $this->lead = false;
        } elseif (isset(self::LEAD_ITEMS[$view['type']])) {
            // a board picture block (its thumbnails come with the block data): as the first picture block its first row
            // loads at once (overlay: `lead_items`); either way no picture after it is the first one
            if ($this->lead) {
                $view['lead_items'] = self::LEAD_ITEMS[$view['type']];
            }
            $this->lead = false;
        } elseif (is_array($view['slides'] ?? null)) {
            // a slider: only its first slide can be the first picture; the others wait until they are near the screen
            foreach ($view['slides'] as $n => $slide) {
                if (is_array($slide['pic'] ?? null)) {
                    // how it is asked for stands on the slide, uploaded or by address
                    $view['slides'][$n]['pic'] = array_diff_key(self::sized($slide['pic'], $widthKey, $columns), self::AT_ONCE);
                }
                $view['slides'][$n] = array_replace($view['slides'][$n], $n === 0 && $this->lead ? self::AT_ONCE : self::LATER);
            }
            $this->lead = false;
        }

        return $view;
    }

    /**
     * Is there a picture every visitor sees in these sections, filled with their block data? (a template piece of a
     * general page: {@see later()} for the pieces after it) A section hidden on phones does not count, and neither does
     * a board picture block without a thumbnail: the next template may then hold the first picture.
     *
     * @param  list<array<string, mixed>>  $sections
     */
    public static function any(array $sections): bool
    {
        foreach ($sections as $section) {
            if (str_starts_with((string) ($section['row_mobile_class'] ?? ''), self::HIDDEN)) {
                continue;
            }
            foreach ($section['cols'] ?? [] as $col) {
                foreach ($col['blocks'] ?? [] as $block) {
                    if (self::pictured($block)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private static function pictured(array $block): bool
    {
        if (isset(self::LEAD_ITEMS[$block['type'] ?? ''])) {
            foreach (is_array($block['items'] ?? null) ? $block['items'] : [] as $item) {
                if (($item['has_thumbnail'] ?? false) === true || is_string($item['fallback_image'] ?? null)) {
                    return true;
                }
            }

            return false;
        }

        return is_array($block['pic'] ?? null) || is_array($block['slides'] ?? null)
            || ($block['has_image'] ?? false) === true || ($block['has_bg_image'] ?? false) === true;
    }

    /**
     * The same sections with no first picture: each template is built as if it were the page, but a page with several
     * templates has one first picture, in the first template that holds any.
     *
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public static function later(array $sections): array
    {
        foreach ($sections as $s => $section) {
            foreach ($section['cols'] ?? [] as $c => $col) {
                foreach ($col['blocks'] ?? [] as $b => $block) {
                    unset($block['lead_items']);
                    if (is_array($block['pic'] ?? null)) {
                        $block['pic'] = array_replace($block['pic'], self::LATER);
                    }
                    if (isset($block['img_loading'])) {
                        $block['img_loading'] = self::LATER['loading'];
                        $block['img_priority'] = self::LATER['priority'];
                    }
                    foreach (is_array($block['slides'] ?? null) ? $block['slides'] : [] as $n => $slide) {
                        $block['slides'][$n] = array_replace($slide, self::LATER);
                    }
                    $sections[$s]['cols'][$c]['blocks'][$b] = $block;
                }
            }
        }

        return $sections;
    }

    /**
     * `sizes` of an uploaded picture, from the section width tier and the number of columns (the columns sit side by
     * side from 768px up; below that the square copy is used).
     *
     * A body or wide section is the window less the page side gutters until it reaches its maximum width, then that
     * maximum; columns share it less the gaps between them. A full-width section is the window (the picture really is
     * that wide — at 1440 the 2560 copy is the right pick; a smaller copy would be stretched).
     *
     * @param  array<string, mixed>  $pic
     * @return array<string, mixed>
     */
    private static function sized(array $pic, string $widthKey, int $columns): array
    {
        if (($pic['srcset'] ?? '') === '') {
            return $pic;
        }
        $n = max(1, $columns);
        $max = self::MAX_WIDTH[$widthKey] ?? 0;
        $gaps = ($n - 1) * self::COLUMN_GAP_PX;
        $less = ($max > 0 ? self::PAGE_GUTTERS_PX : 0) + $gaps;
        $fluid = $less === 0 ? '100vw' : ($n === 1 ? 'calc(100vw - '.$less.'px)' : 'calc((100vw - '.$less.'px) / '.$n.')');
        $pic['sizes'] = $max > 0
            ? '(min-width: '.($max + self::PAGE_GUTTERS_PX).'px) '.(int) ceil(($max - $gaps) / $n).'px, '.$fluid
            : $fluid;

        return $pic;
    }
}
