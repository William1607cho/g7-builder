<?php

namespace Plugins\G7\Builder\Embed;

use Plugins\G7\Builder\Support\PageKeys;

/**
 * 일반 페이지 본문 속 묶음 코드 인식·분할 — 순수 함수(DB·요청·프레임워크 없음).
 *
 * 입력은 본문 HTML 문자열, 출력은 조각 목록이다. 조각은 차례대로
 * `['type' => 'html', 'html' => <원문 바이트 그대로>]` 또는 `['type' => 'bundle', 'name' => <이름>]` 이다.
 *
 * 인식 규칙(안전 쪽 — 확실한 것만 인식하고 나머지는 글자 그대로 남긴다):
 * - 본문 **최상위** 요소인 속성 없는 `<p>` 하나에 코드 하나만 들었을 때만 인식한다. 문법은
 *   `[빌더페이지내용:이름]`(주)·`[g7-builder:이름]`(별칭)이고, 이름은 {@see PageKeys::isValidName()} 규칙이다.
 * - 코드 앞뒤의 공백·탭·줄바꿈·`&nbsp;`·U+00A0 은 허용한다(편집기가 빈칸을 `&nbsp;` 로 저장한다).
 * - 문단 안에 다른 글자·요소(`<br>` 포함)·주석이 있거나, 중첩 요소(표·목록·인용 등) 안이거나, 속성 값 안이면 인식하지 않는다.
 * - 본문 구조를 끝까지 확실히 읽지 못하면(닫히지 않은 태그·주석, 짝이 맞지 않는 닫는 태그) 하나도 인식하지 않는다.
 * - 한 본문에서 {@see MAX_CODES} 개까지 인식한다(같은 이름 반복 허용). 넘친 코드는 글자 그대로 남는다.
 *
 * 분할은 원문의 **바이트 위치**로 자른다 — HTML 조각을 고치거나 다시 직렬화하지 않는다. 그래서 모든 `html` 조각을 이으면
 * 코드 문단을 뺀 원문과 바이트가 같다. 빈 `html` 조각은 내지 않는다.
 */
final class BodySplitter
{
    public const MAX_CODES = 20;

    /** 코드 꼴 — 이름 모양만 거르고 하이픈 규칙은 {@see PageKeys::isValidName()} 으로 한 번 더 본다 */
    private const CODE_RULE = '/^\[(?:빌더페이지내용|g7-builder):([a-z0-9-]{1,32})\]$/D';

    /** 내용을 따로 읽는 요소(그 안의 `<` 는 태그가 아니다) */
    private const RAW_TEXT = ['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes', 'noscript', 'plaintext'];

    /** 닫는 태그가 없는 요소 */
    private const VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr', 'param', 'keygen'];

    /**
     * @return list<array{type: string, html?: string, name?: string}>|null 코드가 하나도 없거나 구조를 확실히 읽지 못하면 null
     */
    public static function split(string $html): ?array
    {
        $codes = self::codeParagraphs($html);

        if ($codes === null || $codes === []) {
            return null;
        }

        $segments = [];
        $cursor = 0;

        foreach ($codes as [$start, $end, $name]) {
            if ($start > $cursor) {
                $segments[] = ['type' => 'html', 'html' => substr($html, $cursor, $start - $cursor)];
            }
            $segments[] = ['type' => 'bundle', 'name' => $name];
            $cursor = $end;
        }

        if ($cursor < strlen($html)) {
            $segments[] = ['type' => 'html', 'html' => substr($html, $cursor)];
        }

        return $segments;
    }

    /**
     * 최상위 코드 문단의 바이트 구간 — `[시작, 끝(배타), 이름]` 목록. 구조를 확실히 읽지 못하면 null.
     *
     * @return list<array{0: int, 1: int, 2: string}>|null
     */
    public static function codeParagraphs(string $html): ?array
    {
        $len = strlen($html);
        $stack = [];
        $found = [];
        $i = 0;

        while ($i < $len) {
            $lt = strpos($html, '<', $i);
            if ($lt === false) {
                break;
            }
            $i = $lt;

            $skip = self::markupEnd($html, $i);
            if ($skip === false) {
                return null;
            }
            if ($skip !== null) {
                $i = $skip;

                continue;
            }

            if (preg_match('/\G<\/([A-Za-z][A-Za-z0-9-]*)\s*>/A', $html, $m, 0, $i) === 1) {
                $name = strtolower($m[1]);
                if ($stack === [] || array_pop($stack) !== $name) {
                    return null;
                }
                $i += strlen($m[0]);

                continue;
            }

            if (preg_match('/\G<([A-Za-z][A-Za-z0-9-]*)/A', $html, $m, 0, $i) === 1) {
                $next = self::openTag($html, $i, strtolower($m[1]), strlen($m[0]), $stack, $found);
                if ($next === null) {
                    return null;
                }
                $i = $next;

                continue;
            }

            // 태그가 아닌 `<`(글자)
            $i++;
        }

        return $stack === [] ? $found : null;
    }

