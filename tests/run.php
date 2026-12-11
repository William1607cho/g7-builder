<?php

/**
 * g7-builder unit test runner — tests plain classes only, without a database, HTTP or the framework.
 *
 * A small stand-in for PHPUnit, so the suite runs with nothing but PHP (for example in a throwaway container with no
 * network).
 *
 *   php tests/run.php
 *
 * Last line: `통과 N / 실패 M` (passed / failed). Exit code 1 when anything failed.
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

// helpers shared by several test files — loaded before the test files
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
