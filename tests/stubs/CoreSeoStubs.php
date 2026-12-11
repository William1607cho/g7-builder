<?php

/*
 * For HTML block tests — the smallest fakes needed to run the core App\Seo\HtmlSanitizer without the framework.
 *
 * The real cleaner is mounted read-only into the test container (/core/HtmlSanitizer.php — that file of the core's
 * app/Seo). The fakes imitate only what the cleaner calls outside itself:
 * - ContentHtmlPolicy: the default policy (no extra allowed tags, finishing unchanged). The real policy is checked on a
 *   running site.
 * - Log::warning and error: record only (tests look at what reaches the log).
 * - e(): the same escaping as Laravel.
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
    // the log stand-in (one copy, shared with FrameworkStubs)
    require_once __DIR__.'/LogStub.php';
}

namespace {
    if (! function_exists('e')) {
        function e(mixed $value): string
        {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', true);
        }
    }
}
