<?php

/*
 * 2a 명령서 5-6 — 홈 골든: 0.6.3 코드로 뽑은 `tests/golden/home.json` 과 지금 코드의 결과가 같은 바이트인지.
 * 다르면 어느 칸이 다른지(최상위 키) 함께 적는다. 고정 자료는 고치지 않는다(정본 3장 M).
 */

require_once dirname(__DIR__).'/golden/HomeGolden.php';

T::case('2a 5-6 홈 골든 — 공개·관리자 서비스 결과와 캐시 키가 0.6.3 과 같은 바이트', function (): void {
    $want = (string) file_get_contents(dirname(__DIR__).'/golden/home.json');
    $got = g7b_home_golden_json();
    T::same(hash('sha256', $want), hash('sha256', $got), '홈 골든 sha256');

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
