<?php

namespace Plugins\G7\Builder\Data;

use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * 블록 데이터 캐시 — 세대 키 + 접미사(home-widgets `WidgetCache` 방식).
 * 원본: g7-home-widgets v0.5.0 src/Home/WidgetCache.php(복사, 키 모양만 빌더 것으로).
 *
 * 캐시 드라이버가 file 이라 태그로 한꺼번에 지울 수 없다. 모든 키 앞에 세대 번호(`gbuilder:data:gen`)를 넣고,
 * 무효화할 때는 세대만 올린다({@see \Plugins\G7\Builder\Listeners\BlockDataGenerationListener}). 옛 세대의 키는 TTL 로 사라진다.
 *
 * 키 = `gbuilder:data:<세대>:<페이지>:<판>:<preset>:<draft>:<만든 쪽>:<접미사>` (명령서 1c 4-1 — 페이지·판·preset·draft).
 * 초안 미리보기는 판 0 · draft `d`, 게시본은 그 판 · `p`. preset 은 1d-2 부터 `<프리셋 id>@<내용 해시>`(없으면 `-`).
 *
 * 만든 쪽 칸:
 * - `g` = 비회원 요청이 만든 값(비회원 기준, 1d-2). 봇 경로(비회원 기준 문맥)는 `g` 만 읽는다.
 * - `s:<지문>` = 로그인 요청이 만든 값, **권한 범위가 같은 사용자끼리만** 공유(1d-3, 명령서 4-2). 지문은
 *   {@see ScopeFingerprint} — 코어에서 값으로 얻은 사용자별 요인({@see CoreScopeFacts}). 1d-2 의 `u`(로그인 회원 전원 공유)는
 *   쓰지도 읽지도 않는다(남은 `u` 키는 TTL 로 사라진다).
 *
 * 로그인 사용자 캐시를 건너뛰는 경우(안전 쪽 — 그 값만 매번 코어에서 읽는다):
 * - 지문을 못 만듦(열람 게시판을 아직 모름·권한 조회 실패·모르는 범위 값·역할을 못 읽음)
 * - 사용자 맥락을 받는 대상 훅({@see CoreScopeFacts::HOOKS})에 리스너가 있음 — 값으로 얻을 수 없는 요인
 * - 게시판 최근글에서 그 게시판의 읽기 범위가 「본인」(결과가 사용자 id 로 갈림 — 사용자 id 는 지문에 넣지 않는다)
 * - 캐시 읽기·쓰기에서 예외 — 캐시 없이 그린다
 *
 * 현재 인증 사용자를 안에서 참조하는 코어 호출(REPORT 4-1 표)은 {@see userBound()} 로만 부른다:
 * - 비회원 요청: `g` 읽기·쓰기 / 로그인 + 비회원 기준(봇 경로): `g` 읽기만, 없으면 **코어를 부르지 않고** null(빈 목록)
 * - 로그인 + 호출자 기준(사람 화면): `cacheForCaller` 이면 `s:<지문>`(위 건너뜀 조건), 아니면 매번 조회(갤러리·인기글)
 * 사용자와 무관한 값(분류·웹진 카드)은 {@see remember()} — 로그인 봇은 `g` 읽기만, 로그인 사람은 `s:<지문>`(같은 건너뜀 조건).
 */
final class BlockDataCache
{
    public const TTL_SECONDS = 90;

    public const GENERATION_KEY = 'gbuilder:data:gen';

    public const NO_PRESET = '-';

    /** 만든 쪽 — 비회원 요청 */
    public const BY_GUEST = 'g';

    /** 만든 쪽 — 로그인 요청(뒤에 `:<지문>`) */
    public const BY_SCOPE = 's';

    /** 정책 값 */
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

    /** 로그인 사용자 칸(지문·건너뜀 판정·읽기·쓰기) — 1e-2(4-5)에서 나눔 */
    private MemberScopeCache $member;

