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

    /** Reading the pages after this id fails */
    public ?int $throwAfter = null;

    public function available(): bool
    {
        return $this->up;
    }

    /** @var list<array{0: int, 1: int}> */
    public array $reads = [];

    public function pages(int $limit, int $afterId = 0): array
    {
        $this->reads[] = [$limit, $afterId];
        if ($this->throwAfter !== null && $afterId >= $this->throwAfter) {
            throw new RuntimeException('db');
        }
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

    /** @var array<int, list<array{at: int, content: array<string, string>|string}>> newest first */
    public array $history = [];

    /** @var list<array{0: int, 1: int, 2: int}> */
    public array $versionReads = [];

    public function versions(int $id, int $limit, int $offset = 0): array
    {
        $this->versionReads[] = [$id, $limit, $offset];

        return array_slice($this->history[$id] ?? [], $offset, $limit);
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
    T::same([true, true, 1], [$r2['ok'], $r2['already'] ?? false, count($g->saves)], 'link again: already linked, answered as linked, no save');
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
    T::same([[9, true, ['demo', 'gone']]],
        array_map(static fn (array $p): array => [$p['id'], $p['linkable'], $p['codes']], $o['pages']), '고칠 수 없는 페이지·글자 페이지는 목록에 없음');
    T::same(0, substr_count((string) json_encode($o, JSON_UNESCAPED_UNICODE), '못 고침'), '고칠 수 없는 페이지 제목이 응답에 없음');
    [$g, $links] = g7b_pl_kit();
    $g->throw = true;
    T::same('save_failed', $links->link('embed-demo', 9, 'end')['error'], '코어 저장 예외 → save_failed');
});

/** Pages of the overview that are the first linked one of a template: [page id => template names] */
function g7b_pl_first(array $overview): array
{
    $out = [];
    foreach ($overview['pages'] as $p) {
        if ($p['first'] !== []) {
            $out[$p['id']] = $p['first'];
        }
    }

    return $out;
}

T::case('먼저 연결된 페이지 — 연결 0·1·2개, 기준은 코드가 본문에 들어온 판의 저장 시각(페이지 번호가 아님)', function (): void {
    $code = '<p>[빌더페이지내용:demo]</p>';
    $page = static fn (int $id, string $body): array => ['id' => $id, 'slug' => 's'.$id, 'title' => 'P'.$id, 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => $body]];

    [$g, $links] = g7b_pl_kit();
    T::same([], g7b_pl_first($links->overview()), '연결 0개 — 어느 페이지도 아님');
    T::same([], $g->versionReads, '코드가 없는 페이지의 판 이력은 읽지 않음');

    [$g, $links] = g7b_pl_kit(['content' => ['ko' => $code]]);
    $g->history[9] = [['at' => 500, 'content' => ['ko' => $code]]];
    T::same([9 => ['demo']], g7b_pl_first($links->overview()), '연결 1개 — 그 페이지');
    T::same([], $g->versionReads, '연결이 하나뿐이면 판 이력을 읽지 않음');

    // page 9 was linked later (at 300) than page 12 (at 100): the lower page number does not win
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => $code]]);
    $g->rows[12] = $page(12, $code);
    $g->history[9] = [['at' => 300, 'content' => ['ko' => $code]], ['at' => 50, 'content' => ['ko' => '<p>x</p>']]];
    $g->history[12] = [['at' => 400, 'content' => ['ko' => $code.'<p>more</p>']], ['at' => 100, 'content' => ['ko' => $code]], ['at' => 60, 'content' => ['ko' => '<p>x</p>']]];
    T::same([12 => ['demo']], g7b_pl_first($links->overview()), '연결 2개 — 먼저 연결된 쪽(나중에 다시 저장돼도 처음 들어온 시각)');
    T::same([[9, PageLinks::VERSION_BATCH, 0], [12, PageLinks::VERSION_BATCH, 0]], $g->versionReads, '코드가 든 페이지만, 한 묶음씩 — 끊긴 곳에서 멈춤');

    // unlinked and linked again: the time counts from the last time the code came in
    $g->history[12] = [['at' => 400, 'content' => ['ko' => $code]], ['at' => 350, 'content' => ['ko' => '<p>x</p>']], ['at' => 100, 'content' => ['ko' => $code]]];
    T::same([9 => ['demo']], g7b_pl_first($links->overview()), '해제했다 다시 연결하면 다시 연결한 시각부터');

    // the same time, or no history at all: the lower page number
    $g->history = [];
    T::same([9 => ['demo']], g7b_pl_first($links->overview()), '판 이력이 없으면 페이지 번호가 낮은 쪽');
    $g->history[9] = [['at' => 100, 'content' => ['ko' => $code]]];
    $g->history[12] = [['at' => 100, 'content' => ['ko' => $code]]];
    T::same([9 => ['demo']], g7b_pl_first($links->overview()), '같은 시각이면 페이지 번호가 낮은 쪽');
});

