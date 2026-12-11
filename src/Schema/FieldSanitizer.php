<?php

namespace Plugins\G7\Builder\Schema;

/**
 * Cleans one value by one field declaration — pure functions.
 *
 * Field declarations (blocks and section settings use the same ones):
 *
 *   ['kind' => 'text',      'max' => 200,  'default' => '']
 *   ['kind' => 'multiline', 'max' => 5000, 'default' => '']
 *   ['kind' => 'enum',      'values' => ['sm', 'md', 'lg'], 'default' => 'md']
 *   ['kind' => 'bool',      'default' => false]
 *   ['kind' => 'color',     'default' => '']          // '' or #rrggbb (stored in lower case)
 *   ['kind' => 'int',       'min' => 1, 'max' => 4, 'default' => 1]
 *   ['kind' => 'icon',      'default' => 'clock']     // a name of the icon list ({@see IconSet})
 *   ['kind' => 'boards',    'default' => ['mode' => 'all', 'ids' => []]]   // a choice of boards
 *   ['kind' => 'html',      'max' => 20000, 'default' => '']   // through the core's HTML cleaner ({@see HtmlCleaner})
 *   ['kind' => 'link',      'default' => '']          // a checked link address ({@see LinkUrl::LINK}) — '' when refused
 *   ['kind' => 'image',     'default' => '']          // an image address (site path or https, {@see LinkUrl::IMAGE})
 *   ['kind' => 'list', 'item' => [field declarations…], 'min' => 1, 'max' => 3, 'default' => [items…]]   // repeated items
 *   ['kind' => 'social_link', 'default' => '']   // https and mailto only ({@see LinkUrl::SOCIAL})
 *   ['kind' => 'upload_icon', 'default' => '']   // address of an uploaded icon, that shape only ({@see IconRef})
 *   ['kind' => 'upload_image', 'default' => '']  // reference to an uploaded image, that shape only ({@see ImageRef})
 *   ['kind' => 'youtube', 'default' => '']       // a YouTube video or playlist address ({@see YoutubeUrl}) — '' when not taken
 *   ['kind' => 'map_code', 'default' => '']      // Google Maps embed code → the address put together again ({@see MapEmbed})
 *
 * A value off the allow list or of the wrong type becomes the default. Unknown keys are dropped by {@see sanitizeAll()}.
 */
final class FieldSanitizer
{
    /** How boards are chosen: all, only the ones picked, all but the ones picked */
    public const BOARD_MODES = ['all', 'only', 'exclude'];

    /** Most board ids in one choice */
    public const MAX_BOARD_IDS = 500;

