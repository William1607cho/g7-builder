<?php

namespace Plugins\G7\Builder\Support;

/**
 * 묶음 이름(키) 변경 시도 판정(2a, 명령서 5-2) — 순수 함수.
 *
 * 이름은 만든 뒤 바꿀 수 없다(페이지 버전 이력의 옛 본문 속 코드 `[빌더페이지내용:<이름>]` 를 지키려고). 관리자 API 에는 이름을 바꾸는 입구가
 * 없고, 저장·표시 이름 요청 본문에 주소와 **다른** 키·이름(`page`·`page_key`·`key`·`name`)이 들어 있으면 거부한다.
 * 같은 값이 들어 있는 것은 거부하지 않는다(바꾸려는 것이 아니다). 판정할 수 없는 값(문자열이 아님)은 거부 쪽.
 */
final class RenameGuard
{
    /** @var list<string> 키를 담는 칸 */
    public const KEY_FIELDS = ['page', 'page_key', 'key'];

    /** 이름을 담는 칸 */
    public const NAME_FIELD = 'name';

    /**
     * @param  array<mixed>  $body  요청 입력
     */
    public static function attempted(array $body, string $pageKey): bool
    {
        foreach (self::KEY_FIELDS as $field) {
            if (array_key_exists($field, $body) && $body[$field] !== $pageKey) {
                return true;
            }
        }

        if (array_key_exists(self::NAME_FIELD, $body)) {
            $name = PageKeys::name($pageKey);

            return $name === null || $body[self::NAME_FIELD] !== $name;
        }

        return false;
    }
}
