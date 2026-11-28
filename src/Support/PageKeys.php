<?php

namespace Plugins\G7\Builder\Support;

/**
 * 빌더가 다루는 페이지 키 허용 목록. 1b-1 은 `home` 하나다.
 */
final class PageKeys
{
    public const HOME = 'home';

    /** @var list<string> */
    public const ALLOWED = [self::HOME];

    public static function isAllowed(mixed $key): bool
    {
        return is_string($key) && in_array($key, self::ALLOWED, true);
    }
}
