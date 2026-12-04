<?php

/*
 * 2a 명령서 5-6 — 홈 골든: 0.6.3 코드로 뽑은 `tests/golden/home.json` 과 지금 코드의 결과가 같은 바이트인지.
 * 다르면 어느 칸이 다른지(최상위 키) 함께 적는다. 고정 자료는 고치지 않는다(정본 3장 M).
 *
 * 0.9.0 폭 체계: 허용 변화는 「스키마 판 1 → 2」와 「홈의 본문 폭 → 와이드(outer)」 둘뿐이다. 지금 결과에서 이 둘만
 * 옛 표기로 되돌린 뒤 고정 자료와 바이트 비교한다(그 밖의 차이는 그대로 실패).
 */

require_once dirname(__DIR__).'/golden/HomeGolden.php';

/**
 * 0.9.0 허용 변화만 옛 표기로 — 판 번호(구성 _meta·schema_version 칸, 저장 문자열 안 포함), 홈 폭 값, 폭 클래스
 * (섹션 줄·격자 블록 열), 화면 데이터 캐시 키의 폭 체계 표식.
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
        ':w5:rev:' => ':rev:',
        // full width: square outer boxes of the blocks (landing preset's first section)
        ' gbuilder-sq' => '',
        'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3 gbuilder:@3xl:grid-cols-4' => 'gbuilder:grid-cols-4',
        'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2 gbuilder:@xl:grid-cols-3' => 'gbuilder:grid-cols-3',
        'gbuilder:grid-cols-1 gbuilder:@sm:grid-cols-2' => 'gbuilder:grid-cols-2',
        'gbuilder:w-full gbuilder:@container' => 'gbuilder:w-full',
    ]);
}

T::case('2a 5-6 홈 골든 — 공개·관리자 서비스 결과와 캐시 키가 0.6.3 과 같은 바이트(0.9.0 허용 변화 빼고)', function (): void {
    $want = (string) file_get_contents(dirname(__DIR__).'/golden/home.json');
    $now = g7b_home_golden_json();
    $got = g7b_golden_090_back($now);
    T::same(hash('sha256', $want), hash('sha256', $got), '홈 골든 sha256');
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
