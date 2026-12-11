<?php

namespace Plugins\G7\Builder\Data;

use App\Contracts\Repositories\PluginRepositoryInterface;
use Plugins\G7\Builder\Support\SafeLog;
use Throwable;

/**
 * Link to other extensions' public contracts — only an active check and static contract method calls.
 * Taken from the g7-home-widgets v0.5.0 image-delivery and webzine-addon links (the same check and call style of those
 * two classes, copied into one).
 *
 * Available = the core says the plugin is active (`findActiveByIdentifier`) **and** the contract class exists with
 * `VERSION >= 1`. Both are checked because an inactive extension's autoload may still show its classes. The result is
 * kept in this object only (per request). No internal class or table of another extension is read.
 *
 * - image-delivery: `Plugins\G7\Image\Delivery\PublicApi\ThumbnailVariants::lookup(urls)`
 * - webzine-addon: `Plugins\G7\Webzine\Addon\PublicApi\WebzineCards::cards(items)`
 */
final class ExtensionContract
{
    public const IMAGE_DELIVERY = 'g7-image-delivery';

    public const IMAGE_CONTRACT = 'Plugins\\G7\\Image\\Delivery\\PublicApi\\ThumbnailVariants';

    public const WEBZINE = 'g7-webzine-addon';

    public const WEBZINE_CONTRACT = 'Plugins\\G7\\Webzine\\Addon\\PublicApi\\WebzineCards';

    /** @var array<string, bool> */
    private array $available = [];

    public function __construct(private readonly PluginRepositoryInterface $plugins) {}

    public function webzineAvailable(): bool
    {
        return $this->available(self::WEBZINE, self::WEBZINE_CONTRACT);
    }

    /**
     * Address => variant lookup result (the contract output as it is). Empty when unavailable or on failure.
     *
     * @param  array<int, string>  $urls
     * @return array<string, mixed>
     */
    public function lookupThumbnails(array $urls): array
    {
        if ($urls === [] || ! $this->available(self::IMAGE_DELIVERY, self::IMAGE_CONTRACT)) {
            return [];
        }

        return $this->callStatic(self::IMAGE_CONTRACT, 'lookup', $urls);
    }

    /**
     * Webzine card values (id => summary, thumbnail, fallback_image). Empty when unavailable or on failure.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function webzineCards(array $items): array
    {
        if ($items === [] || ! $this->webzineAvailable()) {
            return [];
        }

        return $this->callStatic(self::WEBZINE_CONTRACT, 'cards', $items);
    }

    /**
     * @param  array<array-key, mixed>  $arg
     * @return array<array-key, mixed>
     */
    private function callStatic(string $class, string $method, array $arg): array
    {
        try {
            $out = $class::$method($arg);
        } catch (Throwable $e) {
            SafeLog::error('extension contract failed', $e);

            return [];
        }

        return is_array($out) ? $out : [];
    }

    private function available(string $identifier, string $contract): bool
    {
        if (isset($this->available[$identifier])) {
            return $this->available[$identifier];
        }

        try {
            $active = $this->plugins->findActiveByIdentifier($identifier) !== null;
        } catch (Throwable) {
            $active = false;
        }

        return $this->available[$identifier] = $active
            && class_exists($contract)
            && defined($contract.'::VERSION')
            && constant($contract.'::VERSION') >= 1;
    }
}
