<?php

use Illuminate\Support\Facades\Cache;
use Plugins\G7\Builder\Data\Audience;

/*
 * What the post list blocks (recent, popular, news ticker, gallery, webzine) show of a secret post when drawn with
 * admin permission ranges. Post 22 of the fake core (BoardCoreStubs) is a secret post with a thumbnail. Uses the
 * BotLoggedInTest helpers.
 * Result: for everyone (guest, member, operator, admin, bot) the title only — no summary, thumbnail or excerpt. A
 * confirming test; no behaviour changed.
 */

/** block id => the post 22 item (null when absent) */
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
            // a signed-in bot only reads the g slot that guests filled — fill it first as a guest bot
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
