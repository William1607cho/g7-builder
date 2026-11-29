<?php

/*
 * `page/show` overlay 의 ckeditor 켜짐 판정 — 코어 봇 화면 식 평가기로 `if` 식을 문맥 표 전부에 대해 평가한다.
 *
 * 기준(원래 경로): 코어는 확장점 조각을 출처 플러그인이 활성 목록(PluginManager::getActivePlugins)에 있을 때만 붙인다.
 * 그래서 판정도 같은 목록(`_global.activePlugins` — 사람 화면·봇 화면 모두 그 목록의 식별자)으로 한다.
 *  - 목록에 있음 → 켜짐, 목록에 없음(빈 목록 포함) → 꺼짐
 *  - 목록을 모름(키 없음·null·전역 없음) → 켜짐(코어 레이아웃 가드 `?? true` 와 같은 뜻)
 *  - 플러그인 설정 칸(`_global.plugins`)은 판정에 쓰지 않는다 — 설정 읽기가 실패해도 결과가 같아야 한다.
 * 변이 시험: 식을 메모리에서 바꾼 overlay 를 같은 표로 평가해 어긋남이 잡히는지 본다.
 */

const G7B_CK_GUARD = "(_global.activePlugins?.includes('sirsoft-ckeditor5') ?? true)";

/** 봇 매퍼의 `if` 판정과 같은 규칙(빈 문자열·false·0·null·undefined 이면 거짓). */
function g7b_bot_if(App\Seo\ExpressionEvaluator $ev, string $expr, array $ctx): bool
{
    $r = $ev->evaluate($expr, $ctx);

    return ! in_array(strtolower(trim($r)), ['', 'false', '0', 'null', 'undefined'], true);
}

/**
 * 판정 문맥 표 — [이름, _global 값(null 이면 키 자체 없음), ckeditor 켜짐 기대].
 *
 * @return list<array{0: string, 1: array<string, mixed>|null, 2: bool}>
 */
function g7b_ck_globals(): array
{
    $ckSettings = ['sirsoft-ckeditor5' => ['toolbar' => 'standard']];

    return [
        ['켜짐', ['activePlugins' => ['g7-builder', 'sirsoft-ckeditor5'], 'plugins' => $ckSettings], true],
        ['켜짐·설정 []', ['activePlugins' => ['g7-builder', 'sirsoft-ckeditor5'], 'plugins' => []], true],
        ['켜짐·설정 키 없음', ['activePlugins' => ['sirsoft-ckeditor5']], true],
        ['꺼짐', ['activePlugins' => ['g7-builder'], 'plugins' => []], false],
        ['꺼짐·설정에만 칸', ['activePlugins' => ['g7-builder'], 'plugins' => $ckSettings], false],
        ['활성 목록 []', ['activePlugins' => [], 'plugins' => $ckSettings], false],
        ['활성 목록 없음(키 없음)', ['plugins' => []], true],
        ['활성 목록 null', ['activePlugins' => null, 'plugins' => []], true],
        ['전역 빈 객체', [], true],
        ['전역 없음', null, true],
    ];
}

/**
 * overlay 의 판정 노드를 문맥 표 전부에 대해 평가해 어긋난 곳을 돌려준다.
 *
 * @param  array<string, mixed>  $overlay
 * @return list<string>
 */
