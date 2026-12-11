<?php

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/PluginStubs.php';
require_once dirname(__DIR__, 2).'/plugin.php';

use Illuminate\Support\Facades\Log;
use Plugins\G7\Builder\Support\SafeLog;

/*
 * plugin.php keeps its own warning log (it may run with older classes on the first update run); its code field
 * follows SafeLog — an integer, a short letters-and-digits code (a SQLSTATE string), anything else 0.
 */

T::case('plugin.php warning log code = SafeLog code', function (): void {
    $warn = new ReflectionMethod(Plugins\G7\Builder\Plugin::class, 'warnPageShow');
    $codes = [];
    foreach ([7, 'HY000', 'not a code!', ''] as $code) {
        $e = new class('m') extends RuntimeException {};
        $p = new ReflectionProperty(Exception::class, 'code');
        $p->setValue($e, $code);
        Log::$records = [];
        $warn->invoke(null, 'page show cache toggle invalidation failed', $e);
        $codes[] = [Log::$records[0][2]['code'] ?? 'none', SafeLog::context('x', $e)['code']];
    }
    T::same([[7, 7], ['HY000', 'HY000'], [0, 0], [0, 0]], $codes, 'same code in both logs');
});
