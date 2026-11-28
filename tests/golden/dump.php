<?php

/*
 * 2a 홈 골든 뽑기 — 표준출력으로 낸다(고정 자료 `home.json` 을 만들 때 한 번, 0.6.3 코드로).
 *
 *   php tests/golden/dump.php
 */

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Plugins\\G7\\Builder\\';

    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__, 2).'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__.'/HomeGolden.php';

fwrite(STDOUT, g7b_home_golden_json());
