<?php

namespace Plugins\G7\Builder\Support;

/**
 * 빌더가 다루는 페이지 키 — 검사는 이 클래스 한 곳에서 한다(저장·조회·관리자 API·공개 API·artisan 공통).
 *
 * - `home`: 홈 화면 구성(0.6.x 와 같음).
 * - `embed-<이름>`(2a): 일반 페이지 본문에 넣을 블록 묶음. `<이름>` 은 영문 소문자·숫자를 하이픈 하나로 이은 1~32자
 *   (앞뒤 하이픈·연속 하이픈 없음). 대문자·공백·인코딩된 글자는 바꿔 주지 않고 거부한다.
 *
 * 키 전체는 표 칸(`page_key` 40자)·캐시 키·주소에 그대로 쓴다(`embed-` 6 + 이름 32 = 38).
 */
final class PageKeys
{
    public const HOME = 'home';

    /** @var list<string> 0.6.x 의 허용 목록(홈 하나) — {@see isAllowed()} */
    public const ALLOWED = [self::HOME];

    public const EMBED_PREFIX = 'embed-';

    public const NAME_MAX = 32;

    /**
     * 라우트 제약 — 모양만 거른다(대문자·다른 접두·33자 이상은 라우트가 맞지 않아 404). 하이픈 규칙은 {@see isValid()}.
     */
    public const ROUTE_PATTERN = 'home|embed-[a-z0-9-]{1,32}';

    private const NAME_RULE = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    /**
     * 0.6.x 와 같은 판정 — 홈만. 묶음을 아직 받지 않는 경로가 쓴다.
     */
    public static function isAllowed(mixed $key): bool
    {
        return is_string($key) && in_array($key, self::ALLOWED, true);
    }

    public static function isHome(mixed $key): bool
    {
        return $key === self::HOME;
    }

    /** 홈 또는 형식이 맞는 묶음 키(묶음이 있는지는 보지 않는다 — {@see PageAccess}) */
    public static function isValid(mixed $key): bool
    {
        return self::isHome($key) || self::isEmbed($key);
    }

    public static function isEmbed(mixed $key): bool
    {
        return is_string($key)
            && str_starts_with($key, self::EMBED_PREFIX)
            && self::isValidName(substr($key, strlen(self::EMBED_PREFIX)));
    }

    public static function isValidName(mixed $name): bool
    {
        return is_string($name)
            && $name !== ''
            && strlen($name) <= self::NAME_MAX
            && preg_match(self::NAME_RULE, $name) === 1;
    }

    /** 이름 → 키(형식이 틀리면 null) */
    public static function embedKey(mixed $name): ?string
    {
        return self::isValidName($name) ? self::EMBED_PREFIX.$name : null;
    }

    /** 키 → 이름(묶음 키가 아니면 null) */
    public static function name(mixed $key): ?string
    {
        return self::isEmbed($key) ? substr($key, strlen(self::EMBED_PREFIX)) : null;
    }

    /** 본문에 넣는 코드(주 문법, 설계 D-05) — 묶음 키가 아니면 null */
    public static function code(mixed $key): ?string
    {
        $name = self::name($key);

        return $name === null ? null : '[빌더페이지내용:'.$name.']';
    }
}
