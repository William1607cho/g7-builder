<?php

namespace Plugins\G7\Builder\Support;

use App\Enums\PermissionType;

/**
 * The builder permission — the identifier must match the declaration in `plugin.php` `getPermissions()` (category
 * `pages`, action `manage`). One permission for editing, publishing and the draft preview; by default only the admin role
 * has it (the core's way of declaring plugin permissions).
 */
final class BuilderPermission
{
    public const MANAGE = 'g7-builder.pages.manage';

    /** Does this user hold it, as an administrator permission? Nobody signed in (null) does not. */
    public static function heldBy(mixed $user): bool
    {
        return is_object($user) && method_exists($user, 'hasPermission')
            && $user->hasPermission(self::MANAGE, PermissionType::Admin) === true;
    }
}
