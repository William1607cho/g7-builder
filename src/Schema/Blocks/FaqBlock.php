<?php

namespace Plugins\G7\Builder\Schema\Blocks;

use Plugins\G7\Builder\Schema\Contrast;

/**
 * `faq` — questions and answers: 1–30 items, each a question (200) and a plain-text answer (2000, line breaks kept).
 *
 * - Each question is a button inside an h3; pressing it opens or closes its answer through page-local state
 *   (core layout action `setState`, no script of our own). Several answers can be open (default) or only one.
 *   "Open the first item" starts with the first answer open.
 * - Answers are always in the page and only hidden by a class, so screen readers and search engines get the text.
 *   On the bot page every answer is open (the bot paths set `open_all`, {@see \Plugins\G7\Builder\View\FaqState}).
 * - Look: lines between items, or cards. Lines on a section background take the background tone.
 * - The state key (`state_key`) is set from the block id by the screen data builder and prefixed per page piece.
 * Items with an empty question or answer are not drawn.
 */
final class FaqBlock implements BlockType
{
    public const MIN = 1;

    public const MAX = 30;

    private const CARD = 'gbuilder:rounded-xl gbuilder:border gbuilder:border-gray-100 gbuilder:bg-white gbuilder:shadow-sm gbuilder:dark:border-gray-700 gbuilder:dark:bg-gray-800';

    private const LINE = 'gbuilder:border-b gbuilder:border-gray-200 gbuilder:dark:border-gray-700';

    /** [question, answer] letter tone — '' = no background (or a card) */
    private const TONE = [
        '' => ['gbuilder:text-gray-900 gbuilder:dark:text-white', 'gbuilder:text-gray-700 gbuilder:dark:text-gray-300'],
        Contrast::ON_DARK => ['gbuilder:text-white', 'gbuilder:text-white'],
        Contrast::ON_LIGHT => ['gbuilder:text-black', 'gbuilder:text-black'],
    ];

    private const Q = 'gbuilder:m-0 gbuilder:flex gbuilder:w-full gbuilder:cursor-pointer gbuilder:items-center gbuilder:justify-between gbuilder:gap-4 gbuilder:border-0 gbuilder:bg-transparent gbuilder:py-4 gbuilder:text-left gbuilder:text-base gbuilder:font-semibold gbuilder:leading-snug gbuilder:focus-visible:outline-none gbuilder:focus-visible:ring-2 gbuilder:focus-visible:ring-[color:var(--color-primary-500,#3b82f6)]';

    private const A = 'gbuilder:m-0 gbuilder:whitespace-pre-line gbuilder:pb-4 gbuilder:text-sm gbuilder:leading-relaxed';

    public function type(): string
    {
        return 'faq';
    }

    public function fields(): array
    {
        return [
            'items' => ['kind' => 'list', 'item' => [
                'q' => ['kind' => 'text', 'max' => 200, 'default' => ''],
                'a' => ['kind' => 'multiline', 'max' => 2000, 'default' => ''],
            ], 'min' => self::MIN, 'max' => self::MAX, 'default' => array_fill(0, 2, ['q' => '', 'a' => ''])],
            // `row: settings` (admin form only): drawn as one table under the items — names on one line, controls on the
            // next (stored data unchanged)
            'mode' => ['kind' => 'enum', 'values' => ['multi', 'single'], 'default' => 'multi', 'row' => 'settings'],
            'open_first' => ['kind' => 'bool', 'default' => false, 'row' => 'settings'],
            'style' => ['kind' => 'enum', 'values' => ['line', 'card'], 'default' => 'line', 'row' => 'settings'],
        ];
    }

    public function view(array $props, ?string $tone = null): array
    {
        $card = ($props['style'] ?? 'line') === 'card';
        [$qTone, $aTone] = self::TONE[$card ? '' : ($tone ?? '')] ?? self::TONE[''];
        $items = [];

        foreach (is_array($props['items'] ?? null) ? $props['items'] : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $q = is_string($item['q'] ?? null) ? $item['q'] : '';
            $a = is_string($item['a'] ?? null) ? $item['a'] : '';
            if ($q === '' || $a === '') {
                continue;
            }
            $items[] = ['q' => $q, 'a' => $a];
        }

        $pad = $card ? ' gbuilder:px-5' : '';

        return [
            'wrap_class' => 'gbuilder:w-full',
            'list_class' => 'gbuilder:flex gbuilder:flex-col'.($card ? ' gbuilder:gap-3' : ' gbuilder:border-t gbuilder:border-gray-200 gbuilder:dark:border-gray-700'),
            'has_items' => $items !== [],
            'items' => $items,
            'is_card' => $card,
            'single' => ($props['mode'] ?? 'multi') === 'single',
            // open answers before any press, as one string of numbers ("|0|" = the first item). The page state keeps one
            // such string per block — the core state update merges objects deeply, a string is replaced as a whole.
            'open_init' => ($props['open_first'] ?? false) === true && $items !== [] ? '|0|' : '|',
            'card_class' => $card ? self::CARD : self::LINE,
            'q_class' => self::Q.$pad.' '.$qTone,
            'mark_class' => 'gbuilder:shrink-0 gbuilder:text-xl gbuilder:font-normal gbuilder:leading-none',
            'a_class' => self::A.$pad.' '.$aTone,
            'a_closed_class' => self::A.$pad.' '.$aTone.' gbuilder:hidden',
        ];
    }
}
