<?php

namespace Plugins\G7\Builder\View;

use Illuminate\Support\Facades\Cache;

/**
 * Screen data cache — page key + published revision.
 *
 * - pointer `gbuilder:page:<page>[:i<generation>]:current` → the published revision now (0 when there is none)
 * - data `gbuilder:page:<page>[:i<generation>]:w8:rev:<revision>` → that revision's screen data (`w8` = shape marker)
 * - epoch `gbuilder:page:<page>[:i<generation>]:epoch` → how many times the pointer was forgotten
 *
 * Publishing and deleting forget the pointer ({@see forget()}). Revisions only grow, so the data key of an older
 * revision is never read again and expires with its TTL. Only published screen data is kept (nothing user-bound).
 *
 * Install generation (the same way as the block data cache's generation `gbuilder:data:gen`): a counter
 * {@see GENERATION_KEY} the plugin moves on when it is installed and when an uninstall deletes its data (plugin.php).
 * At generation 0 — a site that has not been installed by a version with this counter — the keys have no such part, as
 * in 0.11.0; from generation 1 on they carry `:i<generation>`, so a reinstall never reads pointers or data the previous
 * install left in the cache.
 */
final class PageCache
{
    public const TTL_SECONDS = 86400;

    /** Install generation counter (forever key; written by plugin.php — keep the string the same there) */
    public const GENERATION_KEY = 'gbuilder:page:gen';

    /**
     * Screen data shape marker in the data key — bump it when the same layout draws differently.
     * 0.9.0 to 0.11.0: w5. 1.0.0: w8 (first picture rule, `sizes` by section width, slide and social icon sizes, caption
     * colours on a section background).
     */
    public const VIEW_SCHEME = 'w8';

    /** Public preset preview: a short cache — the key holds the preset file's content hash */
    public const PRESET_TTL_SECONDS = 300;

    private ?int $generation = null;

    /**
     * @return int|null the pointer (null when there is none)
     */
    public function pointer(string $pageKey): ?int
    {
        $value = Cache::get($this->pointerKey($pageKey));

        return is_int($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function data(string $pageKey, int $revision): ?array
    {
        $value = Cache::get($this->dataKey($pageKey, $revision));

        return is_array($value) ? $value : null;
    }

    public function forget(string $pageKey): void
    {
        // the epoch first: a reader that read the database before this change and puts its (older) pointer in after the
        // pointer is gone then sees that the epoch has moved on ({@see putIfCurrent()})
        Cache::forever($this->epochKey($pageKey), $this->epoch($pageKey) + 1);
        Cache::forget($this->pointerKey($pageKey));
    }

    /**
     * How many times the pointer of a page has been forgotten. A reader that missed the pointer reads this before
     * it reads the database and passes it to {@see putIfCurrent()}.
     */
    public function epoch(string $pageKey): int
    {
        $value = Cache::get($this->epochKey($pageKey), 0);

        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : 0;
    }

    /**
     * Keeps screen data and the pointer to it, when nothing forgot the pointer since `$epoch` was read: a publish that
     * committed while this reader was reading the old row then keeps its new pointer (the reader still answers with what
     * it read, once). The epoch is looked at again after writing: a change in between takes back what was written. (The
     * data too — a template deleted and made again counts its revisions from 1 again.)
     *
     * @param  array<string, mixed>  $view
     */
    public function putIfCurrent(string $pageKey, int $epoch, int $revision, array $view): void
    {
        if ($this->epoch($pageKey) !== $epoch) {
            return;
        }
        if ($revision > 0) {
            Cache::put($this->dataKey($pageKey, $revision), $view, self::TTL_SECONDS);
        }
        Cache::put($this->pointerKey($pageKey), $revision, self::TTL_SECONDS);

        if ($this->epoch($pageKey) !== $epoch) {
            Cache::forget($this->pointerKey($pageKey));
            Cache::forget($this->dataKey($pageKey, $revision));
        }
    }

    /**
     * Screen data of a bundled preset drawn for the public preview, or null.
     *
     * @return array<string, mixed>|null
     */
    public function preset(string $tag): ?array
    {
        $value = Cache::get($this->presetKey($tag));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $view
     */
    public function putPreset(string $tag, array $view): void
    {
        Cache::put($this->presetKey($tag), $view, self::PRESET_TTL_SECONDS);
    }

    /** `<id>@<content hash>` of {@see \Plugins\G7\Builder\Presets\PresetRegistry::cacheTag()}, under the shape marker */
    public function presetKey(string $tag): string
    {
        return 'gbuilder:preset:'.self::VIEW_SCHEME.':'.$tag;
    }

    public function pointerKey(string $pageKey): string
    {
        return $this->prefix($pageKey).':current';
    }

    public function dataKey(string $pageKey, int $revision): string
    {
        // the shape marker — screen data cached by an older version under the same revision is not reused
        return $this->prefix($pageKey).':'.self::VIEW_SCHEME.':rev:'.$revision;
    }

    public function epochKey(string $pageKey): string
    {
        return $this->prefix($pageKey).':epoch';
    }

    /** The install generation (read once per instance, like the block data cache) */
    public function generation(): int
    {
        if ($this->generation === null) {
            $value = Cache::get(self::GENERATION_KEY, 0);
            $this->generation = is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : 0;
        }

        return $this->generation;
    }

    private function prefix(string $pageKey): string
    {
        $generation = $this->generation();

        return 'gbuilder:page:'.$pageKey.($generation > 0 ? ':i'.$generation : '');
    }
}
