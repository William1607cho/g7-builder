<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * A block whose data is filled per request (the five board lists and HTML).
 *
 * Shared fields: a title (plain text, 60 characters; empty: the type's own title) and an icon (from the list); the rest
 * per type. `view()` gives only what is drawn (title, icon, box class) and the data input `_data` (sanitized field
 * values). The posts or the HTML are filled in per request by {@see \Plugins\G7\Builder\View\BlockDataService}, which
 * then removes `_data` (the cached skeleton does not depend on the reader, so it holds no posts).
 *
 * The fixed classes of the block nodes are in the overlay (`resources/extensions/home.json`): each type has one look, so
 * the server has nothing to send for them.
 */
abstract class DataBlock implements BlockType
{
    /** The shared card box — the grid blocks' card, allowed to shrink inside its column */
    public const CARD = 'gbuilder:min-w-0 '.ColumnGrid::CARD;

    public const TITLE_MAX = 60;

    /** Default icon (one of the icon list) */
    abstract protected function defaultIcon(): string;

    /**
     * The class that gets the data per request (a {@see \Plugins\G7\Builder\Data\Blocks\BlockData}) — one per block type.
     *
     * @return class-string
     */
    abstract public function dataClass(): string;

    /**
     * The type's own fields (placed after the shared ones).
     *
     * @return array<string, array<string, mixed>>
     */
    abstract protected function ownFields(): array;

    public function fields(): array
    {
        return [
            'title' => ['kind' => 'text', 'max' => self::TITLE_MAX, 'default' => ''],
            'icon' => ['kind' => 'icon', 'default' => $this->defaultIcon()],
        ] + $this->ownFields();
    }

    public function view(array $props, ?string $tone = null): array
    {
        $data = [];

        foreach (array_keys($this->ownFields()) as $name) {
            $data[$name] = $props[$name] ?? null;
        }

        return [
            'title' => (string) ($props['title'] ?? ''),
            'icon' => is_string($props['icon'] ?? null) && $props['icon'] !== '' ? $props['icon'] : $this->defaultIcon(),
            'wrap_class' => $this->wrapClass(),
            // overlay conditions: draw the card head (title, icon); use the shared "nothing yet" line when `items` is empty
            'card' => $this->card(),
            'list' => $this->sharedEmpty(),
            '_data' => $data,
        ];
    }

    protected function wrapClass(): string
    {
        return self::CARD;
    }

    /** Does the block draw the card head (title line)? The ticker has its title inside its band */
    protected function card(): bool
    {
        return true;
    }

    /** Does the block use the shared empty line for its one `items` list? Not popular posts (one per period) nor HTML */
    protected function sharedEmpty(): bool
    {
        return false;
    }
}
