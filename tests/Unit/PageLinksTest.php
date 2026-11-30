<?php

use Plugins\G7\Builder\Support\PageGateway;
use Plugins\G7\Builder\Support\PageLinks;

/*
 * Linking templates to pages through a fake core page module: page edit right, HTML pages only, every non-empty
 * locale, nothing saved when a locale would not be recognised, unlink refuses a changed code, one core save per
 * operation. The builder permission sits on the admin route group (checked at the end).
 */

final class G7bFakePages implements PageGateway
{
    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    /** @var list<array{0: int, 1: mixed}> */
    public array $saves = [];

    public bool $up = true;

    public bool $throw = false;

    public function available(): bool
    {
        return $this->up;
    }

    /** @var list<array{0: int, 1: int}> */
    public array $reads = [];

    public function pages(int $limit, int $afterId = 0): array
    {
        $this->reads[] = [$limit, $afterId];
        $rows = $this->rows;
        ksort($rows);

        return array_slice(array_values(array_filter($rows, static fn (array $r): bool => $r['id'] > $afterId)), 0, $limit);
    }

    public function find(int $id): ?array
    {
        return $this->rows[$id] ?? null;
    }

    public function saveContent(int $id, array|string $content): int
    {
        if ($this->throw) {
            throw new RuntimeException('db');
        }
        $this->saves[] = [$id, $content];
        $this->rows[$id]['content'] = $content;
        $this->rows[$id]['version'] = ($this->rows[$id]['version'] ?? 1) + 1;

        return $this->rows[$id]['version'];
    }
}

function g7b_pl_kit(array $override = []): array
{
    $g = new G7bFakePages;
    $g->rows[9] = $override + ['id' => 9, 'slug' => 'builder-link-a', 'title' => 'A', 'mode' => 'html', 'can_update' => true, 'version' => 1,
        'content' => ['ko' => '<p>한국어</p>', 'en' => '<p>English</p>', 'ja' => '', 'zh' => null]];

    return [$g, new PageLinks($g)];
}

T::case('연결 — 본문이 있는 언어마다 맨 끝에, 빈 언어는 건너뜀(저장 값 그대로), 코어 저장 1회', function (): void {
    [$g, $links] = g7b_pl_kit();
    $r = $links->link('embed-demo', 9, 'end');
    T::same([true, null, 2], [$r['ok'], $r['error'], $r['version']], '연결·새 판');
    T::same(1, count($g->saves), '저장 1회');
    $c = $g->saves[0][1];
    T::same('<p>한국어</p><p>[빌더페이지내용:demo]</p>', $c['ko'] ?? null, 'ko 맨 끝');
    T::same('<p>English</p><p>[빌더페이지내용:demo]</p>', $c['en'] ?? null, 'en 맨 끝');
    T::same(['', true, null], [$c['ja'] ?? 'x', array_key_exists('zh', $c), $c['zh']], '빈 언어 그대로(빈 문자열·null)');
    T::same(['ja', 'zh'], $r['skipped'], '건너뛴 언어');
    $r2 = $links->link('embed-demo', 9, 'end');
    T::same([false, 'already_linked', 1], [$r2['ok'], $r2['error'], count($g->saves)], '다시 연결 → 이미 연결, 저장 없음');
});

T::case('연결 — 맨 앞, 옛 문자열 본문', function (): void {
    [$g, $links] = g7b_pl_kit(['content' => '<p>옛 본문</p>']);
    T::true($links->link('embed-demo', 9, 'start')['ok'], '연결');
    T::same('<p>[빌더페이지내용:demo]</p><p>옛 본문</p>', $g->saves[0][1], '문자열 그대로 맨 앞');
});

T::case('연결 거부 — 저장 0: 수정 권한 없음·글자 페이지·모듈 없음·없는 페이지·홈·빈 본문·인식 실패', function (): void {
    $cases = [
        ['forbidden', ['can_update' => false], 'embed-demo', 9],
        ['text_page', ['mode' => 'text'], 'embed-demo', 9],
        ['page_not_found', [], 'embed-demo', 99],
        ['home_not_linkable', [], 'home', 9],
        ['no_body', ['content' => ['ko' => '', 'en' => '  ']], 'embed-demo', 9],
        ['unrecognized', ['content' => ['ko' => '<p>좋음</p>', 'en' => '<div>닫히지 않음']], 'embed-demo', 9],
    ];
    foreach ($cases as [$error, $over, $key, $id]) {
        [$g, $links] = g7b_pl_kit($over);
        $r = $links->link($key, $id, 'end');
        T::same([false, $error, 0], [$r['ok'], $r['error'], count($g->saves)], $error.' — 저장 0');
    }
    [$g, $links] = g7b_pl_kit();
    $g->up = false;
    T::same(['page_module_missing', 0], [$links->link('embed-demo', 9, 'end')['error'], count($g->saves)], '페이지 모듈 없음 — 저장 0');
    T::same(['available' => false, 'truncated' => false, 'pages' => []], $links->overview(), '목록도 끔');
});

