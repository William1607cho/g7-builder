<?php

/*
 * Home golden: whether today's code gives the same bytes as `tests/golden/home.json`, taken from the 0.6.3 code. On a
 * difference the differing top-level keys are named. The fixed data is never edited.
 *
 * 0.9.0 width system: the only allowed changes are "schema version 1 → 2" and "home body width → wide (outer)". Only
 * these two are turned back to the old notation in today's result before the byte comparison (any other difference
 * still fails).
 */

require_once dirname(__DIR__).'/golden/HomeGolden.php';

/**
 * Only the allowed 0.9.0 changes back to the old notation — the version number (layout _meta and schema_version, also
 * inside stored strings), the home width value, width classes (section rows, grid block columns) and the width
 * system marker of the screen data cache keys.
 */
function g7b_golden_090_back(string $json): string
{
    return strtr($json, [
        '"version": 2' => '"version": 1',
        '\\"version\\":2' => '\\"version\\":1',
        '"schema_version": 2' => '"schema_version": 1',
        '"width": "outer"' => '"width": "content"',
        '\\"width\\":\\"outer\\"' => '\\"width\\":\\"content\\"',
        'gbuilder-w gbuilder-w-desk gbuilder-w-outer' => 'gbuilder:w-full',
        'gbuilder-w gbuilder-w-outer' => 'gbuilder:w-full',
        'gbuilder-w gbuilder-w-desk gbuilder-w-full' => 'gbuilder:-mx-8',
        'gbuilder-w gbuilder-w-full' => 'gbuilder:-mx-4',
        // the shape marker in the data key (0.9.0 w5, 1.0.0 w8)
        ':w8:rev:' => ':rev:',
        // full width: square outer boxes of the blocks (landing preset's first section)
        ' gbuilder-sq' => '',
        'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3 gbuilder:@3xl:grid-cols-4' => 'gbuilder:grid-cols-4',
        'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3' => 'gbuilder:grid-cols-3',
        'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2' => 'gbuilder:grid-cols-2',
        'gbuilder:w-full gbuilder:@container' => 'gbuilder:w-full',
    ]);
}

/**
 * 1.0.0 allowed change: the spacer's old height steps are optional, so a saved spacer that came without them no
 * longer gets `height: md, height_mobile: sm` added (screen data is the same — view() reads those when missing). Put them
 * back where the golden spacer (`b3`) is stored: the four admin results (pretty JSON) and the two stored rows (a JSON
 * string). `$count` is how many places were put back (the test checks they are really there).
 */
function g7b_golden_unu14_back(string $json, int &$count): string
{
    $pad = str_repeat(' ', 36);
    $in = str_repeat(' ', 40);
    $pretty = $pad.'"type": "spacer",'."\n".$pad.'"props": {'."\n".$in.'"line": "none",';
    $stored = '\"type\":\"spacer\",\"props\":{\"line\":\"none\"';
    $count = substr_count($json, $pretty) + substr_count($json, $stored);

    return strtr($json, [
        $pretty => $pad.'"type": "spacer",'."\n".$pad.'"props": {'."\n".$in.'"height": "md",'."\n".$in.'"height_mobile": "sm",'."\n".$in.'"line": "none",',
        $stored => '\"type\":\"spacer\",\"props\":{\"height\":\"md\",\"height_mobile\":\"sm\",\"line\":\"none\"',
    ]);
}

/**
 * 1.0.0 allowed changes in block screen data (first picture rule): the loading/priority fields the page
 * builder adds (`img_loading`, `img_priority`, `lead_items`) are taken out, and the provisional box class of an image
 * by address is taken off `img_class`. `$seen` collects what was taken out (so a test can check it is really there).
 *
 * @param  array<string, mixed>  $view
 * @param  array<string, true>  $seen
 * @return array<string, mixed>
 */
function g7b_golden_opt1_back(array $view, array &$seen): array
{
    foreach ($view['sections'] ?? [] as $s => $section) {
        foreach ($section['cols'] ?? [] as $c => $col) {
            foreach ($col['blocks'] ?? [] as $b => $block) {
                foreach (['img_loading', 'img_priority', 'lead_items'] as $k) {
                    if (array_key_exists($k, $block)) {
                        $seen[$k] = true;
                        unset($block[$k]);
                    }
                }
                if (isset($block['img_class']) && str_contains($block['img_class'], ' gbuilder:aspect-[auto_16/9]')) {
                    $seen['img_box'] = true;
                    $block['img_class'] = str_replace(' gbuilder:aspect-[auto_16/9]', '', $block['img_class']);
                }
                $view['sections'][$s]['cols'][$c]['blocks'][$b] = $block;
            }
        }
    }

    return $view;
}

/**
 * 0.10.0 allowed change: the landing preset swaps its coloured text-and-buttons section (s4) for number highlights,
 * questions and an action band (s4–s6), so the last section moves from s5 to s7. Everything else in the preset view
 * must stay byte-identical; the preset view is compared section by section and left out of the whole-file hash.
 *
 * @return array{0: string, 1: string} [golden without the preset view, current without the preset view]
 */
