<?php

namespace Plugins\G7\Builder\Support;

/**
 * Who gets the draft preview (`?draft=1`) — pure functions.
 *
 * - The draft is asked for only when `draft` is `1` (text or number) or true.
 * - A guest (no user) always gets the published layout, without asking about a permission; so does a bot, which is a
 *   guest. (Asking would be wrong while the permission row does not exist yet: for a guest "no mapping" means allowed.)
 * - A signed-in user gets the draft only when the given check (does this user hold the builder permission?) says true,
 *   else the published layout (never a 403).
 */
final class DraftGate
{
    public static function requested(mixed $flag): bool
    {
        return $flag === '1' || $flag === 1 || $flag === true;
    }

    /**
     * @param  mixed  $flag  the `draft` query value
     * @param  object|null  $user  the signed-in user (null: a guest)
     * @param  callable(object): bool  $can  does the user hold the builder permission?
     * @return bool give the draft?
     */
    public static function serveDraft(mixed $flag, ?object $user, callable $can): bool
    {
        if (! self::requested($flag) || $user === null) {
            return false;
        }

        return $can($user) === true;
    }
}
