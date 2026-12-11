<?php

namespace Plugins\G7\Builder\Support;

/**
 * Page keys the builder handles — checked in this one class (store, read, admin API, public API and artisan alike).
 *
 * - `home`: the home page layout.
 * - `embed-<name>`: a template to put into a general page body. `<name>` is 1–32 lower-case letters and digits joined by
 *   single hyphens (no hyphen at either end, no double hyphen). Capitals, blanks and encoded characters are refused,
 *   not changed.
 *
 * The whole key is used as it is in the table column (`page_key`, 40), cache keys and addresses (`embed-` 6 + name 32 = 38).
 */
final class PageKeys
{
    public const HOME = 'home';

    public const EMBED_PREFIX = 'embed-';

    public const NAME_MAX = 32;

    /**
     * Route constraint of a template key — the shape only (capitals, another prefix and 33 characters or more do not
     * match the route: 404). The hyphen rule is {@see isValid()}.
     */
    public const EMBED_ROUTE_PATTERN = 'embed-[a-z0-9-]{1,32}';

    /** Route constraint of a page key: home or a template key */
    public const ROUTE_PATTERN = 'home|'.self::EMBED_ROUTE_PATTERN;

    /** The word of a template code in a page body: `[<word>:<name>]` — the main spelling */
    public const CODE_WORD = '빌더페이지내용';

    /** Both spellings of the word, as a regular expression part */
    public const CODE_WORDS = '(?:'.self::CODE_WORD.'|g7-builder)';

    private const NAME_RULE = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    public static function isHome(mixed $key): bool
    {
        return $key === self::HOME;
    }

    /** Home or a template key of the right shape (whether the template exists is not looked at — {@see PageAccess}) */
    public static function isValid(mixed $key): bool
    {
        return self::isHome($key) || self::isEmbed($key);
    }

    public static function isEmbed(mixed $key): bool
    {
        return is_string($key)
            && str_starts_with($key, self::EMBED_PREFIX)
            && self::isValidName(substr($key, strlen(self::EMBED_PREFIX)));
    }

    public static function isValidName(mixed $name): bool
    {
        return is_string($name)
            && $name !== ''
            && strlen($name) <= self::NAME_MAX
            && preg_match(self::NAME_RULE, $name) === 1;
    }

    /** Name → key (null when the name is not of the right shape) */
    public static function embedKey(mixed $name): ?string
    {
        return self::isValidName($name) ? self::EMBED_PREFIX.$name : null;
    }

    /** Key → name (null when it is not a template key) */
    public static function name(mixed $key): ?string
    {
        return self::isEmbed($key) ? substr($key, strlen(self::EMBED_PREFIX)) : null;
    }

    /** The code put into a body (the main spelling) — null when it is not a template key */
    public static function code(mixed $key): ?string
    {
        $name = self::name($key);

        return $name === null ? null : '['.self::CODE_WORD.':'.$name.']';
    }
}
