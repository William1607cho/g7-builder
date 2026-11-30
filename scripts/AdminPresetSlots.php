<?php

declare(strict_types=1);

namespace G7BuilderDev;

use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;
use Plugins\G7\Builder\Support\LayoutSketch;

/**
 * Preset slots 1–4 on the admin screen:
 * - data source `presetSlots` (admin API `presets`: the four cards — name, overwritten or not, the default's name);
 * - edit view "More" menu: "Overwrite preset N with this layout" ×4 (dimmed while there are unsaved edits or no
 *   sections), each through one dialog naming the slot number and its current name;
 * - preset cards: an overwritten slot shows "Default: <name>" and "Back to default" (dialog).
 * The slot number in write addresses comes from these buttons only; the server route takes 1–4 and nothing else.
 */
trait AdminPresetSlots
{
    public const PRESETS_API = '/api/plugins/g7-builder/admin/presets';

    public const SLOT_MODAL = 'gbuilder_slot_modal';

    public const SLOT_RESET_MODAL = 'gbuilder_slot_reset_modal';

    /** The cards: server list, else the bundled defaults written into the layout */
    public const SLOT_CARDS = '(presetSlots?.data ?? _local.gbPresets ?? [])';

    /**
     * Cards for the layout state (the server list's shape, all slots at their bundled default).
     *
     * @param  list<array{id: string, name: string, description: string, thumbnail: string}>  $files
     * @return list<array<string, mixed>>
     */
    public static function defaultSlotCards(array $files): array
    {
        $byId = [];
        foreach ($files as $card) {
            $byId[$card['id']] = $card;
        }

        $out = [];
        foreach (PresetSlots::DEFAULTS as $slot => $id) {
            $card = $byId[$id] ?? ['id' => $id, 'name' => $id, 'description' => '', 'thumbnail' => ''];
            // `fallback`: shown before (or without) the server list — a slot may be overwritten there, so no apply
            $out[] = $card + ['slot' => $slot, 'modified' => false, 'from' => '', 'default_name' => $card['name'], 'updated_at' => null, 'fallback' => true,
                'sketch' => LayoutSketch::of((new PresetRegistry)->get($id)['page'] ?? null)];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function presetSlotsDataSource(): array
    {
        return [
            'id' => 'presetSlots',
            'label_key' => '$t:g7-builder.editor.data_source.presetSlots',
            'type' => 'api',
            'endpoint' => self::PRESETS_API,
            'method' => 'GET',
            'auto_fetch' => true,
            'auth_required' => true,
            'loading_strategy' => 'progressive',
            'fallback' => ['data' => self::defaultSlotCards($this->presets)],
        ];
    }

    /**
     * "More" menu items: overwrite slot 1–4 with the template being edited.
     *
     * @return list<array<string, mixed>>
     */
    private function slotMenuItems(): array
    {
        $items = [];

        foreach (array_keys(PresetSlots::DEFAULTS) as $slot) {
            $card = self::SLOT_CARDS.'['.($slot - 1).']';
            $items[] = $this->button(self::C_BTN.' gbuilder:whitespace-nowrap', self::LANG.'slot_overwrite|slot='.$slot, [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'local', 'showMore' => false]],
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderSlot' => null]],
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderSlot' => [
                        'slot' => $slot,
                        'name' => "{{{$card}?.name ?? ''}}",
                        'home' => "{{{$card}?.from === 'home'}}",
                    ]]],
                    ['handler' => 'openModal', 'target' => self::SLOT_MODAL],
                ],
            ]], [
                'data-testid' => 'gbuilder-admin-slot-overwrite-'.$slot,
                'disabled' => '{{_local.dirty === true || ('.self::S.'?.length ?? 0) === 0}}',
            ]);
        }

        return $items;
    }

    /**
     * Card lines for an overwritten slot: "Default: <name>" and "Back to default".
     *
     * @return list<array<string, mixed>>
     */
    private function slotCardLines(): array
    {
        return [
            $this->text('P', self::C_MUTED, self::LANG.'slot_default_is|name={{pc.default_name}}', '{{pc.modified === true}}'),
            // its own width in the card column (the card is a column flex box)
            $this->button(self::C_BTN_SMALL.' gbuilder:self-start', self::LANG.'slot_reset', [[
                'type' => 'click',
                'handler' => 'sequence',
                'actions' => [
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderSlot' => null]],
                    ['handler' => 'setState', 'params' => ['target' => 'global', 'gbuilderSlot' => [
                        'slot' => '{{pc.slot}}', 'name' => '{{pc.name}}', 'home' => "{{pc.from === 'home'}}", 'default_name' => '{{pc.default_name}}',
                    ]]],
                    ['handler' => 'openModal', 'target' => self::SLOT_RESET_MODAL],
                ],
            ]], ['data-testid' => 'gbuilder-admin-slot-reset-{{pc.slot}}']) + ['if' => '{{pc.modified === true}}'],
        ];
    }

    /**
     * The card title: the slot name, or "Home" for a slot overwritten from home.
     *
     * @return list<array<string, mixed>>
     */
    private function slotCardTitle(): array
    {
        return [
            $this->text('H4', self::C_H3, '{{pc.name}}', "{{(pc.name ?? '') !== ''}}"),
            $this->text('H4', self::C_H3, self::LANG.'bundles.home_label', "{{(pc.name ?? '') === ''}}"),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function slotModals(): array
    {
        $target = self::PRESETS_API."/{{_global.gbuilderSlot?.slot ?? 0}}";
        $named = static fn (string $key, string $args): array => [
            ['type' => 'basic', 'name' => 'P', 'if' => '{{_global.gbuilderSlot?.home !== true}}', 'props' => ['className' => 'gbuilder:text-sm gbuilder:font-medium gbuilder:text-gray-900 gbuilder:dark:text-gray-100'], 'text' => self::LANG."modal.{$key}|slot={{_global.gbuilderSlot?.slot ?? ''}}|name={{_global.gbuilderSlot?.name ?? ''}}{$args}"],
            ['type' => 'basic', 'name' => 'P', 'if' => '{{_global.gbuilderSlot?.home === true}}', 'props' => ['className' => 'gbuilder:text-sm gbuilder:font-medium gbuilder:text-gray-900 gbuilder:dark:text-gray-100'], 'text' => self::LANG."modal.{$key}_home|slot={{_global.gbuilderSlot?.slot ?? ''}}{$args}"],
        ];

        return [
            $this->confirmModal(self::SLOT_MODAL, 'slot', 'PUT', $target, 'slot_saved', self::C_BTN_PRIMARY, ['showMore' => false],
                ['page' => '{{'.self::KEY.'}}', 'mode' => '{{'.self::MODE.'}}'],
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-1', $named('slot_target', '')), ['presetSlots']),
            $this->confirmModal(self::SLOT_RESET_MODAL, 'slot_reset', 'DELETE', $target, 'slot_reset', self::C_BTN_DANGER, ['showMore' => false],
                null,
                $this->div('gbuilder:flex gbuilder:flex-col gbuilder:gap-1', $named('slot_reset_target', "|default={{_global.gbuilderSlot?.default_name ?? ''}}")), ['presetSlots']),
        ];
    }
}
