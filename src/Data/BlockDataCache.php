<?php

namespace Plugins\G7\Builder\Data;

use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Block data cache — a generation key + suffix (the way of home-widgets' `WidgetCache`).
 *
 * The cache driver may be one without tags (file), so a group cannot be cleared at once. Every key starts with a generation number
 * (`gbuilder:data:gen`), and invalidating only moves the generation on
 * ({@see \Plugins\G7\Builder\Listeners\BlockDataGenerationListener}). Keys of older generations expire with their TTL.
 *
 * Key = `gbuilder:data:<generation>:<page>:<revision>:<preset>:<draft>:<made by>:<suffix>` (page, revision, preset, draft).
 * A draft preview is revision 0 · draft `d`, a published layout its revision · `p`. The preset part is
 * `<preset id>@<content hash>` (`-` when there is none).
 *
 * The "made by" part:
 * - `g` = a value a guest request made (guest basis). The bot path (guest basis context) reads `g` only.
 * - `s:<fingerprint>` = a value a signed-in request made, shared **only between users of the same permission scope**.
 *   The fingerprint is {@see ScopeFingerprint} — per-user factors read from the core as values ({@see CoreScopeFacts}).
 *   The older `u` (shared by every signed-in member) is neither written nor read (left `u` keys expire with their TTL).
 *
 * The signed-in user cache is skipped (safe side — only that value is read from the core every time) when:
 * - no fingerprint can be made (readable boards not known yet, permission lookup failed, an unknown scope value, roles
 *   not readable);
 * - a target hook that receives the user context ({@see CoreScopeFacts::HOOKS}) has a listener — a factor that cannot be
 *   read as a value;
 * - recent posts of a board whose read scope is "own" (the result depends on the user id, which is not in the fingerprint);
 * - reading or writing the cache throws — drawn without the cache.
 *
 * Core calls that read the current authenticated user inside are made only through {@see userBound()}:
 * - guest request: `g` read and write / signed in + guest basis (bot path): `g` read only, and when it is missing the
 *   core is **not called** — null (an empty list);
 * - signed in + caller basis (person's screen): `s:<fingerprint>` when `cacheForCaller` (the skip conditions above),
 *   otherwise looked up every time (gallery, popular posts).
 * User-independent values (categories, webzine cards) go through {@see remember()} — a signed-in bot reads `g` only, a
 * signed-in person uses `s:<fingerprint>` (the same skip conditions).
 */
final class BlockDataCache
{
    public const TTL_SECONDS = 90;

    public const GENERATION_KEY = 'gbuilder:data:gen';

    public const NO_PRESET = '-';

    /** Made by — a guest request */
    public const BY_GUEST = 'g';

    /** Made by — a signed-in request (followed by `:<fingerprint>`) */
    public const BY_SCOPE = 's';

    /** Policy values */
    public const GUEST_READ_WRITE = 'guest-rw';

    public const GUEST_READ_ONLY = 'guest-r';

    public const MEMBER_READ_WRITE = 'member-rw';

    public const NO_CACHE = 'none';

    private ?int $generation = null;

    private string $scope = 'home:0:-:p';

    private bool $guestBasis = false;

    private bool $guestMiss = false;

    /** @var Closure(): bool */
    private Closure $authenticated;

    /** The signed-in user part (fingerprint, skip decision, read, write) — kept in a class of its own */
    private MemberScopeCache $member;

    /**
     * @param  (Closure(): bool)|null  $authenticated  whether the request is signed in (default `Auth::user() !== null` — tests replace it)
     * @param  (Closure(array): (array|null))|null  $facts  fingerprint input (default {@see CoreScopeFacts::collect()})
     * @param  (Closure(): bool)|null  $listened  a target hook has a listener (default {@see CoreScopeFacts::listened()})
     */
    public function __construct(?Closure $authenticated = null, ?Closure $facts = null, ?Closure $listened = null)
    {
        // the same current user the core board service reads for the readable boards (`Auth::user()`, the
        // default guard that optional.sanctum sets) — one source for "signed in" and "which boards"
        $this->authenticated = $authenticated ?? static fn (): bool => Auth::user() !== null;
        $this->member = new MemberScopeCache(
            $facts ?? static fn (array $readable): ?array => (new CoreScopeFacts)->collect($readable),
            $listened ?? static fn (): bool => CoreScopeFacts::listened(),
        );
    }

    /**
     * Sets the page, revision, draft, preset and context this request builds (the front of the key). The readable boards
     * and the fingerprint are set again.
     */
    public function scope(string $pageKey, int $revision, bool $draft, string $preset = self::NO_PRESET, ?Audience $audience = null): void
    {
        $this->scope = self::scopeKey($pageKey, $revision, $draft, $preset);
        $this->guestBasis = $audience?->isGuest() === true;
        $this->guestMiss = false;
        $this->readable(null);
    }

    /**
     * The boards this request may read (the core's result) — input of the signed-in user fingerprint. Not known (null):
     * the signed-in user cache is skipped.
     *
     * @param  iterable<array{id: int, slug: string}>|null  $boards
     */
    public function readable(?iterable $boards): void
    {
        $this->member->readable($boards);
    }

    public static function scopeKey(string $pageKey, int $revision, bool $draft, string $preset = self::NO_PRESET): string
    {
        return $pageKey.':'.max(0, $revision).':'.($preset === '' ? self::NO_PRESET : $preset).':'.($draft ? 'd' : 'p');
    }

    /**
     * Cache decision — pure function.
     *
     * @param  bool  $cacheForCaller  signed in + caller basis: keep in `s:<fingerprint>` (recent posts) or look up every time (gallery, popular)
     */
    public static function policy(bool $authenticated, bool $guestBasis, bool $cacheForCaller): string
    {
        if (! $authenticated) {
            return self::GUEST_READ_WRITE;
        }

        if ($guestBasis) {
            return self::GUEST_READ_ONLY;
        }

        return $cacheForCaller ? self::MEMBER_READ_WRITE : self::NO_CACHE;
    }

    /**
     * A core call that reads the current authenticated user inside — the policy is {@see policy()}.
     *
     * @param  Closure(): mixed  $load  the core call
     * @param  int|null  $boardId  the board id when the result is one board's (a board whose read scope is "own" skips the signed-in cache)
     * @return mixed the value, or null for signed in + guest basis without a cached value (the caller draws an empty list)
     */
    public function userBound(string $suffix, Closure $load, bool $cacheForCaller, ?int $boardId = null): mixed
    {
        return match (self::policy($this->isAuthenticated(), $this->guestBasis, $cacheForCaller)) {
            self::GUEST_READ_WRITE => Cache::remember($this->key($suffix), self::TTL_SECONDS, $load),
            // notes that a part was drawn empty — the bot listener then marks this render to stay out of the SEO cache
            self::GUEST_READ_ONLY => $this->guestRead($suffix),
            self::MEMBER_READ_WRITE => $this->memberRemember($suffix, $load, $boardId),
            default => $load(),
        };
    }

    /**
     * A user-independent value (the same input gives the same result).
     *
     * @param  string  $suffix  the end of the key (`cat:<hash>` etc.)
     * @param  Closure(): mixed  $resolver
     */
    public function remember(string $suffix, Closure $resolver): mixed
    {
        if (! $this->isAuthenticated()) {
            return Cache::remember($this->key($suffix), self::TTL_SECONDS, $resolver);
        }

        if ($this->guestBasis) {
            $hit = Cache::get($this->key($suffix));

            return $hit ?? $resolver();
        }

        return $this->memberRemember($suffix, $resolver, null);
    }

    /** The guest part key */
    public function key(string $suffix): string
    {
        return 'gbuilder:data:'.$this->generation().':'.$this->scope.':'.self::BY_GUEST.':'.$suffix;
    }

    /**
     * The signed-in user part key, or null (skipped — the conditions in the class header).
     */
    public function memberKey(string $suffix, ?int $boardId = null): ?string
    {
        $fingerprint = $this->member->part($boardId);
        if ($fingerprint === null) {
            return null;
        }

        return 'gbuilder:data:'.$this->generation().':'.$this->scope.':'.self::BY_SCOPE.':'.$fingerprint.':'.$suffix;
    }

    public function bump(): void
    {
        $next = $this->readGeneration() + 1;
        Cache::forever(self::GENERATION_KEY, $next);
        $this->generation = $next;
    }

    /**
     * The signed-in user part — {@see MemberScopeCache::remember()} (no key or a cache exception: the core value without the
     * cache, one core call).
     *
     * @param  Closure(): mixed  $load
     */
    private function memberRemember(string $suffix, Closure $load, ?int $boardId): mixed
    {
        return $this->member->remember(fn (): ?string => $this->memberKey($suffix, $boardId), $load);
    }

    /** Signed in + guest basis (bot): reads `g` only — null when missing, and notes that this request drew an empty part */
    private function guestRead(string $suffix): mixed
    {
        $hit = Cache::get($this->key($suffix));
        $this->guestMiss = $this->guestMiss || $hit === null;

        return $hit;
    }

    /** Whether the signed-in bot path drew an empty part without `g` in this scope (after {@see scope()}) */
    public function guestMissed(): bool
    {
        return $this->guestMiss;
    }

    private function isAuthenticated(): bool
    {
        return ($this->authenticated)() === true;
    }

    private function generation(): int
    {
        return $this->generation ??= $this->readGeneration();
    }

    private function readGeneration(): int
    {
        $value = Cache::get(self::GENERATION_KEY, 0);

        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : 0;
    }
}
