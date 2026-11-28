<?php

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Data\Audience;

/*
 * 1e 명령서 4-6 — 비밀글이 관리자 권한 범위로 그려질 때 글 목록 블록(최근 게시물·인기글·뉴스 티커·갤러리·웹진)에
 * 무엇이 나오는가. 가짜 코어(BoardCoreStubs)의 글 22 가 비밀글(썸네일 있음)이다. BotLoggedInTest 의 도우미를 쓴다.
 * 결론: 누구에게나(비회원·회원·operator·admin·봇) 제목만 — 요약·썸네일·발췌 없음. 동작은 바꾸지 않았다(확인 시험).
 */

/** 블록 id => 글 22 항목(없으면 null) */
function g7b_secret_rows(array $view): array
{
    $out = [];
    foreach ($view['sections'][0]['cols'][0]['blocks'] as $b) {
        $items = $b['items'] ?? [];
        foreach ($b['periods'] ?? [] as $p) {
            $items = [...$items, ...($p['items'] ?? [])];
        }
        $row = null;
        foreach ($items as $it) {
            if (($it['id'] ?? null) === 22) {
                $row = $it;
            }
        }
        $out[$b['id']] = $row;
    }

    return $out;
}

T::case('4-6 비밀글 — 관리자·회원·operator·비회원·봇 모두 제목만(요약·썸네일·발췌 없음)', function (): void {
    foreach ([['admin', Audience::caller()], ['operator', Audience::caller()], ['member', Audience::caller()], [null, Audience::caller()], ['admin', Audience::guest()], [null, Audience::guest()]] as [$role, $aud]) {
        Cache::$store = [];
        G7bCore::reset();
        if ($aud->isGuest() && $role !== null) {
            // 로그인 봇은 비회원이 채운 g 칸만 읽는다 — 먼저 비회원 봇으로 채운다
            g7b_login_fill(null, Audience::guest());
        }
        $rows = g7b_secret_rows(g7b_login_fill($role, $aud));
        $who = ($role ?? '비회원').'/'.$aud->name();
        T::true($rows['r'] !== null && $rows['r']['is_secret'] === true, "{$who}: 최근글에 비밀글 22 는 자물쇠 + 제목");
        T::same(false, array_key_exists('summary', $rows['r']) || array_key_exists('thumbnail', $rows['r']) || array_key_exists('content', $rows['r']), "{$who}: 최근글 항목에 요약·썸네일·본문 칸 없음");
        T::same(null, $rows['k'], "{$who}: 티커는 비밀글 뺌");
        T::same(null, $rows['p'], "{$who}: 인기글(코어 캐시)은 비밀글 뺌");
        T::true($rows['g'] !== null && $rows['g']['thumbnail'] === null && $rows['g']['has_thumbnail'] === false, "{$who}: 갤러리는 썸네일 없음(자물쇠)");
        T::true($rows['w'] !== null && $rows['w']['summary'] === null && $rows['w']['thumbnail'] === null && $rows['w']['fallback_image'] === null, "{$who}: 웹진은 요약·썸네일·대체 이미지 없음");
    }
});
