<?php

namespace Plugins\G7\Builder\Support;

use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Presets\PresetSlots;

/**
 * 공개 화면이 무엇을 그릴지 — 프리셋 미리보기 / 초안 미리보기 / 게시본(1d-2, 명령서 4-5) — 순수 함수.
 *
 * - `preset` 이 허용 목록 값({@see PresetRegistry::validId()})이면 **프리셋만** 그린다. `draft` 는 무시한다
 *   (초안 내용이 어떤 조합으로도 공개 경로에 나오지 않게).
 * - 허용 목록 밖 값(대소문자·공백·배열·경로 이동·32자 초과)은 `preset` 이 없는 것과 같다 → 1d-1 초안 관문({@see DraftGate}) 그대로.
 * - 설정 없이 늘 열려 있다(비회원·회원·봇 모두 같은 프리셋을 본다 — 프리셋은 사용자와 무관한 파일이다).
 * - Slot numbers `1`–`4` pass too (exact strings only). An overwritten slot is shown only to the builder permission;
 *   everyone else (and bots) gets that slot's bundled default — decided by the caller ({@see PresetPageService}).
 */
final class PreviewGate
{
    /**
     * @param  mixed  $presetFlag  쿼리 `preset` 값(문자열·배열·없음)
     * @param  mixed  $draftFlag  쿼리 `draft` 값
     * @param  object|null  $user  로그인 사용자
     * @param  callable(object): bool  $can  빌더 권한 판정(초안용)
     * @return array{preset: string|null, draft: bool}
     */
    public static function decide(mixed $presetFlag, mixed $draftFlag, ?object $user, callable $can): array
    {
        // a bundled id, or a slot number `1`–`4` (what the slot shows to whom: PresetPageService)
        $preset = PresetRegistry::validId($presetFlag) ?? (PresetSlots::number($presetFlag) !== null && is_string($presetFlag) ? $presetFlag : null);

        if ($preset !== null) {
            return ['preset' => $preset, 'draft' => false];
        }

        return ['preset' => null, 'draft' => DraftGate::serveDraft($draftFlag, $user, $can)];
    }

    /**
     * 원래 쿼리 문자열(`QUERY_STRING`)에서 값을 꺼낸다 — 순수 함수.
     *
     * 프레임워크 전역 미들웨어(TrimStrings)는 `$request->query()` 값의 앞뒤 공백을 지운다. 그 값으로 판정하면 `?preset=landing%20`
     * 이 `landing` 이 되어 「앞뒤 공백 거부」(명령서 4-5)가 지켜지지 않는다(단계 E 실측) → 다듬기 전 원문을 PHP 규칙대로 푼다
     * (`preset[]=` 는 배열, 같은 키가 여럿이면 마지막).
     */
    public static function rawQuery(mixed $queryString, string $key): mixed
    {
        if (! is_string($queryString) || $queryString === '') {
            return null;
        }

        $out = [];
        parse_str($queryString, $out);

        return $out[$key] ?? null;
    }

    /**
     * 원래 JSON 본문에서 값을 꺼낸다(관리자 적용 API — 같은 까닭으로 다듬기 전 값). 객체가 아니면 null.
     */
    public static function rawJson(mixed $body, string $key): mixed
    {
        $doc = is_string($body) && $body !== '' ? json_decode($body, true) : null;

        return is_array($doc) && ! array_is_list($doc) ? ($doc[$key] ?? null) : null;
    }
}
