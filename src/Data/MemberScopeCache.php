<?php

namespace Plugins\G7\Builder\Data;

use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The signed-in part of the block data cache (`s:<fingerprint>`): the fingerprint of what a reader may read, when to
 * leave the cache out, reading and writing ({@see BlockDataCache}).
 *
 * The fingerprint ({@see ScopeFingerprint}) is made of facts the core gives about the reader ({@see CoreScopeFacts}), not
 * of the user id. The cache is left out, and the core asked every time, when something listens on the hooks or adds a
 * global scope to the queries in question (or that cannot be told), when no fingerprint can be made, for a board whose
 * read scope is "own posts", and when the cache throws. The readable boards and the fingerprint are worked out again at
 * every {@see readable()}.
 */
final class MemberScopeCache
{
    /** @var array<int, array{id: int, slug: string}>|null the boards readable in this request (what the fingerprint is made from) */
    private ?array $readable = null;

    /** The fingerprint — null: not worked out yet, false: could not be made */
    private string|false|null $fingerprint = null;

    /** @var array<int, true> boards whose read scope is "own posts" */
    private array $selfBoards = [];

    /**
     * @param  Closure(array<int, array{id: int, slug: string}>): (array<string, mixed>|null)  $facts  what the fingerprint is made of
     * @param  Closure(): bool  $listened  does anything listen on the hooks in question (or add a global scope)?
     */
    public function __construct(private readonly Closure $facts, private readonly Closure $listened) {}

    /**
     * Sets the readable boards (null: not known — the signed-in part is then left out); the fingerprint and the "own
     * posts" boards are worked out again.
     *
     * @param  iterable<array{id: int, slug: string}>|null  $boards
     */
    public function readable(?iterable $boards): void
    {
        $this->readable = null;
        if ($boards !== null) {
            $this->readable = [];
            foreach ($boards as $board) {
                $this->readable[] = ['id' => (int) $board['id'], 'slug' => (string) $board['slug']];
            }
        }
        $this->fingerprint = null;
        $this->selfBoards = [];
    }

    /**
     * The fingerprint for a cache key, or null (leave the cache out). The hooks are looked at first: with a listener there
     * no fingerprint is made.
     */
    public function part(?int $boardId): ?string
    {
        if ($this->hookListened()) {
            return null;
        }

        $fingerprint = $this->fingerprint();
        if ($fingerprint === null || ($boardId !== null && isset($this->selfBoards[$boardId]))) {
            return null;
        }

        return $fingerprint;
    }

    /**
     * The cached value, else the core's. Without a key, or when the cache throws, the core is asked without the cache —
     * once at most either way.
     *
     * @param  Closure(): (string|null)  $key  makes the key ({@see BlockDataCache::memberKey()})
     * @param  Closure(): mixed  $load
     */
    public function remember(Closure $key, Closure $load): mixed
    {
        try {
            $k = $key();
            $hit = $k === null ? null : Cache::get($k);
        } catch (Throwable) {
            return $load();
        }

        if ($k === null) {
            return $load();
        }
        if ($hit !== null) {
            return $hit;
        }

        $value = $load();
        try {
            Cache::put($k, $value, BlockDataCache::TTL_SECONDS);
        } catch (Throwable) {
            // not kept in the cache: the value is used all the same
        }

        return $value;
    }

    private function fingerprint(): ?string
    {
        if ($this->fingerprint === null) {
            $this->fingerprint = false;
            if ($this->readable !== null) {
                try {
                    $facts = ($this->facts)($this->readable);
                    $this->fingerprint = is_array($facts) ? (ScopeFingerprint::of($facts) ?? false) : false;
                    $this->selfBoards = $this->fingerprint === false ? [] : ScopeFingerprint::selfBoards($facts);
                } catch (Throwable) {
                    $this->fingerprint = false;
                    $this->selfBoards = [];
                }
            }
        }

        return $this->fingerprint === false ? null : $this->fingerprint;
    }

    private function hookListened(): bool
    {
        try {
            return ($this->listened)() !== false;
        } catch (Throwable) {
            return true;
        }
    }
}