    /**
     * 주석(`<!-- … -->`)·선언(`<!…>`·`<?…>`)의 끝 바로 뒤 위치. 해당 없으면 null, 닫히지 않으면 false.
     */
    private static function markupEnd(string $html, int $at): int|false|null
    {
        if (substr_compare($html, '<!--', $at, 4) === 0) {
            $close = strpos($html, '-->', $at + 4);

            return $close === false ? false : $close + 3;
        }

        $next = $html[$at + 1] ?? '';
        if ($next !== '!' && $next !== '?') {
            return null;
        }
        $close = strpos($html, '>', $at);

        return $close === false ? false : $close + 1;
    }

    /**
     * 여는 태그 하나를 읽는다 — 최상위 코드 문단이면 구간을 더하고, 아니면 깊이를 맞춘다. 다음 읽을 위치(구조를 못 읽으면 null).
     *
     * @param  list<string>  $stack  열린 요소 이름
     * @param  list<array{0: int, 1: int, 2: string}>  $found  찾은 코드 문단
     */
    private static function openTag(string $html, int $at, string $name, int $nameLen, array &$stack, array &$found): ?int
    {
        $tagEnd = self::tagEnd($html, $at + $nameLen);
        if ($tagEnd === null) {
            return null;
        }

        if ($stack === [] && $name === 'p' && $tagEnd === $at + 3 && count($found) < self::MAX_CODES) {
            $code = self::codeAt($html, $tagEnd);
            if ($code !== null) {
                $found[] = [$at, $code[0], $code[1]];

                return $code[0];
            }
        }

        if (in_array($name, self::RAW_TEXT, true)) {
            // 내용은 건너뛰고 닫는 태그 앞에서 멈춘다(닫는 태그는 바깥 고리가 짝을 맞춘다)
            $close = stripos($html, '</'.$name, $tagEnd);
            if ($close === false) {
                return null;
            }
            $stack[] = $name;

            return $close;
        }

        if ($html[$tagEnd - 2] !== '/' && ! in_array($name, self::VOID, true)) {
            $stack[] = $name;
        }

        return $tagEnd;
    }

    /**
     * 여는 태그 `>` 바로 뒤 위치 — 따옴표 속 `>` 는 건너뛴다. 닫히지 않으면 null.
     */
    private static function tagEnd(string $html, int $from): ?int
    {
        $len = strlen($html);
        $quote = null;

        for ($j = $from; $j < $len; $j++) {
            $ch = $html[$j];
            if ($quote !== null) {
                if ($ch === $quote) {
                    $quote = null;
                }

                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;

                continue;
            }
            if ($ch === '>') {
                return $j + 1;
            }
        }

        return null;
    }

    /**
     * `<p>` 바로 뒤에서 코드 문단인지 — 맞으면 [`</p>` 뒤 위치, 이름], 아니면 null.
     *
     * @return array{0: int, 1: string}|null
     */
    private static function codeAt(string $html, int $from): ?array
    {
        $lt = strpos($html, '<', $from);
        if ($lt === false || substr_compare($html, '</p>', $lt, 4) !== 0) {
            return null;
        }

        $inner = self::trimSpace(substr($html, $from, $lt - $from));
        if (preg_match(self::CODE_RULE, $inner, $m) !== 1 || ! PageKeys::isValidName($m[1])) {
            return null;
        }

        return [$lt + 4, $m[1]];
    }

    /** 앞뒤의 공백·탭·줄바꿈·`&nbsp;`·U+00A0 을 걷는다(가운데는 건드리지 않는다) */
    private static function trimSpace(string $text): string
    {
        return (string) preg_replace('/^(?:[ \t\r\n]|&nbsp;|\x{00A0})+|(?:[ \t\r\n]|&nbsp;|\x{00A0})+$/u', '', $text);
    }
}
