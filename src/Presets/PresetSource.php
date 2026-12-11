<?php

namespace Plugins\G7\Builder\Presets;

/**
 * Where "apply a preset" ({@see \Plugins\G7\Builder\Support\PresetApplier}) reads its layout from: the bundled presets and
 * the preset slots.
 *
 * A slot number 1–4 gives the overwritten slot, else its bundled default; anything else must be a bundled id on the
 * allow list ({@see PresetRegistry::validId()} — the same check as the public preview).
 */
final class PresetSource
{
    public function __construct(
        private readonly PresetRegistry $presets,
        private readonly ?PresetSlots $slots = null,
    ) {}

    /**
     * @return array{id: string, page: mixed, from: string|null}|null  `from`: the page key an overwritten slot came from
     *                                                                  (its schema context), null for a bundled preset
     */
    public function find(mixed $flag): ?array
    {
        $slot = PresetSlots::number($flag);
        $row = $slot === null || $this->slots === null ? null : $this->slots->find($slot);
        $id = $row !== null ? PresetSlots::key((int) $slot) : ($slot !== null ? PresetSlots::DEFAULTS[$slot] : PresetRegistry::validId($flag));
        $page = $row !== null ? $row['page'] : ($id === null ? null : ($this->presets->get($id)['page'] ?? null));

        if ($id === null || $page === null) {
            return null;
        }

        return ['id' => $id, 'page' => $page, 'from' => $row !== null ? $row['from'] : null];
    }
}
