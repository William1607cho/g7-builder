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

        /*
         * Laravel 과 같은 세 칸: 원래 값(`original`), 인코딩한 자료(`data` — `getData()` 가 읽음), 보내는 본문(`content`).
         * `setData()` 는 앞의 둘을 바꾼 뒤 본문을 맞추고, `setJson()` 은 자료와 본문을, `setContent()` 는 본문만 바꾼다.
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

            /** 본문 바이트만 바꾼다(자료·원래 값은 그대로) */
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
