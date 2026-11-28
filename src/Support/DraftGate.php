<?php

namespace Plugins\G7\Builder\Support;

/**
 * 초안 미리보기(`?draft=1`) 판정 — 순수 함수.
 *
 * - `draft` 값이 `1`(문자열·정수) 또는 true 일 때만 초안을 요청한 것으로 본다.
 * - 비회원(사용자 없음)은 권한 판정을 부르지 않고 늘 게시본이다. 봇도 비회원이라 늘 게시본이다.
 *   (권한 행이 아직 없을 때 비회원 판정이 「매핑 없음 = 허용」으로 떨어지는 길을 처음부터 막는다.)
 * - 로그인 사용자는 주어진 판정 함수(빌더 권한 보유 여부)가 참일 때만 초안이다. 아니면 게시본이다(403 을 주지 않는다).
 */
final class DraftGate
{
    public static function requested(mixed $flag): bool
    {
        return $flag === '1' || $flag === 1 || $flag === true;
    }

    /**
     * @param  mixed  $flag  쿼리 `draft` 값
     * @param  object|null  $user  로그인 사용자(없으면 null)
     * @param  callable(object): bool  $can  사용자가 빌더 권한을 가졌는지
     * @return bool 초안을 줄지
     */
    public static function serveDraft(mixed $flag, ?object $user, callable $can): bool
    {
        if (! self::requested($flag) || $user === null) {
            return false;
        }

        return $can($user) === true;
    }
}