T::case('먼저 연결된 페이지 — 해제하면 남은 연결 기준, 템플릿마다 따로, 옛 문자열 본문·다른 언어의 코드도 읽음', function (): void {
    $code = '<p>[빌더페이지내용:demo]</p>';
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => $code.'<p>[빌더페이지내용:other]</p>']]);
    $g->rows[12] = ['id' => 12, 'slug' => 'd', 'title' => 'D', 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => '<p>x</p>', 'en' => $code]];
    $g->history[9] = [['at' => 300, 'content' => ['ko' => $code.'<p>[빌더페이지내용:other]</p>']], ['at' => 200, 'content' => ['ko' => $code]]];
    $g->history[12] = [['at' => 250, 'content' => ['ko' => '<p>x</p>', 'en' => $code]], ['at' => 100, 'content' => '<p>[g7-builder:demo]</p>']];
    T::same([9 => ['other'], 12 => ['demo']], g7b_pl_first($links->overview()), 'demo 는 12(100 — 옛 문자열 본문·옛 코드 꼴), other 는 9');
    T::true($links->unlink('embed-demo', 12)['ok'], '12 해제');
    $first = g7b_pl_first($links->overview());
    sort($first[9]);
    T::same([9 => ['demo', 'other']], $first, '해제 뒤 — 남은 연결(9) 기준');
    // a page the caller may not edit is not in the list, so it is never the answer
    $g->rows[5] = ['id' => 5, 'slug' => 'n', 'title' => '못 고침', 'mode' => 'html', 'can_update' => false, 'content' => ['ko' => $code]];
    $g->history[5] = [['at' => 1, 'content' => ['ko' => $code]]];
    T::same([9], array_keys(g7b_pl_first($links->overview())), '고칠 수 없는 페이지는 답이 아님');
});

T::case('먼저 연결된 페이지 — 한 목록에서 판 이력을 읽는 페이지 수에 상한', function (): void {
    $code = '<p>[빌더페이지내용:demo]</p>';
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => $code]]);
    $g->history[9] = [['at' => 900, 'content' => ['ko' => $code]]];
    $total = PageLinks::HISTORY_PAGES + 6;
    for ($n = 1; $n < $total; $n++) {
        $id = 100 + $n;
        $g->rows[$id] = ['id' => $id, 'slug' => 's'.$id, 'title' => 'P'.$id, 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => $code]];
        // the later the page in the list, the earlier its link: the earliest of all is past the limit
        $g->history[$id] = [['at' => 800 - $n, 'content' => ['ko' => $code]]];
    }
    $first = g7b_pl_first($links->overview());
    $asked = array_values(array_unique(array_column($g->versionReads, 0)));
    T::same(PageLinks::TEMPLATE_PAGES, count($asked), '한 템플릿에서 판 이력을 읽은 페이지 수 = 템플릿 상한(연결된 페이지는 그보다 많음)');
    T::same([100 + PageLinks::TEMPLATE_PAGES - 1 => ['demo']], $first, '상한 안에서 가장 먼저 연결된 페이지 — 상한 밖 페이지는 때를 모르는 것');

    // a template on two pages keeps its answer although another one is on very many pages before them
    $two = '<p>[빌더페이지내용:two]</p>';
    $g->rows[500] = ['id' => 500, 'slug' => 't1', 'title' => 'T1', 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => $two]];
    $g->rows[501] = ['id' => 501, 'slug' => 't2', 'title' => 'T2', 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => $two]];
    $g->history[500] = [['at' => 700, 'content' => ['ko' => $two]]];
    $g->history[501] = [['at' => 600, 'content' => ['ko' => $two]]];
    $g->versionReads = [];
    $first = g7b_pl_first($links->overview());
    T::same(['two'], $first[501] ?? [], '두 페이지짜리 템플릿은 많은 페이지에 걸린 다른 템플릿 뒤에 있어도 판 이력으로 판정(501 이 먼저)');
    T::same(PageLinks::TEMPLATE_PAGES + 2, count(array_unique(array_column($g->versionReads, 0))), '읽은 페이지 수 = 템플릿 상한 + 2');

    // many templates on two pages each: the whole list reads no more pages than its limit
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>x</p>']]);
    $pairs = intdiv(PageLinks::HISTORY_PAGES, 2) + 3;
    for ($n = 0; $n < $pairs; $n++) {
        $body = '<p>[빌더페이지내용:t'.$n.']</p>';
        foreach ([200 + $n * 2, 201 + $n * 2] as $k => $id) {
            $g->rows[$id] = ['id' => $id, 'slug' => 's'.$id, 'title' => 'P'.$id, 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => $body]];
            $g->history[$id] = [['at' => 900 - $k, 'content' => ['ko' => $body]]];
        }
    }
    $first = g7b_pl_first($links->overview());
    T::same(PageLinks::HISTORY_PAGES, count(array_unique(array_column($g->versionReads, 0))), '목록 전체에서 읽은 페이지 수 = 목록 상한');
    T::same([$pairs, ['t0'], ['t'.($pairs - 1)]], [count($first), $first[201] ?? [], $first[200 + ($pairs - 1) * 2] ?? []], '템플릿마다 답은 하나 — 읽은 쪽은 먼저 연결된 페이지, 못 읽은 쪽은 번호가 낮은 페이지');

    // templates on fewer pages are served first: enough four-page templates to use up the whole list's share come
    // before a two-page one, and the two-page one is still read
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>x</p>']]);
    $groups = intdiv(PageLinks::HISTORY_PAGES, PageLinks::TEMPLATE_PAGES) + 1;
    for ($n = 0; $n < $groups; $n++) {
        $body = '<p>[빌더페이지내용:g'.$n.']</p>';
        for ($k = 0; $k < PageLinks::TEMPLATE_PAGES; $k++) {
            $id = 300 + $n * 10 + $k;
            $g->rows[$id] = ['id' => $id, 'slug' => 's'.$id, 'title' => 'P'.$id, 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => $body]];
            $g->history[$id] = [['at' => 900, 'content' => ['ko' => $body]]];
        }
    }
    $late = '<p>[빌더페이지내용:late]</p>';
    foreach ([800 => 700, 801 => 600] as $id => $at) {
        $g->rows[$id] = ['id' => $id, 'slug' => 's'.$id, 'title' => 'P'.$id, 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => $late]];
        $g->history[$id] = [['at' => $at, 'content' => ['ko' => $late]]];
    }
    T::same(['late'], g7b_pl_first($links->overview())[801] ?? [], '적게 걸린 템플릿부터 — 목록 뒤쪽의 두 페이지짜리도 판 이력으로 판정');
});

