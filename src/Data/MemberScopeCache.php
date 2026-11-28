<?php

namespace Plugins\G7\Builder\Data;

use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * 로그인 사용자 칸(`s:<지문>`) — 권한 범위 지문·건너뜀 판정·읽기·쓰기(1e-2 4-5, {@see BlockDataCache} 에서 나눔. 동작·키 같음).
 *
 * 지문은 {@see ScopeFingerprint}(코어에서 값으로 얻은 사용자별 요인 — {@see CoreScopeFacts}). 사용자 id 는 넣지 않는다.
 * 건너뛰는 경우(캐시 없이 매번 코어 값): 대상 훅 리스너·전역 스코프 있음(또는 판정 예외), 지문을 못 만듦,
 * 읽기 범위가 「본인」인 게시판, 캐시 읽기·쓰기 예외. 열람 게시판·지문은 {@see readable()} 때마다 다시 센다.
 */
final class MemberScopeCache
{
    /** @var array<int, array{id: int, slug: string}>|null 지금 요청의 열람 가능 게시판(지문 입력) */
    private ?array $readable = null;

    /** 지문 메모 — null 아직 안 셈, false 못 만듦 */
    private string|false|null $fingerprint = null;

    /** @var array<int, true> 읽기 범위가 「본인」인 게시판 */
    private array $selfBoards = [];

    /**
     * @param  Closure(array<int, array{id: int, slug: string}>): (array<string, mixed>|null)  $facts  지문 입력
     * @param  Closure(): bool  $listened  대상 훅 리스너(또는 전역 스코프) 있음
     */
    public function __construct(private readonly Closure $facts, private readonly Closure $listened) {}

    /**
     * 열람 가능 게시판을 정한다(모르면 null — 로그인 칸을 건너뛴다). 지문·「본인」 게시판은 다시 센다.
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
     * 로그인 칸 키에 넣을 지문, 또는 null(건너뜀). 훅 판정을 먼저 한다(리스너가 있으면 지문을 세지 않는다).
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
     * 로그인 칸 — 키가 없거나(건너뜀) 캐시에서 예외가 나면 캐시 없이 코어 값을 쓴다. 코어 호출은 한 번뿐이다.
     *
     * @param  Closure(): (string|null)  $key  키 만들기({@see BlockDataCache::memberKey()})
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
            // 캐시에 못 담아도 값은 그대로 쓴다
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
