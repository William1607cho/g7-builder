<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Store\BundleStore;

/**
 * May this page key be worked on? Home always; a template key when it is well formed and the template exists.
 *
 * The admin API and artisan ask before they touch a draft, a published layout or the history, so nothing is ever written
 * for a template that was not made (which would also pass the limit on templates by).
 */
final class PageAccess
{
    public function __construct(private readonly BundleStore $bundles) {}

    public function known(mixed $key): bool
    {
        if (PageKeys::isHome($key)) {
            return true;
        }

        return PageKeys::isEmbed($key) && $this->bundles->exists($key);
    }

    /**
     * {@see known()} for several keys at once — one lookup for all template keys.
     *
     * @param  list<string>  $keys
     * @return array<string, bool>  key => known
     */
    public function knownAmong(array $keys): array
    {
        $found = array_flip($this->bundles->existingAmong($keys));
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = PageKeys::isHome($key) || isset($found[$key]);
        }

        return $out;
    }
}
