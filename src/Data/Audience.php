<?php

namespace Plugins\G7\Builder\Data;

/**
 * "As whom" block data is filled — an explicit context value.
 *
 * - `caller()`: as the person asking (the public API of the visitor screen). Readable boards, secret posts and caching
 *   are decided by the core for the current signed-in user.
 * - `guest()`: as a guest (the bot page, `core.seo.filter_context`). Only what a guest may see is used, even when the
 *   request carries a session or token: the core SEO render runs whatever the sign-in state and stores its result in a
 *   shared cache under a key that does not depend on the user (site address|URL|locale).
 *
 * The request's sign-in state (`Auth`) is never changed — this value is passed on and the sources
 * ({@see BoardSource}, {@see GallerySource}) decide by it.
 */
final class Audience
{
    private const CALLER = 'caller';

    private const GUEST = 'guest';

    private function __construct(private readonly string $kind) {}

    public static function caller(): self
    {
        return new self(self::CALLER);
    }

    public static function guest(): self
    {
        return new self(self::GUEST);
    }

    public function isGuest(): bool
    {
        return $this->kind === self::GUEST;
    }

    /** Name for logs and tests */
    public function name(): string
    {
        return $this->kind;
    }
}
