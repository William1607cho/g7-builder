<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Schema\RefWalk;
use Plugins\G7\Builder\Store\RefUsage;

/**
 * Names of leftover uploaded files — pure functions used by {@see UploadOrphans}. The kinds:
 *
 * 1. `no_base`  — copies of an image whose 1280 copy (the base name every reference points at) is gone (a delete that
 *                 failed half-way); the list and the admin screen cannot show or delete them.
 * 2. `old_name` — images named by an older rule (the size of the original, wider than any stored copy can be — e.g.
 *                 `…-5200x3000.webp`); the current code does not read them as images.
 * 3. `old_index` — index entries of the older shape (not ending in `.ref`); the current code neither reads nor deletes
 *                 them. Only their number is shown (an entry name starts with a content hash).
 * 4. `unused`   — images and icons that no layout names (published, draft, preset slot or history) — **reported only**:
 *                 they are whole and the admin screen's "Uploaded files" deletes them.
 */
final class OrphanNames
{
    public const NO_BASE = 'no_base';

    public const OLD_NAME = 'old_name';

    public const OLD_INDEX = 'old_index';

    /** A plain file name: letters, digits, dot, hyphen, underscore; not starting with a dot; no separator */
    public const SAFE_NAME = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,250}$/D';

    /** The shape images were ever named with (any size): random hex, size, copy, type */
    public const ANY_IMAGE = '/^([a-f0-9]{32})-([0-9]{1,6})x([0-9]{1,6})(?:-(x|s[1-9]))?\.(webp|jpg|png)$/D';

    public const INDEX_END = '.ref';

    /**
     * Whether a file name may be deleted as a member of its kind: a plain name, of the kind's shape and (for an image
     * group) a copy of that group's base.
     */
    public static function deletable(string $name, string $kind, string $base = ''): bool
    {
        if (preg_match(self::SAFE_NAME, $name) !== 1 || str_contains($name, '..')) {
            return false;
        }
        if ($kind === self::OLD_INDEX) {
            return ! str_ends_with($name, self::INDEX_END);
        }
        if (preg_match(self::ANY_IMAGE, $name, $m) !== 1) {
            return false;
        }
        $stem = $m[1].'-'.$m[2].'x'.$m[3].'.'.$m[5];
        if ($kind === self::NO_BASE) {
            $p = ImageRef::parse($name);

            return $p !== null && $p['base'] === $base && $name !== $base;
        }

        return $kind === self::OLD_NAME && $stem === $base && ImageRef::parse($name) === null;
    }

    /**
     * Base names of old-rule images named anywhere in a layout (`/api/plugins/g7-builder/images/<old base name>`).
     *
     * @return list<string>
     */
    public static function collectOld(mixed $config): array
    {
        return RefWalk::collect($config, static function (string $s): string {
            if (! str_starts_with($s, ImageRef::PREFIX)) {
                return '';
            }
            $name = substr($s, strlen(ImageRef::PREFIX));

            return preg_match(self::ANY_IMAGE, $name, $m) === 1 && ($m[4] ?? '') === '' && ImageRef::parse($name) === null ? $name : '';
        });
    }

    /**
     * Groups as report rows: base, sorted files and how layouts use the base.
     *
     * @param  array<array-key, list<string>>  $byBase
     * @param  array<string, string>  $use
     * @return list<array{base: string, files: list<string>, usage: string}>
     */
    public static function shape(array $byBase, array $use): array
    {
        $out = [];
        foreach ($byBase as $base => $files) {
            sort($files);
            $out[] = ['base' => (string) $base, 'files' => $files, 'usage' => $use[(string) $base] ?? RefUsage::UNUSED];
        }

        return $out;
    }
}
