<?php

namespace Plugins\G7\Builder\Support;

/**
 * 게시본이 바뀐 뒤 캐시를 비우는 계약 — 편집 서비스가 이 계약에만 기대어 단위 테스트에서 가짜로 바꿀 수 있게 한다.
 *
 * 구현은 {@see PageInvalidator} 하나다(데이터 캐시 포인터 + 봇 홈 캐시).
 */
interface Invalidator
{
    /** 게시본이 바뀌었다(게시·게시본 지우기). 데이터 캐시와 봇 홈 캐시를 비운다. */
    public function published(string $pageKey): void;

    /** 초안만 바뀌었다. 게시본 캐시는 그대로 둔다(초안은 캐시하지 않는다). */
    public function draftChanged(string $pageKey): void;
}
