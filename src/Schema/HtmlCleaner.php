<?php

namespace Plugins\G7\Builder\Schema;

/**
 * HTML 블록 정제 — 코어 `App\Seo\HtmlSanitizer` 에 위임한다(home-widgets HTML 위젯과 같은 정제기).
 * 원본: g7-home-widgets v0.5.0 src/Home/HomeHtml.php(복사·이름공간만 바꿈).
 *
 * 코어 정제기는 브라우저 HtmlContent 의 DOMPurify 설정을 옮긴 것이다: script·style·iframe·svg 등 요소째 제거,
 * on* 속성 제거, javascript: 등 허용 밖 스킴 제거, data: 는 비SVG 이미지만.
 *
 * 정제 시점(명령서 1c 4-2 이중 정제): 저장 때(정제기 칸 종류 `html`) + 읽을 때(게시본 재정제) + 출력 때
 * ({@see \Plugins\G7\Builder\Data\Providers\HtmlData}) 같은 정제기를 다시 지난다. 화면은 엔진 HtmlContent(DOMPurify)를
 * 한 번 더 지난다.
 *
 * 코어 내부 클래스라 사라질 수 있다(core:update 확인 항목). 없으면 빈 문자열을 돌려준다(표시 안 함 — 안전한 쪽).
 */
final class HtmlCleaner
{
    public const MAX_LENGTH = 20000;

    public const SANITIZER = 'App\\Seo\\HtmlSanitizer';

    public static function available(): bool
    {
        return class_exists(self::SANITIZER);
    }

    public static function clean(mixed $html, int $max = self::MAX_LENGTH): string
    {
        if (! is_string($html) || $html === '' || ! self::available()) {
            return '';
        }

        $class = self::SANITIZER;
        $sanitizer = function_exists('app') ? app($class) : new $class;

        return (string) $sanitizer->sanitize(mb_substr($html, 0, max(1, $max)));
    }
}
