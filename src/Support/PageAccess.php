<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Store\BundleStore;

/**
 * 「이 페이지 키를 다룰 수 있는가」 — 홈은 늘, 묶음 키는 형식이 맞고 묶음이 있을 때만(2a).
 *
 * 관리자 API·artisan 이 초안·게시·이력을 다루기 전에 부른다. 형식이 틀린 키·없는 묶음은 쓰기 전에 끊는다
 * (묶음을 만들지 않고 초안·게시본이 생기지 않게 — 상한 우회 방지).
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
}
