<?php

/*
 * `plugin.php`(코어 AbstractPlugin 을 잇는 진입 클래스)를 앱 부팅 없이 읽기 위한 최소 대역.
 * 메뉴 동기화는 아무것도 하지 않고 부른 차례만 남긴다 — 시험은 봇 캐시 비우기 시점만 본다.
 */

namespace App\Enums {
    if (! enum_exists(ExtensionOwnerType::class, false)) {
        enum ExtensionOwnerType: string
        {
            case Plugin = 'plugin';
            case Module = 'module';
        }
    }
}

namespace App\Extension {
    if (! class_exists(AbstractPlugin::class, false)) {
        abstract class AbstractPlugin
        {
            public function getIdentifier(): string
            {
                return 'g7-builder';
            }

            public function uninstallData(mixed ...$rest): void {}
        }
    }
}

namespace App\Extension\Helpers {
    if (! class_exists(ExtensionMenuSyncHelper::class, false)) {
        final class ExtensionMenuSyncHelper
        {
            /** @var list<string> */
            public static array $calls = [];

            public function syncMenuRecursive(mixed ...$args): void
            {
                self::$calls[] = 'sync';
            }

            public function cleanupStaleMenus(mixed ...$args): void
            {
                self::$calls[] = 'cleanup';
            }
        }
    }
}