T::case('해제 거부 — 글자 페이지도 연결과 같은 규칙', function (): void {
    [$g, $links] = g7b_pl_kit(['mode' => 'text', 'content' => ['ko' => '<p>[빌더페이지내용:demo]</p>']]);
    T::same(['text_page', 0], [$links->unlink('embed-demo', 9)['error'], count($g->saves)], '글자 페이지 — 저장 0');
});

T::case('해제 — 그 코드 문단만 지운 새 판, 꼴 바뀜은 안내만(저장 0), 없음', function (): void {
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>본문</p><p>[빌더페이지내용:demo]</p>', 'en' => '<p>[g7-builder:demo]</p><p>body</p>']]);
    $r = $links->unlink('embed-demo', 9);
    T::same([true, 1], [$r['ok'], count($g->saves)], '해제·저장 1회');
    T::same(['ko' => '<p>본문</p>', 'en' => '<p>body</p>'], $g->saves[0][1], '두 언어 모두 그 문단만 빠짐');
    T::same('not_linked', $links->unlink('embed-demo', 9)['error'], '다시 해제 → 없음');
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>[빌더페이지내용:demo] 손으로 덧붙임</p>', 'en' => '<p>[빌더페이지내용:demo]</p>']]);
    $r = $links->unlink('embed-demo', 9);
    T::same([false, 'code_changed', 0], [$r['ok'], $r['error'], count($g->saves)], '한 언어라도 꼴이 바뀌면 아무것도 지우지 않음');
    [$g, $links] = g7b_pl_kit(['can_update' => false, 'content' => ['ko' => '<p>[빌더페이지내용:demo]</p>']]);
    T::same(['forbidden', 0], [$links->unlink('embed-demo', 9)['error'], count($g->saves)], '수정 권한 없으면 해제도 거부');
});

T::case('목록 — 연결할 수 있는 페이지만(고칠 권한 + HTML), 본문 코드 이름, 저장 실패는 save_failed', function (): void {
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>[빌더페이지내용:demo]</p><p>[g7-builder:gone]</p>']]);
    $g->rows[10] = ['id' => 10, 'slug' => 't', 'title' => 'T', 'mode' => 'text', 'can_update' => true, 'content' => ['ko' => 'x']];
    $g->rows[11] = ['id' => 11, 'slug' => 'n', 'title' => '못 고침', 'mode' => 'html', 'can_update' => false, 'content' => ['ko' => '<p>[빌더페이지내용:demo]</p>']];
    $o = $links->overview();
    T::same([true, false], [$o['available'], $o['truncated']], '모듈 있음·상한 안 넘음');
    T::same([[9, true, null, ['demo', 'gone']]],
        array_map(static fn (array $p): array => [$p['id'], $p['linkable'], $p['reason'], $p['codes']], $o['pages']), '고칠 수 없는 페이지·글자 페이지는 목록에 없음');
    T::same(0, substr_count((string) json_encode($o, JSON_UNESCAPED_UNICODE), '못 고침'), '고칠 수 없는 페이지 제목이 응답에 없음');
    [$g, $links] = g7b_pl_kit();
    $g->throw = true;
    T::same('save_failed', $links->link('embed-demo', 9, 'end')['error'], '코어 저장 예외 → save_failed');
});