    /** Shape of a board slug mark */
    public const SLUG_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,63}$/D';

    /**
     * @param  array<string, mixed>  $field  the field declaration
     */
    public static function sanitize(array $field, mixed $value): mixed
    {
        $default = $field['default'] ?? null;

        return match ($field['kind'] ?? '') {
            'text' => PlainText::singleLine($value, (int) ($field['max'] ?? 0)),
            'multiline' => PlainText::multiLine($value, (int) ($field['max'] ?? 0)),
            'enum' => is_string($value) && in_array($value, (array) ($field['values'] ?? []), true) ? $value : $default,
            'bool' => is_bool($value) ? $value : (bool) $default,
            'color' => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/D', $value) === 1 ? strtolower($value) : $default,
            'int' => self::intInRange($value, (int) ($field['min'] ?? 0), (int) ($field['max'] ?? 0), (int) $default),
            'icon' => is_string($value) && IconSet::has($value) ? $value : $default,
            'boards' => self::boards($value, is_array($default) ? $default : ['mode' => 'all', 'ids' => []]),
            'html' => HtmlCleaner::clean($value, (int) ($field['max'] ?? HtmlCleaner::MAX_LENGTH)),
            'link' => LinkUrl::clean($value, LinkUrl::LINK),
            'image' => LinkUrl::clean($value, LinkUrl::IMAGE),
            'social_link' => LinkUrl::clean($value, LinkUrl::SOCIAL),
            'upload_icon' => IconRef::clean($value),
            'upload_image' => ImageRef::clean($value),
            'youtube' => YoutubeUrl::clean($value),
            'map_code' => MapEmbed::clean($value),
            'list' => self::items($field, $value),
            default => $default,
        };
    }

    /**
     * Repeated items: only a list is taken, items that are not objects are dropped, each item is cleaned by the item's
     * field declarations, the list is cut at the maximum and filled up to the minimum with default items.
     *
     * @param  array<string, mixed>  $field
     * @return list<array<string, mixed>>
     */
    public static function items(array $field, mixed $value): array
    {
        $itemFields = is_array($field['item'] ?? null) ? $field['item'] : [];
        $max = max(0, (int) ($field['max'] ?? 0));
        $min = min($max, max(0, (int) ($field['min'] ?? 0)));
        $out = [];

        foreach (is_array($value) && array_is_list($value) ? $value : [] as $item) {
            if (count($out) >= $max) {
                break;
            }
            if (is_array($item) && ($item === [] || ! array_is_list($item))) {
                $out[] = self::sanitizeAll($itemFields, $item);
            }
        }

        while (count($out) < $min) {
            $out[] = self::sanitizeAll($itemFields, []);
        }

        return $out;
    }

    /**
     * Places of the addresses that were given but refused by the checker (for the admin's "address not allowed" notes),
     * inside repeated items too.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @return list<string> `field` or `field[number].item field`
     */
    public static function rejectedLinks(array $fields, mixed $values): array
    {
        $values = is_array($values) && ! array_is_list($values) ? $values : [];
        $out = [];

        foreach ($fields as $name => $field) {
            $kind = $field['kind'] ?? '';
            $in = $values[$name] ?? null;

            if ($kind === 'link' || $kind === 'image' || $kind === 'social_link') {
                if (LinkUrl::rejected($in, match ($kind) { 'image' => LinkUrl::IMAGE, 'social_link' => LinkUrl::SOCIAL, default => LinkUrl::LINK })) {
                    $out[] = (string) $name;
                }
            } elseif (($kind === 'youtube' && YoutubeUrl::rejected($in)) || ($kind === 'map_code' && MapEmbed::rejected($in))) {
                $out[] = (string) $name;
            } elseif ($kind === 'list' && is_array($in) && array_is_list($in)) {
                foreach (array_slice($in, 0, max(0, (int) ($field['max'] ?? 0))) as $i => $item) {
                    foreach (self::rejectedLinks(is_array($field['item'] ?? null) ? $field['item'] : [], $item) as $sub) {
                        $out[] = "{$name}[{$i}].{$sub}";
                    }
                }
            }
        }

        return $out;
    }

    /**
     * A choice of boards: a mode of the allow list (else the default mode), and ids — positive integers, no repeats, in
     * the order given, at most {@see MAX_BOARD_IDS}.
     *
     * A slug mark (`slug`, shape {@see SLUG_PATTERN}) is kept only for "only the ones picked" with nothing picked: it lets
     * a preset or a default name a board without its id ({@see \Plugins\G7\Builder\Data\BoardScope::resolve()}). It is
     * looked up among the boards the reader may read, so it widens nobody's rights.
     *
     * @param  array{mode?: string, ids?: list<int>, slug?: string}  $default
     * @return array{mode: string, ids: list<int>, slug?: string}
     */
    public static function boards(mixed $value, array $default): array
    {
        $value = is_array($value) && ! array_is_list($value) ? $value : [];
        $defaultMode = in_array($default['mode'] ?? null, self::BOARD_MODES, true) ? $default['mode'] : 'all';
        $mode = is_string($value['mode'] ?? null) && in_array($value['mode'], self::BOARD_MODES, true) ? $value['mode'] : $defaultMode;
        $ids = [];

        foreach (is_array($value['ids'] ?? null) ? $value['ids'] : [] as $id) {
            if (is_string($id) && preg_match('/^[1-9]\d{0,9}$/D', $id) === 1) {
                $id = (int) $id;
            }

            if (is_int($id) && $id > 0 && ! in_array($id, $ids, true)) {
                $ids[] = $id;

                if (count($ids) >= self::MAX_BOARD_IDS) {
                    break;
                }
            }
        }

        $out = ['mode' => $mode, 'ids' => $ids];
        $slug = $value['slug'] ?? null;

        if (is_string($slug) && preg_match(self::SLUG_PATTERN, $slug) === 1 && $mode === 'only' && $ids === []) {
            $out['slug'] = $slug;
        }

        return $out;
    }

    /**
     * Keeps and cleans the declared fields only; other keys are dropped.
     *
     * @param  array<string, array<string, mixed>>  $fields  field name => field declaration
     * @param  mixed  $values  the input (not an object: every field gets its default)
     * @return array<string, mixed>
     */
    public static function sanitizeAll(array $fields, mixed $values): array
    {
        $values = is_array($values) && ! array_is_list($values) ? $values : [];
        $out = [];

        foreach ($fields as $name => $field) {
            // optional fields are not added when missing (stored blocks without them keep their exact form)
            if (($field['optional'] ?? false) === true && ! array_key_exists($name, $values)) {
                continue;
            }
            $out[$name] = array_key_exists($name, $values)
                ? self::sanitize($field, $values[$name])
                : ($field['default'] ?? null);
        }

        return $out;
    }

    private static function intInRange(mixed $value, int $min, int $max, int $default): int
    {
        if (is_string($value) && preg_match('/^-?\d+$/D', $value) === 1) {
            $value = (int) $value;
        }

        if (! is_int($value) || $value < $min || $value > $max) {
            return $default;
        }

        return $value;
    }
}
