<?php

namespace Plugins\G7\Builder\Schema;

use Plugins\G7\Builder\Support\PageKeys;

/**
 * 표시 맥락(0.8.0) — 홈이 아닌 빌더 템플릿(`embed-<이름>`)은 일반 페이지 본문 안에 들어간다. 순수 함수.
 *
 * - 섹션 폭 「전체」(full)는 본문 밖으로 넓히는 값이라 템플릿에서는 쓰지 않는다:
 *   사용자가 저장하면 거부({@see fullWidthErrors()}), 자동 경로(프리셋 적용·이력 되돌리기)는 본문 폭으로 바꾼다
 *   ({@see contentWidthOnly()}). 이미 저장된 값은 화면 데이터에서 본문 폭으로 그린다(`PageViewBuilder`).
 * - 히어로 제목은 템플릿에서 h2 로 그린다(페이지 제목 h1 과 겹치지 않게) — `PageViewBuilder`.
 * 홈은 바뀌지 않는다.
 */
final class DisplayContext
{
    public const FULL_WIDTH_ERROR = '홈이 아닌 템플릿에서는 폭 「전체」를 쓸 수 없습니다 — 「본문 폭」으로 바꿔 저장하세요.';

    /**
     * 폭 「전체」 섹션의 위치별 거부 문구(정제기와 같은 `s<번호>:` 표기). 홈이면 빈 목록.
     *
     * @param  array<string, mixed>  $config  정제된 구성
     * @return list<string>
     */
    public static function fullWidthErrors(string $pageKey, array $config): array
    {
        if (! PageKeys::isEmbed($pageKey)) {
            return [];
        }

        $errors = [];

        foreach ($config['sections'] ?? [] as $i => $section) {
            if (is_array($section) && ($section['settings']['width'] ?? null) === 'full') {
                $errors[] = 's'.($i + 1).': '.self::FULL_WIDTH_ERROR;
            }
        }

        return $errors;
    }

    /**
     * 템플릿이면 폭 「전체」를 본문 폭으로 바꾼 구성. 홈이면 그대로.
     *
     * @param  array<string, mixed>  $config  정제된 구성
     * @return array<string, mixed>
     */
    public static function contentWidthOnly(string $pageKey, array $config): array
    {
        if (! PageKeys::isEmbed($pageKey) || ! is_array($config['sections'] ?? null)) {
            return $config;
        }

        foreach ($config['sections'] as $i => $section) {
            if (is_array($section) && ($section['settings']['width'] ?? null) === 'full') {
                $config['sections'][$i]['settings']['width'] = SectionSettings::DEFAULT_WIDTH;
            }
        }

        return $config;
    }
}
