<?php

/*
 * Shared start of the Feature checks (run inside the app container, not by the unit runner):
 * - every `Plugins\G7\Builder\` class is loaded from <plugin source root>/src (the source tree under test wins over the
 *   installed plugin: registered first, prepended);
 * - the app is booted with a request in place (some providers read the current request while booting — a web request
 *   always has one);
 * - logs go nowhere and the cache is in memory.
 */

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;

/**
 * @return array{0: mixed, 1: HttpKernel} the application and its HTTP kernel
 */
function g7bft_boot(string $appRoot, string $srcRoot): array
{
    require $appRoot.'/vendor/autoload.php';

    spl_autoload_register(static function (string $class) use ($srcRoot): void {
        $prefix = 'Plugins\\G7\\Builder\\';
        if (str_starts_with($class, $prefix)) {
            $file = $srcRoot.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($file)) {
                require $file;
            }
        }
    }, true, true);

    $app = require $appRoot.'/bootstrap/app.php';
    $kernel = $app->make(HttpKernel::class);
    $app->instance('request', Request::create('/api/g7bft/', 'GET'));
    $kernel->bootstrap();

    config(['logging.channels.g7bft' => ['driver' => 'monolog', 'handler' => Monolog\Handler\NullHandler::class]]);
    app('log')->setDefaultDriver('g7bft');
    app('cache')->setDefaultDriver('array');

    return [$app, $kernel];
}

/**
 * The pass / fail counter of a check file: a failed check keeps its name and the last status code seen (codes only —
 * it helps tell a refusal from a routing or boot problem).
 *
 * @param  list<string>  $fail
 */
function g7bft_checker(int &$pass, array &$fail): Closure
{
    return static function (bool $ok, string $name) use (&$pass, &$fail): void {
        if ($ok) {
            $pass++;
        } else {
            $fail[] = $name.' [last status '.($GLOBALS['g7bft_status'] ?? '-').']';
        }
    };
}
