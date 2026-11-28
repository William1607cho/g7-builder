<?php

namespace Plugins\G7\Builder\Data;

use App\Contracts\Repositories\PluginRepositoryInterface;
use Plugins\G7\Builder\Support\SafeLog;
use Throwable;

/**
 * 다른 확장의 공개 계약 연결부 — 활성 판정과 정적 계약 메서드 호출만 한다.
 * 원본: g7-home-widgets v0.5.0 src/Home/ImageDelivery.php · WebzineAddon.php(두 파일의 같은 판정·호출 방식을 한 클래스로 복사).
 *
 * 유무 판정 = 코어 플러그인 활성 여부(`findActiveByIdentifier`) **그리고** 계약 클래스 존재·판본(`VERSION >= 1`).
 * 비활성 확장도 오토로드가 남아 클래스가 보일 수 있어 둘 다 본다. 판정은 이 객체 안에만 기억한다(요청 단위).
 * 다른 확장의 내부 클래스·표는 읽지 않는다.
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
     * 주소 => 변환본 조회 결과(계약 출력 그대로). 없거나 실패하면 빈 배열.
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
     * 웹진 카드 값(id => summary·thumbnail·fallback_image). 없거나 실패하면 빈 배열.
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
