<?php

namespace Plugins\G7\Builder\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 빌더의 예외 로그 한 곳(1e-3, 명령서 4-4 — 1e-2 검토 F10).
 *
 * 로그에는 **예외 클래스 이름·코드·빌더가 정한 짧은 사유 키**만 남긴다. 예외 메시지(SQL·바인딩 값·요청 값·구성 원문이 섞일 수 있다)와
 * 추적(trace)은 남기지 않는다. 코어 `report()` 도 메시지·추적을 남기므로 빌더는 부르지 않는다.
 * 로그 메시지 글자(`[g7-builder] <사유 키>`)는 1e-2 까지와 같다 — 맥락 칸만 바뀌었다(`error` 칸 없음).
 */
final class SafeLog
{
    public const PREFIX = '[g7-builder] ';

    /**
     * @param  array<string, mixed>  $context  더 남길 칸(이름은 영문 소문자·밑줄, 값은 사유 키 모양 문자열·정수만 — 그 밖은 `?`)
     */
    public static function warning(string $reason, Throwable $e, array $context = []): void
    {
        Log::warning(self::PREFIX.self::key($reason), self::context($reason, $e, $context));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function error(string $reason, Throwable $e, array $context = []): void
    {
        Log::error(self::PREFIX.self::key($reason), self::context($reason, $e, $context));
    }

    /**
     * 로그 맥락 — 순수 함수.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, int|string>
     */
    public static function context(string $reason, Throwable $e, array $context = []): array
    {
        $out = ['reason' => self::key($reason), 'exception' => self::className($e), 'code' => self::code($e->getCode())];
        foreach ($context as $name => $value) {
            if (is_string($name) && preg_match('/^[a-z_]{1,20}$/', $name) === 1 && ! isset($out[$name])) {
                $out[$name] = is_int($value) ? $value : (is_string($value) ? self::key($value) : '?');
            }
        }

        return $out;
    }

    /** 2a: 화면·콘솔 안내용 예외 이름(이름공간 뺀 클래스 이름 — 메시지는 싣지 않는다) */
    public static function shortName(Throwable $e): string
    {
        $name = self::className($e);
        $at = strrpos($name, '\\');

        return $at === false ? $name : substr($name, $at + 1);
    }

    /** 짧은 사유 키 — 영문 소문자·숫자·밑줄·하이픈·빈칸 1~60자, 아니면 `?` */
    private static function key(string $value): string
    {
        return preg_match('/^[a-z0-9_ -]{1,60}$/', $value) === 1 ? $value : '?';
    }

    /** 예외 클래스 이름 — 익명 클래스는 파일 경로가 붙으므로 `class@anonymous` 까지만 */
    private static function className(Throwable $e): string
    {
        $name = get_class($e);
        $at = strpos($name, '@anonymous');

        return $at === false ? $name : substr($name, 0, $at + strlen('@anonymous'));
    }

    /** 예외 코드 — 정수, 또는 SQLSTATE 같은 영숫자 10자 이하 문자열. 그 밖은 0 */
    private static function code(mixed $code): int|string
    {
        if (is_int($code)) {
            return $code;
        }

        return is_string($code) && preg_match('/^[A-Za-z0-9]{1,10}$/', $code) === 1 ? $code : 0;
    }
}
