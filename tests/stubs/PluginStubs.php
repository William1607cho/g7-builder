<?php

/*
 * The smallest stand-ins for reading `plugin.php` (the entry class, which extends the core's AbstractPlugin) without
 * booting the app. The menu sync does nothing but keep the order of its calls: the tests look at when the bot cache is
 * cleared.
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

            /** What the core's own install() gives back (a test may change it) */
            public static bool $installs = true;

            public function install(): bool
            {
                return self::$installs;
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
