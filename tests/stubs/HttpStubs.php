<?php

/*
 * 2b 페이지 공개 응답 덧붙이기 시험용 — JSON 응답·요청·봇 렌더 서명 판정의 최소 가짜(코어·Laravel 이 없을 때만 선언).
 * 흉내 내는 것: 응답 본문 문자열·상태·머리글 묶음(get·set·all), `getData`·`setData`(같은 인코딩 옵션으로 다시 씀),
 * 요청 머리글·사용자. 서명 판정은 머리글 값이 시험용 고정 문자열과 같은지로 본다.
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

        class JsonResponse
        {
            public G7bHeaderBag $headers;

            private string $content;

            /** @param array<string, string> $headers */
            public function __construct(mixed $data = null, private int $status = 200, array $headers = [], private int $options = 0)
            {
                $this->headers = new G7bHeaderBag(array_change_key_case($headers));
                $this->content = (string) json_encode($data, $this->options);
            }

            public function getStatusCode(): int
            {
                return $this->status;
            }

            public function getData(bool $assoc = false): mixed
            {
                return json_decode($this->content, $assoc);
            }

            public function setData(mixed $data): static
            {
                $this->content = (string) json_encode($data, $this->options);

                return $this;
            }

            public function getContent(): string
            {
                return $this->content;
            }

            /** 2c: 본문 바이트를 그대로 둔다(덧붙이기 실패 때 원래 본문으로 되돌리는 시험) */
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

            /** 시험용 서명(코어는 앱 키 HMAC) */
            public const TEST_SIGNATURE = 'g7b-test-signature';

            public static function matches(?\Illuminate\Http\Request $request = null): bool
            {
                return $request !== null && $request->headers->get(self::HEADER, '') === self::TEST_SIGNATURE;
            }
        }
    }
}
