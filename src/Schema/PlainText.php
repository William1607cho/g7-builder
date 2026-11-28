<?php

namespace Plugins\G7\Builder\Schema;

/**
 * 일반 텍스트 정제 — 순수 함수(HTTP·DB·프레임워크 없음).
 *
 * 빌더는 HTML 을 받지 않는다. 문자열은 일반 텍스트로만 다루고, 화면(React)과 봇 렌더러가
 * 출력할 때 이스케이프한다. 여기서는 그 전에 다음을 한다.
 *
 * - 문자열·정수·실수만 받는다(그 밖은 빈 문자열).
 * - 깨진 UTF-8 을 고친다.
 * - 줄바꿈을 `\n` 하나로 맞춘다.
 * - 태그 모양(`<영문…>`, `</영문…>`, `<!-- … -->`)을 지운다. `1<2` 처럼 태그가 아닌 부등호는 남긴다.
 * - 제어 문자를 지운다(여러 줄 칸의 `\n` 만 남긴다). 탭은 공백으로 바꾼다.
 * - 앞뒤 공백을 지우고 글자 수 상한으로 자른다.
 */
final class PlainText
{
    /** 태그 모양: 영문으로 시작하는 여는·닫는 태그와 주석 */
    private const TAG_PATTERN = '/<!--.*?-->|<\/?[A-Za-z][^<>]*>/su';

    /**
     * 한 줄 칸 — 줄바꿈은 공백 하나로 바꾼다.
     */
    public static function singleLine(mixed $value, int $max): string
    {
        $text = self::base($value);
        $text = (string) preg_replace('/\s*\n\s*/u', ' ', $text);
        $text = (string) preg_replace('/ {2,}/u', ' ', $text);

        return self::cut(trim($text), $max);
    }

    /**
     * 여러 줄 칸 — 줄바꿈을 남기되 빈 줄은 두 줄까지만 둔다.
     */
    public static function multiLine(mixed $value, int $max): string
    {
        $text = self::base($value);
        $text = (string) preg_replace('/[ ]+\n/u', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/u', "\n\n", $text);

        return self::cut(trim($text), $max);
    }

    private static function base(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || $value === '') {
            return '';
        }

        $text = mb_scrub($value, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace("\t", ' ', $text);
        $text = (string) preg_replace(self::TAG_PATTERN, '', $text);

        // \n(0x0A) 밖의 C0 제어 문자와 DEL, C1 제어 문자를 지운다.
        return (string) preg_replace('/[\x{0000}-\x{0009}\x{000B}-\x{001F}\x{007F}-\x{009F}]/u', '', $text);
    }

    private static function cut(string $text, int $max): string
    {
        if ($max < 1) {
            return '';
        }

        return mb_strlen($text, 'UTF-8') > $max ? rtrim(mb_substr($text, 0, $max, 'UTF-8')) : $text;
    }
}
