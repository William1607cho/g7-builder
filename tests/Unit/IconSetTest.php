<?php

use Plugins\G7\Builder\Schema\IconSet;

T::case('아이콘 목록 — 단일 원본 icons.json(60개 안팎)', function (): void {
    $names = IconSet::names();
    T::true(count($names) >= 55 && count($names) <= 65, '60개 안팎(실제 '.count($names).')');
    T::same(count($names), count(array_unique($names)), '중복 없음');

    foreach (['clock', 'fire', 'bullhorn', 'code', 'images', 'newspaper', 'lock', 'eye', 'image'] as $hw) {
        T::true(IconSet::has($hw), "home-widgets 기본·내부 아이콘 {$hw}");
    }

    foreach (['crown', 'award', 'medal', 'thumbtack', 'trophy'] as $must) {
        T::true(IconSet::has($must), "필수 아이콘 {$must}");
    }

    T::same(false, IconSet::has('no-such-icon'), '목록 밖 이름');
    T::same(false, IconSet::has(''), '빈 이름');
    T::same(false, IconSet::has('CLOCK'), '대문자');
});

T::case('아이콘 묶음 — 목록의 이름마다 원본 사본과 묶음 항목이 있다', function (): void {
    $root = dirname(__DIR__, 2);
    $bundle = (string) file_get_contents($root.'/dist/js/plugin.iife.js');

    foreach (IconSet::names() as $name) {
        T::true(is_file($root.'/resources/icons/fa-solid/'.$name.'.svg'), "원본 사본 {$name}.svg");
        T::same(1, substr_count($bundle, json_encode($name).':['), "묶음 항목 {$name}");
    }

    T::same(count(IconSet::names()), count(glob($root.'/resources/icons/fa-solid/*.svg') ?: []), '목록 밖 사본 없음');
    T::true(is_file($root.'/resources/icons/FA-LICENSE.txt') && is_file($root.'/resources/icons/NOTICE.md'), 'LICENSE·NOTICE 동봉');
    T::same(0, substr_count($bundle, 'style'.'="') + substr_count($bundle, '<'.'style'), '묶음에 인라인 style 문자열 0');
    T::same(1, preg_match_all('#https?://#', $bundle), '묶음의 주소는 SVG 이름공간 1건뿐(실행 중 외부 요청 0)');
    T::true(str_contains($bundle, "registerExtensionComponent(NAME, Icon"), '확장 컴포넌트 g7-builder.Icon 등록');
});
