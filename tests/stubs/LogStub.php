<?php

namespace Illuminate\Support\Facades;

// Log stand-in — records the level, message and context of each entry (one copy, required by FrameworkStubs
// and CoreSeoStubs; whichever is read first declares it).
if (! class_exists(Log::class, false)) {
    final class Log
    {
        /** @var list<array{0: string, 1: mixed, 2: mixed}> */
        public static array $records = [];

        /** When true, writing an entry throws instead (a log that cannot be written) */
        public static bool $fail = false;

        public static function warning(mixed $message = null, mixed $context = []): void
        {
            if (self::$fail) {
                throw new \RuntimeException('fake log failure');
            }
            self::$records[] = ['warning', $message, $context];
        }

        public static function error(mixed $message = null, mixed $context = []): void
        {
            self::$records[] = ['error', $message, $context];
        }
    }
}
