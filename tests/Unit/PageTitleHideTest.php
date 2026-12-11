<?php

use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Schema\TemplateOptions;
use Plugins\G7\Builder\View\PageCache;
use Plugins\G7\Builder\View\PageViewBuilder;

/*
 * 0.9.0 template option "hide the title of linked pages" (`options.hide_page_title`, on by default):
 * - stored only when given (layouts without it keep their exact stored form and read as "on")
 * - a template drawn inside a general page marks each of its section rows (`gbuilder-ht`) while the option is on;
 *   home never gets the mark
 * - builder CSS: the page card that holds a marked section hides the title row visually (the h1 stays in the document
 *   — no display:none on it), drops the version badge and the published date, and keeps the edit button at the top right
 */

function g7b_ht_doc(?array $options, string $width = 'content', bool $hideMobile = false): array
{
    $doc = ['_meta' => ['version' => 2], 'sections' => [
        ['id' => 's1', 'settings' => ['width' => $width, 'hide_mobile' => $hideMobile], 'columns' => [['id' => 'c1', 'blocks' => [['id' => 'b1', 'type' => 'text', 'props' => ['title' => '가']]]]]],
        ['id' => 's2', 'settings' => [], 'columns' => [['id' => 'c2', 'blocks' => []]]],
    ]];
    if ($options !== null) {
        $doc['options'] = $options;
    }

    return $doc;
}

function g7b_ht_clean(array $doc): \Plugins\G7\Builder\Schema\SanitizeResult
{
    return (new PageSanitizer(BlockRegistry::defaults()))->sanitize($doc, 'embed-x');
}

function g7b_ht_view(array $doc, bool $embed): array
{
    return (new PageViewBuilder(BlockRegistry::defaults()))->build(g7b_ht_clean($doc)->config, 3, $embed);
}

T::case('정제 — 설정 칸은 주어질 때만 남음(옛 구성 바이트 그대로), bool 아닌 값은 기본(켬), 모르는 키는 안내', function (): void {
    $r = g7b_ht_clean(g7b_ht_doc(null));
    T::same(['_meta', 'sections'], array_keys($r->config), '칸 없음 → options 없음');
    T::same([], $r->notes, '안내 없음');
    $r = g7b_ht_clean(g7b_ht_doc(['hide_page_title' => false]));
    T::same(['hide_page_title' => false], $r->config['options'] ?? null, '끔 저장');
    T::same([], $r->notes, '안내 없음(아는 칸)');
    T::same(['hide_page_title' => true], g7b_ht_clean(g7b_ht_doc(['hide_page_title' => true]))->config['options'] ?? null, '켬 저장');
    T::same(['hide_page_title' => true], g7b_ht_clean(g7b_ht_doc(['hide_page_title' => 'no']))->config['options'] ?? null, 'bool 아님 → 기본(켬)');
    T::same(['_meta', 'sections'], array_keys(g7b_ht_clean(g7b_ht_doc([]))->config), '빈 객체 → 남기지 않음');
    $r = g7b_ht_clean(g7b_ht_doc(['hide_page_title' => false, 'x' => 1]));
    T::same(['hide_page_title' => false], $r->config['options'] ?? null, '모르는 키 버림');
    T::same(1, count($r->notes), '모르는 키 안내 1');
    $r = g7b_ht_clean(g7b_ht_doc(['a', 'b']));
    T::same(['_meta', 'sections'], array_keys($r->config), '객체 아님 → 버림');
    T::same(1, count($r->notes), '객체 아님 안내 1');
    T::true($r->ok, '거부 아님(정제)');
});

T::case('읽기 — 칸 없음·true 는 켬, false 만 끔', function (): void {
    T::same(true, TemplateOptions::hidePageTitle(['sections' => []]), '칸 없음(기존 구성) = 켬');
    T::same(true, TemplateOptions::hidePageTitle(['options' => ['hide_page_title' => true]]), '켬');
    T::same(false, TemplateOptions::hidePageTitle(['options' => ['hide_page_title' => false]]), '끔');
    T::same(true, TemplateOptions::hidePageTitle(['options' => 'x']), '형식 밖 = 켬');
});

