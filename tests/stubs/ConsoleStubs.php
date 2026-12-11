<?php

/*
 * For tests — runs artisan commands' `handle()` without the framework. Declared only when the core and Laravel are
 * absent. Imitates option(), error(), line() and output (stdout, stderr) of Illuminate\Console\Command, the exit code
 * constants, Symfony OutputInterface::OUTPUT_RAW and the core helper plugin_settings() (tests set values or
 * exceptions).
 */

namespace Symfony\Component\Console\Output {
    if (! interface_exists(OutputInterface::class, false)) {
        interface OutputInterface
        {
            public const OUTPUT_RAW = 2;
        }
    }
}

namespace {
    /** Record of one output stream (stdout or stderr) */
    final class G7bConsoleStream
    {
        /** @var list<string> */
        public array $lines = [];

        public function writeln(string $message, int $options = 0): void
        {
            $this->lines[] = $message;
        }
    }

    final class G7bConsoleOutput
    {
        public G7bConsoleStream $out;

        public G7bConsoleStream $err;

        public function __construct()
        {
            $this->out = new G7bConsoleStream;
            $this->err = new G7bConsoleStream;
        }

        public function writeln(string $message, int $options = 0): void
        {
            $this->out->writeln($message, $options);
        }

        public function getErrorStyle(): G7bConsoleStream
        {
            return $this->err;
        }
    }

    /** @var mixed what plugin_settings() returns (a Closure is called for its value — it may throw) */
    $GLOBALS['g7b_plugin_settings'] = $GLOBALS['g7b_plugin_settings'] ?? [];

    if (! function_exists('plugin_settings')) {
        function plugin_settings(string $id): mixed
        {
            $v = $GLOBALS['g7b_plugin_settings'][$id] ?? [];

            return $v instanceof \Closure ? $v() : $v;
        }
    }
}

namespace Illuminate\Console {
    if (! class_exists(Command::class, false)) {
        class Command
        {
            public const SUCCESS = 0;

            public const FAILURE = 1;

            public const INVALID = 2;

            /** @var array<string, mixed> options set by the test */
            public array $g7bOptions = [];

            /** @var list<string> error() and line() record (kind: text) */
            public array $g7bMessages = [];

            public \G7bConsoleOutput $output;

            public function __construct()
            {
                $this->output = new \G7bConsoleOutput;
            }

            public function option(string $key): mixed
            {
                return $this->g7bOptions[$key] ?? null;
            }

            /** @var array<string, mixed> arguments set by the test */
            public array $g7bArguments = [];

            public function argument(string $key): mixed
            {
                return $this->g7bArguments[$key] ?? null;
            }

            public function error(string $message): void
            {
                $this->g7bMessages[] = 'error: '.$message;
            }

            public function line(string $message): void
            {
                $this->g7bMessages[] = 'line: '.$message;
            }

            public function info(string $message): void
            {
                $this->g7bMessages[] = 'info: '.$message;
            }

            public function warn(string $message): void
            {
                $this->g7bMessages[] = 'warn: '.$message;
            }
        }
    }
}