function g7b_ck_mismatches(App\Seo\ExpressionEvaluator $ev, array $overlay): array
{
    [$host, $segs] = $overlay['injections'][0]['components'];
    [$ckChild, $plainChild, $injector] = $host['children'];
    [$segCk, $segPlain] = $segs['children'];
    $embeds = [
        '조각 칸 없음' => [null, false],
        '빈 segments' => [['v' => 1, 'degraded' => false, 'segments' => []], false],
        'segments 칸 없음' => [['v' => 1], false],
        '조각 있음' => [['v' => 1, 'degraded' => false, 'segments' => [['type' => 'html', 'html' => '<p>a</p>']]], true],
    ];
    $bad = [];

    foreach (g7b_ck_globals() as [$gName, $global, $ck]) {
        foreach ($embeds as $eName => [$embed, $has]) {
            $data = ['content' => '<p>본문</p>', 'content_mode' => 'html'];
            if ($embed !== null) {
                $data['gbuilder_embed'] = $embed;
            }
            $ctx = ['page' => ['data' => $data]];
            if ($global !== null) {
                $ctx['_global'] = $global;
            }
            $want = [
                'ck 본문' => ! $has && $ck,
                '기본 본문' => ! $has && ! $ck,
                'CSS 주입' => $ck,
                '조각 반복' => $has,
            ];
            $got = [
                'ck 본문' => g7b_bot_if($ev, $ckChild['if'], $ctx),
                '기본 본문' => g7b_bot_if($ev, $plainChild['if'], $ctx),
                'CSS 주입' => g7b_bot_if($ev, $injector['if'], $ctx),
                '조각 반복' => g7b_bot_if($ev, $segs['if'], $ctx),
            ];
            foreach (['html' => ['type' => 'html', 'html' => 'a'], 'bundle' => ['type' => 'bundle', 'name' => 'x', 'sections' => []]] as $sName => $seg) {
                $want["조각 {$sName}·ck"] = $sName === 'html' && $ck;
                $want["조각 {$sName}·기본"] = $sName === 'html' && ! $ck;
                $got["조각 {$sName}·ck"] = g7b_bot_if($ev, $segCk['if'], $ctx + ['seg' => $seg]);
                $got["조각 {$sName}·기본"] = g7b_bot_if($ev, $segPlain['if'], $ctx + ['seg' => $seg]);
            }
            foreach ($want as $k => $w) {
                if ($got[$k] !== $w) {
                    $bad[] = "{$gName} / {$eName} / {$k}: 기대 ".var_export($w, true).' 실제 '.var_export($got[$k], true);
                }
            }
        }
    }

    return $bad;
}

/**
 * overlay 를 JSON 글자 수준에서 바꾼 사본(변이 시험용).
 *
 * @param  array<string, mixed>  $overlay
 * @return array<string, mixed>
 */
function g7b_ck_mutate(array $overlay, string $from, string $to): array
{
    // 판정 식에는 JSON 이 이스케이프하는 글자(따옴표·역슬래시)가 없다 — 글자 그대로 바꾼다
    $json = json_encode($overlay, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $count = 0;
    $mutated = str_replace($from, $to, $json, $count);
    T::true($count > 0, "변이 자리 있음: {$from}");

    return json_decode($mutated, true, 512, JSON_THROW_ON_ERROR);
}

/** @return array<string, mixed> */
function g7b_ck_overlay(): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/page-show.json'), true, 512, JSON_THROW_ON_ERROR);
}

T::case('page/show ckeditor 판정 — 활성 목록으로만 판정(플러그인 설정 칸은 쓰지 않음)', function (): void {
    $text = (string) file_get_contents(dirname(__DIR__, 2).'/resources/extensions/page-show.json');
    T::same(false, str_contains($text, '_global.plugins'), '설정 칸(_global.plugins) 글자 0');
    T::same(5, substr_count($text, G7B_CK_GUARD), '활성 목록 판정 식 5곳(ck 본문·기본 본문·CSS 주입·조각 ck·조각 기본)');
});

if (! class_exists(App\Seo\ExpressionEvaluator::class, false)) {
    fwrite(STDOUT, "건너뜀 [page/show ckeditor 판정 식 평가] 코어 봇 평가기 /core/ExpressionEvaluator.php 가 마운트되지 않음(통과로 세지 않음)\n");

    return;
}

T::case('page/show ckeditor 판정 — 봇 평가기: 켜짐·꺼짐·설정 []·목록 없음·전역 없음 × 조각 없음·있음·빈 segments', function (): void {
    $bad = g7b_ck_mismatches(new App\Seo\ExpressionEvaluator, g7b_ck_overlay());
    T::same([], $bad, '문맥 표 전부 기대와 같음');
});

T::case('page/show ckeditor 판정 — 변이 시험: 식을 바꾸면 문맥 표가 잡는다', function (): void {
    $ev = new App\Seo\ExpressionEvaluator;
    $o = g7b_ck_overlay();
    $mutants = [
        '설정 칸 판정으로 되돌림' => [G7B_CK_GUARD, "(!!_global.plugins?.['sirsoft-ckeditor5'])"],
        '모름을 꺼짐으로' => ['?? true)', '?? false)'],
        '다른 식별자' => ["'sirsoft-ckeditor5'", "'sirsoft-ckeditor'"],
        '기본 본문 부정 빠짐' => ['=== 0 && !'.G7B_CK_GUARD, '=== 0 && '.G7B_CK_GUARD],
    ];
    foreach ($mutants as $name => [$from, $to]) {
        T::true(count(g7b_ck_mismatches($ev, g7b_ck_mutate($o, $from, $to))) > 0, "변이 「{$name}」 잡힘");
    }
});
