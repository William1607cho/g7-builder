<?php

/*
 * 코어 봇 화면 식 평가기(App\Seo\ExpressionEvaluator)를 앱 부팅 없이 읽기 위한 최소 대역.
 * 평가기 원본은 시험 컨테이너에 읽기 전용으로 마운트한다(/core/ExpressionEvaluator.php·/core/PipeRegistry.php).
 * 평가기가 경로 해석에 쓰는 Arr::get 과 다국어 값 고르기만 흉내 낸다 — 이 시험이 쓰는 식은 번역·파이프를 부르지 않는다.
 */

namespace Illuminate\Support {
    if (! class_exists(Arr::class, false)) {
        final class Arr
        {
            public static function get(mixed $array, mixed $key, mixed $default = null): mixed
            {
                foreach (explode('.', (string) $key) as $part) {
                    if (! is_array($array) || ! array_key_exists($part, $array)) {
                        return $default;
                    }
                    $array = $array[$part];
                }

                return $array;
            }
        }
    }
}

namespace App\Support {
    if (! class_exists(LocalizedValue::class, false)) {
        final class LocalizedValue
        {
            /** @param  array<mixed>  $value */
            public static function pick(array $value, bool $anyAsLast = true): mixed
            {
                if (array_key_exists('ko', $value) || array_key_exists('en', $value)) {
                    return $value['ko'] ?? $value['en'];
                }

                return null;
            }
        }
    }
}
