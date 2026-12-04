<?php

namespace Plugins\G7\Builder\Schema;

/**
 * 링크 주소 검사기(1d-1, 명령서 4-4) — 순수 함수, 빌더에 하나뿐인 구현.
 *
 * 버튼·이미지 링크·히어로 버튼·격자 항목 링크·이미지 주소가 모두 이 클래스를 쓴다. 저장 때(칸 종류 `link`·`image`)와
 * 출력 때(블록 `view()`) 두 번 지난다. 거부한 주소는 빈 값이 된다(빈 값이면 화면은 그 링크·버튼·이미지를 그리지 않는다).
 *
 * 허용(`LINK`): `/` 로 시작하는 사이트 경로(`//` 로 시작하면 거부), `#` 앵커, `https://`·`http://`(호스트 있음), `mailto:`, `tel:`
 * 허용(`IMAGE`): 사이트 경로와 `https://` 만
 * 거부: 그 밖의 모든 체계·상대 주소, 제어 문자(탭·줄바꿈 포함) 하나라도, 역슬래시 하나라도, HTML 엔티티(디코드하면 달라지는 값),
 *       앞뒤 공백을 정리한 뒤 빈 값, 2048자 초과
 *
 * 체계 판정은 정규화한 뒤에 한다: 엔티티를 풀고(여러 겹), 공백·제어 문자를 모두 지우고, 소문자로 바꾼 값으로 본다
 * (브라우저가 주소에서 탭·줄바꿈을 지우고 엔티티를 푸는 것보다 넓게). 정규화 값이 허용 형태가 아니면 거부다.
 */
final class LinkUrl
{
    public const MAX_LENGTH = 2048;

    /** 링크(href) 허용 형태 — `/` 사이트 경로, `#` 앵커, 체계 4개 */
    public const LINK = ['/', '#', 'https', 'http', 'mailto', 'tel'];

    /** 이미지 주소(src) 허용 형태 — 사이트 경로와 https 만 */
    public const IMAGE = ['/', 'https'];

    /** Social links: https and mailto only (no site paths, http, tel or anchors) */
    public const SOCIAL = ['https', 'mailto'];

    /**
     * @param  list<string>  $schemes  허용 형태({@see LINK}·{@see IMAGE})
     * @return string 허용이면 앞뒤 공백을 정리한 원래 값, 거부면 빈 문자열
     */
    public static function clean(mixed $value, array $schemes = self::LINK): string
    {
        if (! is_string($value)) {
            return '';
        }

        $url = trim($value, " \u{00A0}");

        if ($url === '' || mb_strlen($url, 'UTF-8') > self::MAX_LENGTH || ! mb_check_encoding($url, 'UTF-8')) {
            return '';
        }

        // 제어 문자(C0·DEL·C1)와 역슬래시는 어디에 있든 거부한다(`java\tscript:`·`\\evil`·`/\evil`).
        if (preg_match('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\\\\]/u', $url) === 1) {
            return '';
        }

        // HTML 엔티티가 섞인 값은 거부한다(`java&#x09;script:` 등). 엔티티를 쓸 까닭이 없는 칸이다.
        if (self::decode($url) !== $url) {
            return '';
        }

        return self::allowed(self::normalize($url), $schemes) ? $url : '';
    }

    /**
     * 비어 있지 않은 입력이 검사기에서 빈 값이 됐는가(관리자 안내용).
     */
    public static function rejected(mixed $value, array $schemes = self::LINK): bool
    {
        return is_string($value) && trim($value) !== '' && self::clean($value, $schemes) === '';
    }

    /**
     * 판정용 정규화 — 엔티티를 여러 겹 풀고, 공백·제어 문자를 지우고, 소문자로.
     */
    public static function normalize(string $url): string
    {
        $text = self::decode($url);
        $text = (string) preg_replace('/[\s\x{0000}-\x{001F}\x{007F}-\x{009F}\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', '', $text);

        return strtolower($text);
    }

    /**
     * @param  list<string>  $schemes
     */
    private static function allowed(string $n, array $schemes): bool
    {
        if ($n === '' || str_contains($n, '\\')) {
            return false;
        }

        if ($n[0] === '/') {
            return in_array('/', $schemes, true) && ! str_starts_with($n, '//');
        }

        if ($n[0] === '#') {
            return in_array('#', $schemes, true);
        }

        if (preg_match('/^([a-z][a-z0-9+.\-]*):(.*)$/s', $n, $m) !== 1 || ! in_array($m[1], $schemes, true)) {
            return false;
        }

        return match ($m[1]) {
            // 호스트 부분(`//` 뒤 첫 `/`·`?`·`#` 앞까지)이 비어 있지 않고 사용자 정보(`@`)가 없어야 한다
            'http', 'https' => preg_match('#^//([^/?\#]+)#', $m[2], $h) === 1 && ! str_contains($h[1], '@'),
            'mailto' => preg_match('/^[^\s@]+@[^\s@]+$/', $m[2]) === 1,
            'tel' => preg_match('/^\+?[0-9][0-9\-().]{0,30}$/', $m[2]) === 1,
            default => false,
        };
    }

    private static function decode(string $text): string
    {
        for ($i = 0; $i < 4; $i++) {
            $next = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($next === $text) {
                break;
            }
            $text = $next;
        }

        return $text;
    }
}
