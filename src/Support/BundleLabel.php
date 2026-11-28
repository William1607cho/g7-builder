<?php

namespace Plugins\G7\Builder\Support;

/**
 * 묶음 표시 이름(2a, 명령서 5-2) — 순수 함수.
 *
 * - 앞뒤 공백(전각 공백 포함)을 떼고 1~50자(유니코드 글자 수). 제어 문자·줄바꿈이 들면 거부한다.
 * - 저장은 받은 글자 그대로(태그·따옴표를 바꾸지 않는다). **출력할 때 이스케이프한다** — 관리자 화면은 글자 바인딩(text)으로만 그리고,
 *   HTML 로 내보낼 일이 있으면 {@see escape()}.
 */
final class BundleLabel
{
    public const MAX = 50;

    /** 받을 수 있으면 다듬은 값, 아니면 null */
    public static function clean(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('//u', $value) !== 1) {
            return null;
        }

        $value = (string) preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', $value);

        if ($value === '' || mb_strlen($value, 'UTF-8') > self::MAX || preg_match('/[\p{Cc}\p{Cf}\x{2028}\x{2029}]/u', $value) === 1) {
            return null;
        }

        return $value;
    }

    public static function escape(string $label): string
    {
        return htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
