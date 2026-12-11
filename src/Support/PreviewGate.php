<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;

/**
 * What the public screen draws — preset preview / draft preview / published layout — pure functions.
 *
 * - With an allow-listed `preset` ({@see PresetRegistry::validId()}) **only the preset** is drawn; `draft` is ignored
 *   (so no combination ever brings draft content onto the public path).
 * - A value outside the allow list (case, spaces, arrays, path tricks, over 32 characters) is the same as no `preset`
 *   → the draft gate ({@see DraftGate}) as usual.
 * - Always open, with no setting (guests, members and bots see the same preset — a preset is a file that does not
 *   depend on the user).
 * - Slot numbers `1`–`4` pass too (exact strings only). An overwritten slot is shown only to the builder permission;
 *   everyone else (and bots) gets that slot's bundled default — decided by the caller ({@see PresetPageService}).
 */
final class PreviewGate
{
    /**
     * @param  mixed  $presetFlag  query `preset` value (string, array or none)
     * @param  mixed  $draftFlag  query `draft` value
     * @param  object|null  $user  signed-in user
     * @param  callable(object): bool  $can  builder permission check (for the draft)
     * @return array{preset: string|null, draft: bool}
     */
    public static function decide(mixed $presetFlag, mixed $draftFlag, ?object $user, callable $can): array
    {
        // a bundled id, or a slot number `1`–`4` (what the slot shows to whom: PresetPageService)
        $preset = PresetRegistry::validId($presetFlag) ?? (PresetSlots::number($presetFlag) !== null && is_string($presetFlag) ? $presetFlag : null);

        if ($preset !== null) {
            return ['preset' => $preset, 'draft' => false];
        }

        return ['preset' => null, 'draft' => DraftGate::serveDraft($draftFlag, $user, $can)];
    }

    /**
     * Takes a value from the original query string (`QUERY_STRING`) — pure.
     *
     * The framework's global middleware (TrimStrings) trims `$request->query()` values. Judged on those,
     * `?preset=landing%20` would become `landing` and "surrounding spaces are refused" would not hold (as measured) →
     * the untrimmed original is parsed by PHP rules (`preset[]=` is an array; with repeated keys the last one wins).
     */
    public static function rawQuery(mixed $queryString, string $key): mixed
    {
        if (! is_string($queryString) || $queryString === '') {
            return null;
        }

        $out = [];
        parse_str($queryString, $out);

        return $out[$key] ?? null;
    }

    /**
     * Takes a value from the original JSON body (the admin apply API — untrimmed for the same reason). null when it is
     * not an object.
     */
    public static function rawJson(mixed $body, string $key): mixed
    {
        $doc = is_string($body) && $body !== '' ? json_decode($body, true) : null;

        return is_array($doc) && ! array_is_list($doc) ? ($doc[$key] ?? null) : null;
    }
}
