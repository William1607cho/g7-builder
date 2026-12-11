<?php

namespace Plugins\G7\Builder\Support;

use App\Contracts\Extension\StorageInterface;
use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Store\IconUsage;
use Plugins\G7\Builder\Store\RefUsage;

/**
 * Leftover uploaded files in the plugin's own storage area — found by {@see scan()} (reads only), and the first three
 * kinds ({@see OrphanNames}) taken away by {@see apply()}; kind 4 (unused whole images and icons) is a report only.
 *
 * Every name comes from the storage listing of the plugin's own categories (`images`, `image-index`, `icons`), must be a
 * plain file name ({@see OrphanNames::SAFE_NAME} — no separator, no leading dot) and is deleted through the same storage, so
 * nothing outside the plugin's storage area is ever touched. As with the admin delete
 * ({@see ImageUploadFlow::delete()}), one group at a time: its usage is decided again and it is deleted right after. A
 * group named by a layout (at the scan or now), whose state changed since the scan, or — kind 1 — with a file changed
 * in the last {@see RECENT_SECONDS} seconds (an upload writes the 1280 copy last) is left alone.
 */
final class UploadOrphans
{
    public const NO_BASE = OrphanNames::NO_BASE;

    public const OLD_NAME = OrphanNames::OLD_NAME;

    public const OLD_INDEX = OrphanNames::OLD_INDEX;

    /** A kind 1 group with a file changed this recently is left alone: an upload writes the 1280 copy last */
    public const RECENT_SECONDS = 600;

    /** @var (\Closure(list<string>, callable): array<string, string>)|null */
    private ?\Closure $refs;

    /** @var (\Closure(list<string>): array<string, string>)|null */
    private ?\Closure $icons;

    /** @var (\Closure(string, string): ?int)|null */
    private ?\Closure $modified;

    /**
     * @param  (\Closure(list<string>, callable): array<string, string>)|null  $refs  image usage (default {@see RefUsage::of()})
     * @param  (\Closure(list<string>): array<string, string>)|null  $icons  icon usage (default {@see IconUsage::of()})
     * @param  (\Closure(string, string): ?int)|null  $modified  last change time of a stored file (default: the file in the storage folder)
     */
    public function __construct(private readonly StorageInterface $storage, ?\Closure $refs = null, ?\Closure $icons = null, ?\Closure $modified = null)
    {
        $this->refs = $refs;
        $this->icons = $icons;
        $this->modified = $modified;
    }

    /**
     * Reads the storage and the layouts; writes nothing.
     *
     * @return array{no_base: list<array{base: string, files: list<string>, usage: string}>,
     *               old_name: list<array{base: string, files: list<string>, usage: string}>,
     *               old_index: list<string>, unused_images: list<string>, unused_icons: list<string>, unknown: int}
     */
    public function scan(): array
    {
        $groups = [];
        $old = [];
        $unknown = 0;
        foreach ($this->names(ImageStore::CATEGORY) as $name) {
            $p = ImageRef::parse($name);
            if ($p !== null) {
                $groups[$p['base']][] = $name;
            } elseif (preg_match(OrphanNames::ANY_IMAGE, $name, $m) === 1) {
                $old[$m[1].'-'.$m[2].'x'.$m[3].'.'.$m[5]][] = $name;
            } else {
                $unknown++;
            }
        }
        ksort($groups);
        ksort($old);

        $whole = [];
        $noBase = [];
        foreach ($groups as $base => $files) {
            if (in_array($base, $files, true)) {
                $whole[] = (string) $base;
            } else {
                sort($files);
                $noBase[(string) $base] = $files;
            }
        }

        $icons = array_values(array_filter($this->names(IconStore::CATEGORY), static fn (string $n): bool => preg_match(IconRef::NAME_PATTERN, $n) === 1));
        sort($icons);

        // the layouts are read once for all three searches
        $layouts = $this->refs === null ? app(RefUsage::class)->layouts() : null;
        $imageUse = $this->imageUsage([...$whole, ...array_keys($noBase)], ImageRef::collect(...), $layouts);
        $oldUse = $this->imageUsage(array_map('strval', array_keys($old)), OrphanNames::collectOld(...), $layouts);
        $iconUse = $this->iconUsage($icons, $layouts);

        return [
            self::NO_BASE => OrphanNames::shape($noBase, $imageUse),
            self::OLD_NAME => OrphanNames::shape($old, $oldUse),
            self::OLD_INDEX => $this->oldIndex(),
            'unused_images' => array_values(array_filter($whole, static fn (string $b): bool => ($imageUse[$b] ?? RefUsage::UNUSED) === RefUsage::UNUSED)),
            'unused_icons' => array_values(array_filter($icons, static fn (string $n): bool => ($iconUse[$n] ?? IconUsage::UNUSED) === IconUsage::UNUSED)),
            'unknown' => $unknown,
        ];
    }