function g7b_golden_0100_split(string $want, string $got): array
{
    $w = json_decode($want, true);
    $g = json_decode($got, true);
    // decoding and encoding again loses nothing (same bytes), so the comparisons below are byte comparisons
    T::same($want, json_encode($w, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", '고정 자료 왕복 = 같은 바이트');
    T::same($got, json_encode($g, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", '지금 결과 왕복 = 같은 바이트');
    $wp = $w['public_preset'];
    $seen = [];
    $gp = g7b_golden_opt1_back($g['public_preset'], $seen);
    T::true(isset($seen['img_loading']), 'the allowed change is really there (how a picture by address loads)');
    $enc = static fn (mixed $v): string => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $ws = array_column($wp['sections'], null, 'id');
    $gs = array_column($gp['sections'], null, 'id');
    T::same(['s1', 's2', 's3', 's4', 's5'], array_keys($ws), '고정 자료 랜딩 섹션');
    T::same(['s1', 's2', 's3', 's4', 's5', 's6', 's7'], array_keys($gs), '지금 랜딩 섹션');
    foreach (['s1', 's2', 's3'] as $id) {
        T::same($enc($ws[$id]), $enc($gs[$id]), "랜딩 {$id} 그대로");
    }
    T::same($enc($ws['s5']), strtr($enc($gs['s7']), ['"s7' => '"s5', 'gbuilder-sec-s7' => 'gbuilder-sec-s5']), '랜딩 마지막(새 소식) 그대로, 번호만 s5 → s7');
    $types = static fn (array $s): array => array_merge(...array_map(static fn (array $c): array => array_column($c['blocks'] ?? [], 'type'), $s['cols'] ?? []));
    T::same([['stats'], ['text', 'faq'], ['cta']], [$types($gs['s4']), $types($gs['s5']), $types($gs['s6'])], '새 섹션 블록 종류');
    // the old coloured section is now a band of its own: no section background left in the preset's new sections
    T::same('#312e81', $ws['s4']['vars']['accent'] ?? null, '옛 s4 = 색 섹션');
    T::same(['', '', ''], [$gs['s4']['vars']['accent'] ?? '', $gs['s5']['vars']['accent'] ?? '', $gs['s6']['vars']['accent'] ?? ''], '새 섹션에 섹션 배경 없음(색은 띠 안)');
    $wp['sections'] = $gp['sections'] = [];
    T::same($enc($wp), $enc($gp), '랜딩 화면 데이터의 섹션 밖 칸 그대로');
    unset($w['public_preset'], $g['public_preset']);
    // allowed change: the public preset preview is kept in a short cache — exactly one more key in the store
    $preset = array_values(array_filter($g['cache_store_keys'], static fn (string $k): bool => str_starts_with($k, 'gbuilder:preset:')));
    T::same(1, count($preset), 'preset preview cache key (landing)');
    $g['cache_store_keys'] = array_values(array_filter($g['cache_store_keys'], static fn (string $k): bool => ! str_starts_with($k, 'gbuilder:preset:')));
    // allowed change: a publish also moves the page's pointer epoch on — exactly one epoch key for the golden home
    $epochs = array_values(array_filter($g['cache_store_keys'], static fn (string $k): bool => str_ends_with($k, ':epoch')));
    T::same(['gbuilder:page:home:epoch'], $epochs, 'pointer epoch key (home)');
    $g['cache_store_keys'] = array_values(array_filter($g['cache_store_keys'], static fn (string $k): bool => ! str_ends_with($k, ':epoch')));
    // allowed change: a draft write no longer takes the published pointer away (nothing about the published layout
    // changed), so the pointer of the golden home is still there at the end — exactly one
    $pointer = static fn (string $k): bool => str_ends_with($k, ':current');
    T::same([[], ['gbuilder:page:home:current']], [array_values(array_filter($w['cache_store_keys'], $pointer)), array_values(array_filter($g['cache_store_keys'], $pointer))], 'published pointer kept by draft writes');
    $g['cache_store_keys'] = array_values(array_filter($g['cache_store_keys'], static fn (string $k): bool => ! $pointer($k)));

    return [$enc($w), $enc($g)];
}

T::case('2a 5-6 홈 골든 — 공개·관리자 서비스 결과와 캐시 키가 0.6.3 과 같은 바이트(0.9.0·0.10.0 허용 변화 빼고)', function (): void {
    $want = (string) file_get_contents(dirname(__DIR__).'/golden/home.json');
    $now = g7b_home_golden_json();
    $spacers = 0;
    [$want, $got] = g7b_golden_0100_split($want, g7b_golden_unu14_back(g7b_golden_090_back($now), $spacers));
    T::same(6, $spacers, '허용 변화가 실제로 있음(관리자 결과 4·저장 줄 2 — 간격 블록 옛 높이 단계를 더하지 않음)');
    T::same(hash('sha256', $want), hash('sha256', $got), '홈 골든 sha256(랜딩 화면 데이터 빼고)');
    T::true($now !== $got, '허용 변화가 실제로 있음(판 2·와이드)');
    T::true(str_contains($now, '"width": "outer"') && ! str_contains($now, '"width": "content"'), '홈 구성의 본문 폭은 모두 와이드로');
    // the back-mapping hides the meaning change of full (frame width → window width) — state it explicitly
    T::true(str_contains($now, '"row_desktop_class": "gbuilder-w gbuilder-w-desk gbuilder-w-full gbuilder:py-4"'), '랜딩 프리셋 전체 폭 = 창 너비 클래스(뜻이 바뀐 줄)');
    T::same(false, str_contains($now, 'gbuilder-in'), '전체 폭 안쪽 폭 클래스 없음(블록도 창 끝까지)');
    T::true(str_contains($now, ' gbuilder-sq'), '전체 폭 블록 사각 표식(되돌림 목록에 넣은 허용 변화가 실제로 있음)');
    T::same(false, str_contains($now, 'gbuilder:-mx-'), '옛 바깥 틀 폭 클래스 없음');

    if ($want !== $got) {
        $w = json_decode($want, true) ?? [];
        $g = json_decode($got, true) ?? [];
        $diff = [];
        foreach (array_unique([...array_keys($w), ...array_keys($g)]) as $k) {
            if (($w[$k] ?? null) !== ($g[$k] ?? null)) {
                $diff[] = $k;
            }
        }
        T::same([], $diff, '다른 칸');
    }
});
