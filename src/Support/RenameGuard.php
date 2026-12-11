<?php

namespace Plugins\G7\Builder\Support;

/**
 * Does a request try to change a template's name (its key)? — a pure function.
 *
 * A name cannot be changed once the template is made: older versions of a page body hold its code. The admin API has no
 * way in for it, and a save or display name request whose body holds **another** key or name than the address (`page`,
 * `page_key`, `key`, `name`) is refused. The same value there is fine; one that is not text is refused.
 */
final class RenameGuard
{
    /** @var list<string> fields that hold a key */
    public const KEY_FIELDS = ['page', 'page_key', 'key'];

    /** The field that holds a name */
    public const NAME_FIELD = 'name';

    /**
     * @param  array<mixed>  $body  the request's input
     */
    public static function attempted(array $body, string $pageKey): bool
    {
        foreach (self::KEY_FIELDS as $field) {
            if (array_key_exists($field, $body) && $body[$field] !== $pageKey) {
                return true;
            }
        }

        if (array_key_exists(self::NAME_FIELD, $body)) {
            $name = PageKeys::name($pageKey);

            return $name === null || $body[self::NAME_FIELD] !== $name;
        }

        return false;
    }
}