T::case('화면 — 일반 페이지 템플릿이고 켜졌을 때만 섹션 줄마다 표식(기본·모바일·데스크톱 구간)', function (): void {
    foreach ([[null, '칸 없음'], [['hide_page_title' => true], '켬']] as [$opt, $label]) {
        $v = g7b_ht_view(g7b_ht_doc($opt, 'full', true), true);
        foreach ($v['sections'] as $sec) {
            foreach (['row_class', 'row_mobile_class', 'row_desktop_class'] as $k) {
                T::true(in_array(PageViewBuilder::HIDE_TITLE, explode(' ', $sec[$k]), true), "{$label} — {$sec['id']} {$k} 표식");
            }
        }
    }
    $off = g7b_ht_view(g7b_ht_doc(['hide_page_title' => false]), true);
    $on = g7b_ht_view(g7b_ht_doc(['hide_page_title' => true]), true);
    T::same(false, str_contains(json_encode($off), PageViewBuilder::HIDE_TITLE), '끔 — 표식 없음');
    foreach ($on['sections'] as $i => $sec) {
        foreach (['row_class', 'row_mobile_class', 'row_desktop_class'] as $k) {
            T::same($off['sections'][$i][$k].' '.PageViewBuilder::HIDE_TITLE, $sec[$k], "켬 = 끔 + 표식만({$sec['id']} {$k})");
        }
        T::same(array_diff_key($off['sections'][$i], ['row_class' => 1, 'row_mobile_class' => 1, 'row_desktop_class' => 1]), array_diff_key($sec, ['row_class' => 1, 'row_mobile_class' => 1, 'row_desktop_class' => 1]), '나머지 화면 데이터 같음');
    }
    T::same(false, str_contains(json_encode(g7b_ht_view(g7b_ht_doc(null), false)), PageViewBuilder::HIDE_TITLE), '홈(embed 아님) — 표식 없음');
    T::same(false, str_contains(json_encode(g7b_ht_view(g7b_ht_doc(['hide_page_title' => true]), false)), PageViewBuilder::HIDE_TITLE), '홈은 켬이어도 표식 없음');
    T::same('gbuilder-ht', PageViewBuilder::HIDE_TITLE, '표식 이름');
});

/** @return array<string, string> selector => rule body (flattened), rules outside @media only */
function g7b_ht_rules(string $file): array
{
    $flat = (string) preg_replace('/\s+/', ' ', (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(dirname(__DIR__, 2).'/'.$file)));
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $flat, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as $r) {
        // declarations in one form whatever the spacing (the build has `prop:value`, no last `;`)
        $decls = array_filter(array_map('trim', explode(';', $r[2])), static fn (string $d): bool => $d !== '');
        $out[trim($r[1])] = implode(' ', array_map(static fn (string $d): string => preg_replace('/^([-a-z]+)\s*:\s*/', '$1: ', $d).';', $decls));
    }

    return $out;
}

T::case('CSS — 표식 섹션이 든 글 카드: 제목 줄은 화면에서만 숨김(h1 은 문서에 남음), 판 번호·발행일 숨김, 편집 단추는 오른쪽 위', function (): void {
    $card = '[class~="rounded-lg"][class~="shadow"]:has([data-testid="gbuilder-embed-bundle"] .gbuilder-ht)';
    $row = $card.' > div:not([data-testid]):has(> div > h1)';
    foreach (['resources/css/main.css', 'dist/css/plugin.css'] as $file) {
        $rules = g7b_ht_rules($file);
        T::true(str_contains($rules[$card] ?? '', 'position: relative'), $file.' — 카드 기준점');
        // edit button present (admins only): the card's top padding clears the button (0.5rem + 2rem) on narrow screens too
        T::same('padding-top: 3rem !important;', $rules[$card.':has(> div:not([data-testid]) a[href*="/admin/pages/"])'] ?? null, $file.' — 편집 단추가 있을 때만 위 여백');
        foreach (['position: absolute', 'top: 0.5rem', 'right: 0.5rem', 'margin: 0 !important'] as $d) {
            T::true(str_contains($rules[$row] ?? '', $d), $file.' — 머리 줄(편집 단추) '.$d);
        }
        $title = $rules[$row.' > div:has(> h1)'] ?? '';
        foreach (['position: absolute', 'width: 1px', 'height: 1px', 'overflow: hidden', 'clip-path: inset(50%)', 'white-space: nowrap'] as $d) {
            T::true(str_contains($title, $d), $file.' — 제목 묶음 시각적 숨김 '.$d);
        }
        T::same(false, str_contains($title, 'display'), $file.' — 제목 묶음에 display 없음(문서 구조에 남김)');
        T::true(str_contains($rules[$row.' > div > h1 ~ *'] ?? '', 'display: none !important'), $file.' — 판 번호 숨김');
        T::true(str_contains($rules[$row.' + p'] ?? '', 'display: none !important'), $file.' — 발행일 숨김');
        foreach ($rules as $sel => $body) {
            if (str_contains($sel, 'gbuilder-ht') && preg_match('/h1\s*$/', $sel) === 1) {
                T::same(false, str_contains($body, 'display'), $file.' — h1 자체에 display 규칙 없음');
            }
        }
    }
});

T::case('캐시 — 같은 판의 화면 데이터가 바뀌므로 데이터 키 표식이 옮겨 감', function (): void {
    T::same('w8', PageCache::VIEW_SCHEME, '표식');
    T::same('gbuilder:page:embed-a:w8:rev:3', (new PageCache)->dataKey('embed-a', 3), '데이터 키');
});
