<?php

require_once __DIR__.'/../stubs/HookListenerInterface.php';

use Plugins\G7\Builder\Listeners\SeoDraftNoindexListener;
use Plugins\G7\Builder\Support\DraftGate;

/** `?draft` 판정 분기 — 권한 판정은 가짜 함수(호출 기록) */
T::case('?draft — 요청 값 판정', function (): void {
    foreach (['1', 1, true] as $yes) {
        T::same(true, DraftGate::requested($yes), '초안 요청: '.var_export($yes, true));
    }

    foreach ([null, '', '0', 0, 'true', 'yes', '01', ' 1', false, [], ['1']] as $no) {
        T::same(false, DraftGate::requested($no), '초안 요청 아님: '.var_export($no, true));
    }
});

T::case('?draft — 비회원·권한 없는 회원은 게시본, 권한 있는 회원만 초안', function (): void {
    $calls = 0;
    $yes = static function (object $u) use (&$calls): bool {
        $calls++;

        return true;
    };
    $no = static function (object $u) use (&$calls): bool {
        $calls++;

        return false;
    };
    $user = new stdClass;

    T::same(false, DraftGate::serveDraft('1', null, $yes), '비회원 → 게시본');
    T::same(0, $calls, '비회원은 권한 판정을 부르지 않음');
    T::same(false, DraftGate::serveDraft(null, $user, $yes), 'draft 없음 → 게시본');
    T::same(false, DraftGate::serveDraft('0', $user, $yes), 'draft=0 → 게시본');
    T::same(0, $calls, '초안 요청이 아니면 판정을 부르지 않음');
    T::same(false, DraftGate::serveDraft('1', $user, $no), '권한 없는 회원(operator 등) → 게시본');
    T::same(true, DraftGate::serveDraft('1', $user, $yes), '권한 있는 회원 → 초안');
    T::same(2, $calls, '회원 + 초안 요청일 때만 판정');
    T::same(false, DraftGate::serveDraft('1', $user, static fn (object $u): bool => (bool) 1 === 'x'), '판정이 true 가 아니면 게시본');
});

T::case('봇 noindex — 홈 + draft 쿼리일 때만', function (): void {
    $base = ['extraHeadTags' => '<link rel="x">'."\n", 'title' => 't'];
    $home = ['layoutName' => 'home'];

    $r = SeoDraftNoindexListener::apply($base, $home, true);
    T::same(1, substr_count($r['extraHeadTags'], 'name="robots" content="noindex, nofollow"'), 'noindex 1개');
    T::true(str_starts_with($r['extraHeadTags'], '<link rel="x">'), '기존 태그 유지');
    T::same($r, SeoDraftNoindexListener::apply($r, $home, true), '두 번 불러도 1개');
    T::same($base, SeoDraftNoindexListener::apply($base, $home, false), 'draft 쿼리 없으면 그대로');
    T::same($base, SeoDraftNoindexListener::apply($base, ['layoutName' => 'board'], true), '홈이 아니면 그대로');
    T::same(SeoDraftNoindexListener::TAG."\n", SeoDraftNoindexListener::apply(['title' => 't'], $home, true)['extraHeadTags'], 'extraHeadTags 가 없어도 붙음');
});
