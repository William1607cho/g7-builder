<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\LinkUrl;

/**
 * `grid` — feature grid. 1–12 items: icon (optional), title (40), description (200), link (optional, checked — on the title).
 *
 * Columns: desktop 2–4 (fewer when the block itself is narrow), phone 1–2 (engine `responsive`). Look: card
 * (background and border) or flat. Icon colour: the accent tone. An item whose title and description are both empty is
 * not drawn. The link is checked again when drawn. A flat grid on a section with a background takes the background's
 * contrast tone for letters and icons (a card keeps its own background).
 */
final class GridBlock implements BlockType
{
    public const MIN = 1;

    public const MAX = 12;

    /**
     * Columns follow the block's own width (container query on the block card), not the window — a 4-column
     * grid in a content-width section or a narrow column steps down 4 → 3 → 2 → 1 at 768·576·384px of block width.
     */
    private const COLS = [
        '2' => 'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2',
        '3' => 'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3',
        '4' => 'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3 gbuilder:@3xl:grid-cols-4',
    ];

    private const COLS_MOBILE = ColumnGrid::COLS_MOBILE;

    private const ITEM = 'gbuilder:flex gbuilder:min-w-0 gbuilder:flex-col gbuilder:gap-2';

    private const CARD = ColumnGrid::CARD;

    /** [title, description, icon] letter tone — '' = no background (or a card); on a background {@see ColumnGrid::ON_BACKGROUND} */
    private const TONE = [
        '' => [
            'gbuilder:text-gray-900 gbuilder:dark:text-white',
            'gbuilder:text-gray-600 gbuilder:dark:text-gray-300',
            'gbuilder:text-[color:var(--color-primary-600,#2563eb)] gbuilder:dark:text-[color:var(--color-primary-400,#60a5fa)]',
        ],
    ] + ColumnGrid::ON_BACKGROUND;

    public function type(): string
    {
        return 'grid';
    }

    public function fields(): array
    {
        $item = [
            'icon' => ['kind' => 'icon', 'default' => ''],
            'title' => ['kind' => 'text', 'max' => 40, 'default' => ''],
            'body' => ['kind' => 'multiline', 'max' => 200, 'default' => ''],
            'href' => ['kind' => 'link', 'default' => ''],
        ];

        return [
            'items' => ['kind' => 'list', 'item' => $item, 'min' => self::MIN, 'max' => self::MAX,
                'default' => array_fill(0, 3, ['icon' => '', 'title' => '', 'body' => '', 'href' => ''])],
            // `row: settings` (admin form only): the dropdowns are drawn as one table under the items — names on one
            // line, dropdowns on the next (stored data unchanged)
            'cols' => ['kind' => 'enum', 'values' => array_map('strval', array_keys(self::COLS)), 'default' => '3', 'row' => 'settings'],
            'cols_mobile' => ['kind' => 'enum', 'values' => array_map('strval', array_keys(self::COLS_MOBILE)), 'default' => '1', 'row' => 'settings'],
            'style' => ['kind' => 'enum', 'values' => ['card', 'flat'], 'default' => 'card', 'row' => 'settings'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $card = ($props['style'] ?? 'card') !== 'flat';
        [$titleTone, $bodyTone, $iconTone] = self::TONE[$card ? '' : ($tone ?? '')] ?? self::TONE[''];
        $items = [];

        foreach (is_array($props['items'] ?? null) ? $props['items'] : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $title = is_string($item['title'] ?? null) ? $item['title'] : '';
            $body = is_string($item['body'] ?? null) ? $item['body'] : '';
            if ($title === '' && $body === '') {
                continue;
            }
            $icon = is_string($item['icon'] ?? null) ? $item['icon'] : '';
            $href = LinkUrl::clean($item['href'] ?? '', LinkUrl::LINK);
            $items[] = [
                'icon' => $icon, 'has_icon' => $icon !== '',
                'title' => $title, 'has_title' => $title !== '',
                'body' => $body, 'has_body' => $body !== '',
                'href' => $href, 'has_link' => $href !== '' && $title !== '',
            ];
        }

        $cols = self::COLS[(string) ($props['cols'] ?? '')] ?? self::COLS['3'];
        $colsMobile = ColumnGrid::mobile($props['cols_mobile'] ?? '', '1');

        return [
            'wrap_class' => 'gbuilder:w-full gbuilder:@container',
            'has_items' => $items !== [],
            'items' => $items,
            'grid_class' => 'gbuilder:grid gbuilder:gap-6 '.$cols,
            'grid_mobile_class' => 'gbuilder:grid gbuilder:gap-4 '.$colsMobile,
            'card_class' => self::ITEM.($card ? ' '.self::CARD : ''),
            'icon_class' => 'gbuilder:size-8 gbuilder:shrink-0 '.$iconTone,
            'title_class' => 'gbuilder:m-0 gbuilder:text-lg gbuilder:font-semibold gbuilder:leading-snug '.$titleTone,
            'link_class' => 'gbuilder:text-inherit gbuilder:underline-offset-4 gbuilder:hover:underline',
            'body_class' => 'gbuilder:m-0 gbuilder:whitespace-pre-line gbuilder:text-sm gbuilder:leading-relaxed '.$bodyTone,
        ];
    }
}