T::case('먼저 연결된 페이지 — 읽는 판 수를 넘는 옛 연결은 가장 앞, 때를 알 수 없는 연결은 가장 뒤', function (): void {
    $code = '<p>[빌더페이지내용:demo]</p>';
    $page = static fn (int $id, string $body): array => ['id' => $id, 'slug' => 's'.$id, 'title' => 'P'.$id, 'mode' => 'html', 'can_update' => true, 'content' => ['ko' => $body]];

    // page 12 was linked long ago and saved 60 times since (the code is in every version read); page 9 was linked
    // at 1500, which is before the oldest version read of page 12 (2100) — page 12 is still the first
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => $code]]);
    $g->rows[12] = $page(12, $code);
    $g->history[9] = [['at' => 1500, 'content' => ['ko' => $code]], ['at' => 1400, 'content' => ['ko' => '<p>x</p>']]];
    for ($i = 0; $i < 60; $i++) {
        $g->history[12][] = ['at' => 7000 - $i * 100, 'content' => ['ko' => $code.'<p>'.$i.'</p>']];
    }
    T::same([12 => ['demo']], g7b_pl_first($links->overview()), '읽은 판 전부에 코드가 있으면 그보다 앞 — 자주 고친 페이지가 뒤로 밀리지 않음');
    $reads = array_values(array_filter($g->versionReads, static fn (array $r): bool => $r[0] === 12));
    $peek = array_pop($reads);
    T::same([PageLinks::VERSIONS, [12, PageLinks::VERSION_BATCH, PageLinks::VERSIONS - PageLinks::VERSION_BATCH], [12, 1, PageLinks::VERSIONS]], [array_sum(array_column($reads, 1)), end($reads), $peek], '상한까지만 묶음으로 이어 읽고, 더 옛 판이 있는지 한 판만 확인');

    // exactly as many versions as are read, the code in all of them: the oldest is the page's first version, so
    // its time (2100) is the time of the link — not "before"
    $g->history[12] = array_slice($g->history[12], 0, PageLinks::VERSIONS);
    T::same([9 => ['demo']], g7b_pl_first($links->overview()), '읽은 판이 전부이면(더 옛 판 없음) 가장 옛 판의 시각 그대로 — 1500 이 먼저');
    $g->history[9] = [['at' => 2150, 'content' => ['ko' => $code]]];
    T::same([12 => ['demo']], g7b_pl_first($links->overview()), '같은 경우, 다른 쪽이 2150 이면 2100 이 먼저');
    $g->history[9] = [['at' => 1500, 'content' => ['ko' => $code]], ['at' => 1400, 'content' => ['ko' => '<p>x</p>']]];
    for ($i = PageLinks::VERSIONS; $i < 60; $i++) {
        $g->history[12][] = ['at' => 7000 - $i * 100, 'content' => ['ko' => $code.'<p>'.$i.'</p>']];
    }

    // exactly the number of versions read, the oldest one without the code: a known time, not "before"
    $g->history[12] = array_slice($g->history[12], 0, PageLinks::VERSIONS - 1);
    $g->history[12][] = ['at' => 1600, 'content' => ['ko' => '<p>x</p>']];
    T::same([9 => ['demo']], g7b_pl_first($links->overview()), '상한 안에서 끊기면 그때부터(2200) — 1500 이 먼저');

    // no history, or the newest version without the code: the time is not known, and a known time wins
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => $code]]);
    $g->rows[12] = $page(12, $code);
    $g->history[12] = [['at' => 300, 'content' => ['ko' => $code]]];
    T::same([12 => ['demo']], g7b_pl_first($links->overview()), '판 이력이 없는 페이지(9)는 때를 아는 페이지(12) 뒤 — 번호가 낮아도');
    $g->history[9] = [['at' => 100, 'content' => ['ko' => '<p>x</p>']]];
    T::same([12 => ['demo']], g7b_pl_first($links->overview()), '가장 새 판에 코드가 없으면(본문과 이력이 어긋남) 때를 모르는 것');
    $g->history[9] = [['at' => 0, 'content' => ['ko' => $code]]];
    T::same([12 => ['demo']], g7b_pl_first($links->overview()), '저장 시각이 없는 판은 때를 모르는 것');

    // a version whose body cannot be read still counts when the code text is in it (the link is not cut there)
    $g->history[9] = [['at' => 400, 'content' => ['ko' => $code]], ['at' => 350, 'content' => ['ko' => '<div>닫히지 않음'.$code]], ['at' => 200, 'content' => ['ko' => $code]]];
    T::same([9 => ['demo']], g7b_pl_first($links->overview()), '읽을 수 없는 옛 판은 코드 글자가 있으면 이어진 것(200 이 300 보다 먼저)');
    $g->history[9][1] = ['at' => 350, 'content' => ['ko' => '<div>닫히지 않음']];
    T::same([12 => ['demo']], g7b_pl_first($links->overview()), '코드 글자가 없으면 끊긴 것(400)');
    // readable, the code text is there but not as a code (someone wrote after it): not linked in that version
    $g->history[9][1] = ['at' => 350, 'content' => ['ko' => '<p>[빌더페이지내용:demo] 덧붙임</p>']];
    T::same([12 => ['demo']], g7b_pl_first($links->overview()), '읽을 수 있는데 코드로 인식되지 않으면 끊긴 것(400)');

    // a template name that looks like a number stays a string in the answer
    [$g, $links] = g7b_pl_kit(['content' => ['ko' => '<p>[빌더페이지내용:123]</p><p>[빌더페이지내용:456]</p>']]);
    $g->rows[12] = $page(12, '<p>[빌더페이지내용:123]</p>');
    $g->history[9] = [['at' => 100, 'content' => ['ko' => '<p>[빌더페이지내용:123]</p>']]];
    $g->history[12] = [['at' => 200, 'content' => ['ko' => '<p>[빌더페이지내용:123]</p>']]];
    $p = $links->overview()['pages'][0];
    sort($p['first']);
    T::same([['123', '456'], ['123', '456']], [$p['codes'], $p['first']], '숫자처럼 생긴 이름도 문자열(두 페이지에 걸린 이름·한 페이지뿐인 이름 모두)');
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
    // the template is deleted already: a failure while the pages are read is "not all of them", not a failed delete
    $g->up = true;
    $g->throwAfter = 0;
    T::same(['removed' => 0, 'failed' => [], 'module_missing' => false, 'truncated' => true], $links->unlinkAll('embed-demo'), 'the pages cannot be read');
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
    T::same(2, substr_count($src, "'page' => PageKeys::EMBED_ROUTE_PATTERN, 'pageId' => '[0-9]{1,9}'") + substr_count($src, "->where('page', PageKeys::EMBED_ROUTE_PATTERN)\n        ->name('pages.links.store')"), '키·id 제약');
    $gw = (string) file_get_contents(dirname(__DIR__, 2).'/src/Support/CorePageGateway.php');
    T::true(str_contains($gw, "app(PageService::class)->updatePage(\$page, ['content' => \$content])"), '쓰기는 코어 저장 서비스로만');
    T::same(0, preg_match('/DB::(table|update|insert|statement)|->update\(\[|->save\(\)/', $gw), 'DB 직접 쓰기 0');
    T::true(str_contains($gw, "hasPermission(self::UPDATE, PermissionType::Admin)") && str_contains($gw, 'PermissionHelper::checkScopeAccess($page, self::UPDATE, $user)'), '수정 권한 = 코어 관리자 라우트 규칙(권한 + 범위)');
});
