<?php

/*
 * For the tests that add to public page answers — the smallest fakes of JSON answers, requests and the bot render
 * signature check (declared only when the core and Laravel are absent). Imitates the answer body string, status and
 * header bag (get, set, all), `getData` and `setData` (rewritten with the same encoding options), and request headers
 * and user. The signature check compares a header value with a fixed test string.
 */

namespace Illuminate\Http {
    if (! class_exists(JsonResponse::class, false)) {
        final class G7bHeaderBag
        {
            /** @param array<string, string> $items */
            public function __construct(private array $items = []) {}

            public function get(string $key, ?string $default = null): ?string
            {
                return $this->items[strtolower($key)] ?? $default;
            }

            public function set(string $key, string $value): void
            {
                $this->items[strtolower($key)] = $value;
            }

            /** @return array<string, string> */
            public function all(): array
            {
                return $this->items;
            }
        }

        /*
         * The same three parts as Laravel: the original value (`original`), the encoded data (`data` — read by
         * `getData()`) and the body sent (`content`). `setData()` changes the first two and then the body, `setJson()`
         * the data and body, `setContent()` the body only.
         */
        class JsonResponse
        {
            public G7bHeaderBag $headers;

            public mixed $original = null;

            protected string $data = '{}';

            private string $content;

            /** @param array<string, string> $headers */
            public function __construct(mixed $data = null, private int $status = 200, array $headers = [], protected int $options = 0)
            {
                $this->headers = new G7bHeaderBag(array_change_key_case($headers));
                $this->original = $data;
                $this->data = (string) json_encode($data, $this->options);
                $this->content = $this->data;
            }

            public function getStatusCode(): int
            {
                return $this->status;
            }

            public function getData(bool $assoc = false): mixed
            {
                return json_decode($this->data, $assoc);
            }

            public function setData(mixed $data): static
            {
                $this->original = $data;
                $this->data = (string) json_encode($data, $this->options);
                $this->content = $this->data;

                return $this;
            }

            public function setJson(string $json): static
            {
                $this->data = $json;
                $this->content = $json;

                return $this;
            }

            public function getOriginalContent(): mixed
            {
                return $this->original;
            }

            public function getContent(): string
            {
                return $this->content;
            }

            /** changes the body bytes only (data and original value stay) */
            public function setContent(?string $content): static
            {
                $this->content = (string) $content;

                return $this;
            }
        }

        class Request
        {
            public G7bHeaderBag $headers;

            /** @param array<string, string> $headers */
            public function __construct(array $headers = [], private mixed $user = null)
            {
                $this->headers = new G7bHeaderBag(array_change_key_case($headers));
            }

            public function user(): mixed
            {
                return $this->user;
            }
        }
    }
}

namespace Illuminate\Validation {
    // validation error with field messages (the page save filter refuses with it)
    if (! class_exists(ValidationException::class, false)) {
        final class ValidationException extends \RuntimeException
        {
            /** @var array<string, list<string>> */
            public array $messages = [];

            /** @param  array<string, list<string>>  $messages */
            public static function withMessages(array $messages): self
            {
                $e = new self('The given data was invalid.');
                $e->messages = $messages;

                return $e;
            }

            /** @return array<string, list<string>> */
            public function errors(): array
            {
                return $this->messages;
            }
        }
    }
}

namespace App\Enums {
    if (! enum_exists(PermissionType::class, false)) {
        enum PermissionType: string
        {
            case Admin = 'admin';
            case User = 'user';
        }
    }
}

namespace App\Seo {
    if (! class_exists(SeoRenderRequest::class, false)) {
        final class SeoRenderRequest
        {
            public const HEADER = 'X-G7-Seo-Render';

            /** test signature (the core uses an app key HMAC) */
            public const TEST_SIGNATURE = 'g7b-test-signature';

            public static function matches(?\Illuminate\Http\Request $request = null): bool
            {
                return $request !== null && $request->headers->get(self::HEADER, '') === self::TEST_SIGNATURE;
            }
        }
    }
}
