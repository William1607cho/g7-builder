<?php

/**
 * 개발 도구 자동 로드 — 확장 클래스(`src/`)와 생성기 클래스(`scripts/`)만. 프레임워크 없이 순수 클래스만 쓴다.
 */

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $map = [
        'Plugins\\G7\\Builder\\' => dirname(__DIR__).'/src/',
        'G7BuilderDev\\' => __DIR__.'/',
    ];

    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
