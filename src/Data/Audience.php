<?php

namespace Plugins\G7\Builder\Data;

/**
 * 블록 데이터를 "누구 기준으로" 채우는가 — 명시적 문맥 값(1d-1, 명령서 4-1).
 *
 * - `caller()`: 요청한 사람 기준(사람 화면 공개 API). 열람 게시판·비밀글·캐시 여부를 코어가 현재 인증 사용자로 정한다.
 * - `guest()`: 비회원 기준(봇 화면 `core.seo.filter_context`). 요청에 세션·토큰이 실려 있어도 비회원이 볼 수 있는 것만 쓴다.
 *   코어 SEO 렌더는 인증 여부와 무관하게 돌고 결과를 사용자와 무관한 키(사이트 주소|URL|로케일)로 공용 캐시에 담기 때문이다.
 *
 * 요청의 인증 상태(`Auth`)는 바꾸지 않는다 — 이 값을 인자로 넘겨 원천({@see BoardSource}·{@see GallerySource})이 판단한다.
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

    /** 로그·시험용 이름 */
    public function name(): string
    {
        return $this->kind;
    }
}
