<?php

/**
 * g7-builder 단위 테스트 실행기 — DB·HTTP·프레임워크 없이 순수 클래스만 시험한다.
 *
 * 서버에 PHPUnit 이 없어(정본 7장) 작은 대용 실행기를 둔다. 네트워크를 끊은 일회용 PHP 컨테이너에서 돌린다.
 *
 *   php tests/run.php
 *
 * 끝 줄: `통과 N / 실패 M`. 실패가 있으면 종료 코드 1.
 */

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugins\\G7\\Builder\\';

    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $file = dirname(__DIR__).'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

    if (is_file($file)) {
        require $file;
    }
});

final class T
{
    public static int $pass = 0;

    public static int $fail = 0;

    public static string $case = '';

    public static function case(string $name, Closure $fn): void
    {
        self::$case = $name;

        try {
            $fn();
        } catch (Throwable $e) {
            self::$fail++;
            fwrite(STDOUT, "실패 [{$name}] 예외: ".get_class($e).': '.$e->getMessage()."\n");
        }
    }

    public static function same(mixed $expected, mixed $actual, string $what): void
    {
        if ($expected === $actual) {
            self::$pass++;

            return;
        }

        self::$fail++;
        fwrite(STDOUT, '실패 ['.self::$case."] {$what}\n  기대: ".var_export($expected, true)."\n  실제: ".var_export($actual, true)."\n");
    }

    public static function true(bool $cond, string $what): void
    {
        self::same(true, $cond, $what);
    }
}

// 여러 시험 파일이 함께 쓰는 도우미(1c) — 시험 파일보다 먼저 읽는다.
if (is_file(__DIR__.'/helpers.php')) {
    require __DIR__.'/helpers.php';
}

$files = glob(__DIR__.'/Unit/*Test.php') ?: [];
sort($files);

foreach ($files as $file) {
    require $file;
}

fwrite(STDOUT, '통과 '.T::$pass.' / 실패 '.T::$fail."\n");
exit(T::$fail === 0 ? 0 : 1);