T::case('템플릿 삭제 「코드도 지움」 — 코드가 든 페이지마다 해제, 못 지운 페이지는 이름으로', function (): void {
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>[빌더페이지내용:demo]</p>']]);
    $g->rows[10] = ['id' => 10, 'slug' => 'b', 'title' => '바뀐 코드', 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => '<p>[빌더페이지내용:demo] 덧붙임</p>']];
    $g->rows[11] = ['id' => 11, 'slug' => 'c', 'title' => '못 고침', 'mode' => 'html', 'can_update' => false, 'content' => ['ko' => '<p>[g7-builder:demo]</p>']];
    $g->rows[12] = ['id' => 12, 'slug' => 'd', 'title' => '다른 템플릿', 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => '<p>[빌더페이지내용:other]</p>']];
    $r = $links->unlinkAll('embed-demo');
    T::same(1, $r['removed'], '지운 페이지 1');
    T::same([['id' => 10, 'title' => '바뀐 코드', 'error' => 'code_changed'], ['id' => 11, 'title' => '못 고침', 'error' => 'forbidden']], $r['failed'], '못 지운 페이지와 이유');
    T::same([9], array_column($g->saves, 0), '저장은 지운 페이지만(다른 템플릿 페이지 손대지 않음)');
    T::same(['removed' => 0, 'failed' => [], 'module_missing' => false, 'truncated' => false], $links->unlinkAll('home'), '홈은 대상 없음');
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>[빌더페이지내용:demo]</p>']]);
    $g->up = false;
    T::same(['removed' => 0, 'failed' => [], 'module_missing' => true, 'truncated' => false], $links->unlinkAll('embed-demo'), '페이지 모듈 없음 — 알림');
});

T::case('모든 페이지를 나눠 읽음 — 상한 500 없음, 안전 상한 넘으면 truncated', function (): void {
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>x</p>']]);
    for ($id = 10; $id <= 620; $id++) {
        $g->rows[$id] = ['id' => $id, 'slug' => 's'.$id, 'title' => 'P'.$id, 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => $id === 620 ? '<p>[빌더페이지내용:demo]</p>' : '<p>x</p>']];
    }
    $o = $links->overview();
    T::same([612, false], [count($o['pages']), $o['truncated']], '612쪽 전부(501번째 이후 포함)');
    T::same([[PageLinks::BATCH, 0], [PageLinks::BATCH, 208], [PageLinks::BATCH, 408], [PageLinks::BATCH, 608]], $g->reads, 'BATCH 씩, 마지막 id 다음부터');
    $r = $links->unlinkAll('embed-demo');
    T::same([1, [620]], [$r['removed'], array_column($g->saves, 0)], '맨 뒤 페이지의 코드도 지움');
    for ($id = 621; $id <= PageLinks::MAX_PAGES + 20; $id++) {
        $g->rows[$id] = ['id' => $id, 'slug' => 's'.$id, 'title' => 'P', 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => '<p>x</p>']];
    }
    $o = $links->overview();
    T::same([PageLinks::MAX_PAGES, true], [count($o['pages']), $o['truncated']], '안전 상한에서 멈추고 알림');
});

T::case('라우트 — 연결 입구 3개는 빌더 권한 관리자 묶음 안, 템플릿 키는 embed- 만, 페이지 id 는 숫자', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/routes/api.php');
    $group = strpos($src, "Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'permission:admin,g7-builder.pages.manage'])->group(function () {");
    T::true($group !== false, '관리자 묶음');
    foreach (["Route::get('links'", "Route::post('pages/{page}/links'", "Route::delete('pages/{page}/links/{pageId}'"] as $route) {
        $at = strpos($src, $route);
        T::true($at !== false && $at > $group, $route.' — 관리자 묶음 안');
    }
    T::same(2, substr_count($src, "'page' => 'embed-[a-z0-9-]{1,32}', 'pageId' => '[0-9]{1,9}'") + substr_count($src, "->where('page', 'embed-[a-z0-9-]{1,32}')\n        ->name('pages.links.store')"), '키·id 제약');
    $gw = (string) file_get_contents(dirname(__DIR__, 2).'/src/Support/CorePageGateway.php');
    T::true(str_contains($gw, "app(PageService::class)->updatePage(\$page, ['content' => \$content])"), '쓰기는 코어 저장 서비스로만');
    T::same(0, preg_match('/DB::(table|update|insert|statement)|->update\(\[|->save\(\)/', $gw), 'DB 직접 쓰기 0');
    T::true(str_contains($gw, "hasPermission(self::UPDATE, PermissionType::Admin)") && str_contains($gw, 'PermissionHelper::checkScopeAccess($page, self::UPDATE, $user)'), '수정 권한 = 코어 관리자 라우트 규칙(권한 + 범위)');
});