    /**
     * @param  (Closure(): bool)|null  $authenticated  요청이 인증됐는가(기본은 `Auth::check()` — 시험에서 바꾼다)
     * @param  (Closure(array): (array|null))|null  $facts  지문 입력(기본은 {@see CoreScopeFacts::collect()})
     * @param  (Closure(): bool)|null  $listened  대상 훅 리스너 있음(기본은 {@see CoreScopeFacts::listened()})
     */
    public function __construct(?Closure $authenticated = null, ?Closure $facts = null, ?Closure $listened = null)
    {
        $this->authenticated = $authenticated ?? static fn (): bool => Auth::check();
        $this->member = new MemberScopeCache(
            $facts ?? static fn (array $readable): ?array => (new CoreScopeFacts)->collect($readable),
            $listened ?? static fn (): bool => CoreScopeFacts::listened(),
        );
    }

    /**
     * 이번 요청이 조립하는 페이지·판·초안·프리셋과 문맥을 정한다(키 앞부분). 열람 게시판·지문은 다시 정한다.
     */
    public function scope(string $pageKey, int $revision, bool $draft, string $preset = self::NO_PRESET, ?Audience $audience = null): void
    {
        $this->scope = self::scopeKey($pageKey, $revision, $draft, $preset);
        $this->guestBasis = $audience?->isGuest() === true;
        $this->guestMiss = false;
        $this->readable(null);
    }

    /**
     * 지금 요청의 열람 가능 게시판(코어 결과) — 로그인 사용자 지문의 입력. 모르면(null) 로그인 사용자 캐시를 건너뛴다.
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
     * 캐시 판정 — 순수 함수.
     *
     * @param  bool  $cacheForCaller  로그인 + 호출자 기준일 때 `s:<지문>` 에 담을지(최근글) 매번 조회할지(갤러리·인기글)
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
     * 현재 인증 사용자를 안에서 참조하는 코어 호출(4-1 표) — 정책은 {@see policy()}.
     *
     * @param  Closure(): mixed  $load  코어 호출
     * @param  int|null  $boardId  게시판 하나의 결과면 그 id(읽기 범위 「본인」 게시판은 로그인 캐시를 건너뛴다)
     * @return mixed 값, 또는 로그인 + 비회원 기준에서 캐시가 없으면 null(호출처는 빈 목록으로 그린다)
     */
    public function userBound(string $suffix, Closure $load, bool $cacheForCaller, ?int $boardId = null): mixed
    {
        return match (self::policy($this->isAuthenticated(), $this->guestBasis, $cacheForCaller)) {
            self::GUEST_READ_WRITE => Cache::remember($this->key($suffix), self::TTL_SECONDS, $load),
            // 1e(4-5): 비어서 그린 칸이 있었음을 남긴다 — 봇 리스너가 이 렌더를 SEO 캐시에 넣지 않게 표시한다
            self::GUEST_READ_ONLY => $this->guestRead($suffix),
            self::MEMBER_READ_WRITE => $this->memberRemember($suffix, $load, $boardId),
            default => $load(),
        };
    }

    /**
     * 사용자와 무관한 값(입력이 같으면 결과가 같다).
     *
     * @param  string  $suffix  키 뒷부분(`cat:<해시>` 등)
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

    /** 비회원 칸 키 */
    public function key(string $suffix): string
    {
        return 'gbuilder:data:'.$this->generation().':'.$this->scope.':'.self::BY_GUEST.':'.$suffix;
    }

    /**
     * 로그인 사용자 칸 키, 또는 null(건너뜀 — 머리말의 조건).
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
     * 로그인 사용자 칸 — {@see MemberScopeCache::remember()}(키가 없거나 캐시 예외면 캐시 없이 코어 값, 코어 호출 한 번).
     *
     * @param  Closure(): mixed  $load
     */
    private function memberRemember(string $suffix, Closure $load, ?int $boardId): mixed
    {
        return $this->member->remember(fn (): ?string => $this->memberKey($suffix, $boardId), $load);
    }

    /** 로그인 + 비회원 기준(봇): `g` 읽기만 — 없으면 null 이고, 이번 요청에 빈 칸이 생겼음을 남긴다(1e, 4-5) */
    private function guestRead(string $suffix): mixed
    {
        $hit = Cache::get($this->key($suffix));
        $this->guestMiss = $this->guestMiss || $hit === null;

        return $hit;
    }

    /** 이번 범위({@see scope()} 뒤)에서 로그인 봇 경로가 `g` 없이 빈 칸을 그렸는가 */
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
