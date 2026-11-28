<?php

/*
 * 1e-3(명령서 4-3·4-6) 시험용 — artisan 명령의 `handle()` 을 프레임워크 없이 돌린다.
 * 코어·Laravel 이 없을 때만 선언한다. 흉내 내는 것: Illuminate\Console\Command 의 option()·error()·line()·output(표준출력·표준오류),
 * 종료 코드 상수, Symfony OutputInterface::OUTPUT_RAW, 코어 헬퍼 plugin_settings()(시험이 값·예외를 둔다).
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
    /** 출력 한 갈래(표준출력 또는 표준오류)의 기록 */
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

    /** @var mixed plugin_settings() 가 돌려줄 값(Closure 면 불러서 그 값 — 예외를 던지게 할 수 있다) */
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

            /** @var array<string, mixed> 시험이 두는 선택 칸 */
            public array $g7bOptions = [];

            /** @var list<string> error()·line() 기록(종류: 문구) */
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

            /** @var array<string, mixed> 2a: 시험이 두는 인자 */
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
