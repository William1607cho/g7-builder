<?php

namespace Plugins\G7\Builder\Schema\Blocks;

/**
 * The declaration of one block type — a class of its own, registered with one line in
 * {@see \Plugins\G7\Builder\Schema\BlockRegistry::defaults()}.
 *
 * - `fields()`: the input fields, their defaults and checks (the form {@see \Plugins\G7\Builder\Schema\FieldSanitizer}
 *   reads). The admin form generator reads them too.
 * - `view()`: sanitized props → screen data. The class strings are decided here; layout expressions only draw them.
 */
interface BlockType
{
    /** The name of the type (`type` in a layout) */
    public function type(): string;

    /**
     * @return array<string, array<string, mixed>> field name => field declaration
     */
    public function fields(): array;

    /**
     * @param  array<string, mixed>  $props  sanitized props
     * @param  string|null  $tone  letter tone on the section's background ({@see \Plugins\G7\Builder\Schema\Contrast}); null without one
     * @return array<string, mixed> screen data (what the block's nodes read)
     */
    public function view(array $props, ?string $tone = null): array;
}
