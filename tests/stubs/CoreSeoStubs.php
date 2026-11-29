<?php

/*
 * HTML 블록 시험용 — 코어 App\Seo\HtmlSanitizer 를 프레임워크 없이 돌리기 위한 최소 가짜(1c).
 *
 * 정제기 원본은 시험 컨테이너에 읽기 전용으로 마운트한다(/core/HtmlSanitizer.php — 스테이징 app/app/Seo 의 그 파일).
 * 가짜는 정제기가 부르는 바깥 것만 흉내 낸다:
 * - ContentHtmlPolicy: 기본 정책(추가 허용 태그 없음, 마무리는 그대로). 실제 정책은 단계 E 의 실측으로 따로 본다.
 * - Log::warning·error: 기록만 한다(1e-3 — 로그에 남는 값을 시험한다).
 * - e(): Laravel 과 같은 이스케이프.
 */

namespace App\Support\Content {
    if (! class_exists(ContentHtmlPolicy::class, false)) {
        final class ContentHtmlPolicy
        {
            public static function current(): self
            {
                return new self;
            }

            /** @return list<string> */
            public function allowedExtraTags(): array
            {
                return [];
            }

            public function finalize(string $html, string $mode): string
            {
                return $html;
            }
        }
    }
}

namespace Illuminate\Support\Facades {
    // 1e-3(4-4): 로그 가짜 — 남긴 수준·메시지·맥락을 기록한다(FrameworkStubs 와 같은 모양, 먼저 읽힌 쪽이 선언).
    if (! class_exists(Log::class, false)) {
        final class Log
        {
            /** @var list<array{0: string, 1: mixed, 2: mixed}> */
            public static array $records = [];

            /** 참이면 기록 대신 예외(로그 기록 실패 흉내) */
            public static bool $fail = false;

            public static function warning(mixed $message = null, mixed $context = []): void
            {
                if (self::$fail) {
                    throw new \RuntimeException('가짜 로그 실패');
                }
                self::$records[] = ['warning', $message, $context];
            }

            public static function error(mixed $message = null, mixed $context = []): void
            {
                self::$records[] = ['error', $message, $context];
            }
        }
    }
}

namespace {
    if (! function_exists('e')) {
        function e(mixed $value): string
        {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', true);
        }
    }
}