    /**
     * Index entries of the older shape (not ending in `.ref`), sorted.
     *
     * @return list<string>
     */
    private function oldIndex(): array
    {
        $index = [];
        foreach ($this->names(ImageStore::INDEX) as $name) {
            if (! str_ends_with($name, OrphanNames::INDEX_END)) {
                $index[] = $name;
            }
        }
        sort($index);

        return $index;
    }

    /**
     * Takes away the groups of kinds 1–3 from a scan. A group named by a layout (current or history) is skipped; each
     * group is checked again right before it is deleted (kind 1: its 1280 copy still absent; kind 2: still not a current
     * name; kind 3: still not of the `.ref` shape). Kind 4 is never deleted here.
     *
     * @param  array<string, mixed>  $scan  the result of {@see scan()}
     * @return array{deleted: int, failed: int, skipped: int}  files deleted, files that could not be, groups left alone
     */
    public function apply(array $scan): array
    {
        $done = ['deleted' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ([self::NO_BASE, self::OLD_NAME] as $kind) {
            foreach ($scan[$kind] ?? [] as $group) {
                $base = (string) ($group['base'] ?? '');
                $files = array_map('strval', $group['files'] ?? []);
                $still = $kind === self::NO_BASE
                    ? ImageRef::parse($base) !== null && ! $this->storage->exists(ImageStore::CATEGORY, $base) && ! $this->recent($files)
                    : ImageRef::parse($base) === null;
                // usage is decided again for this group right before it is deleted (as the admin delete does)
                if (($group['usage'] ?? '') !== RefUsage::UNUSED || ! $still || $this->usedNow($kind, $base)) {
                    $done['skipped']++;

                    continue;
                }
                foreach ($files as $file) {
                    $this->deleteOne(ImageStore::CATEGORY, (string) $file, $kind, $base, $done);
                }
            }
        }

        foreach ($scan[self::OLD_INDEX] ?? [] as $entry) {
            $this->deleteOne(ImageStore::INDEX, (string) $entry, self::OLD_INDEX, '', $done);
        }

        return $done;
    }

    /** Whether a layout names this group now (current, draft, slot or history) */
    private function usedNow(string $kind, string $base): bool
    {
        $collect = $kind === self::NO_BASE ? ImageRef::collect(...) : OrphanNames::collectOld(...);

        return ($this->imageUsage([$base], $collect)[$base] ?? RefUsage::UNUSED) !== RefUsage::UNUSED;
    }

    /**
     * Whether any file of the group changed within {@see RECENT_SECONDS} (an unknown time counts as recent).
     *
     * @param  list<string>  $files
     */
    private function recent(array $files): bool
    {
        foreach ($files as $file) {
            $at = $this->modified !== null ? ($this->modified)(ImageStore::CATEGORY, $file) : $this->changedAt(ImageStore::CATEGORY, $file);
            if ($at === null || time() - $at < self::RECENT_SECONDS) {
                return true;
            }
        }

        return false;
    }

    /** Last change time of a file in the plugin's storage folder, or null */
    private function changedAt(string $category, string $name): ?int
    {
        try {
            $at = @filemtime(rtrim($this->storage->getBasePath($category), '/').'/'.$name);
        } catch (\Throwable) {
            return null;
        }

        return $at === false ? null : $at;
    }

    /**
     * @param  array{deleted: int, failed: int, skipped: int}  $done
     */
    private function deleteOne(string $category, string $name, string $kind, string $base, array &$done): void
    {
        if (! OrphanNames::deletable($name, $kind, $base)) {
            $done['skipped']++;

            return;
        }
        try {
            $ok = $this->storage->delete($category, $name);
        } catch (\Throwable) {
            $ok = false;
        }
        // deleted only when the file is really gone, whatever the storage answered
        if ($ok && ! $this->storage->exists($category, $name)) {
            $done['deleted']++;
        } else {
            $done['failed']++;
        }
    }

    /**
     * Plain file names of one of the plugin's storage categories (anything else in the listing is left out).
     *
     * @return list<string>
     */
    private function names(string $category): array
    {
        $out = [];
        foreach ($this->storage->files($category) as $path) {
            $name = basename((string) $path);
            if (preg_match(OrphanNames::SAFE_NAME, $name) === 1) {
                $out[] = $name;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $names
     * @param  array{current: list<mixed>, history: list<mixed>}|null  $layouts  null: read again now
     * @return array<string, string>
     */
    private function imageUsage(array $names, callable $collect, ?array $layouts = null): array
    {
        if ($names === []) {
            return [];
        }

        return $this->refs !== null ? ($this->refs)($names, $collect) : app(RefUsage::class)->of($names, $collect, $layouts);
    }

    /**
     * @param  list<string>  $names
     * @param  array{current: list<mixed>, history: list<mixed>}|null  $layouts
     * @return array<string, string>
     */
    private function iconUsage(array $names, ?array $layouts): array
    {
        if ($names === []) {
            return [];
        }

        return $this->icons !== null ? ($this->icons)($names) : app(IconUsage::class)->of($names, $layouts);
    }
}
