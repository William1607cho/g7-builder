<?php

require_once dirname(__DIR__, 2).'/scripts/admin-autoload.php';

use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;

/*
 * 0.8.0 spacing (measured against the core plugin list / settings screens: 32px outer padding from 1024px)
 * and the sticky bottom button bar. Builder classes only (gbuilder: prefix), engine width ranges only.
 */

/** @return array<string, mixed>|null first node with the test id */
function g7b_sp_node(mixed $tree, string $testId): ?array
{
    if (is_array($tree)) {
        if (($tree['props']['data-testid'] ?? null) === $testId) {
            return $tree;
        }
        foreach ($tree as $v) {
            $found = g7b_sp_node($v, $testId);
            if ($found !== null) {
                return $found;
            }
        }
    }

    return null;
}

/** @return list<string> */
function g7b_sp_tokens(?array $node, ?string $range = null): array
{
    $class = $range === null ? ($node['props']['className'] ?? '') : ($node['responsive'][$range]['props']['className'] ?? '');

    return preg_split('/\s+/', trim((string) $class)) ?: [];
}

T::case('080a 여백 — 감싸개 32·24·16px(1024 이상·640~1023·640 미만), 바탕 gray-50·다크 gray-900', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $page = $layout['slots']['content'][0];
    T::same('gbuilder-admin', $page['props']['data-testid'] ?? null, '맨 바깥 감싸개');
    foreach ([[null, 'gbuilder:p-8'], ['640-1023', 'gbuilder:p-6'], ['0-639', 'gbuilder:p-4']] as [$range, $pad]) {
        $t = g7b_sp_tokens($page, $range);
        T::true(in_array($pad, $t, true), ($range ?? '기본').' '.$pad);
        T::true(in_array('gbuilder:bg-gray-50', $t, true) && in_array('gbuilder:dark:bg-gray-900', $t, true), ($range ?? '기본').' 바탕');
        T::true(in_array('gbuilder:gap-6', $t, true), ($range ?? '기본').' 구역 사이 24px');
    }
    T::same(['0-639', '640-1023'], array_keys($page['responsive'] ?? []), '엔진 폭 구간만(Tailwind 폭 접두 없음)');
});

T::case('080a 여백 — 제목 h1 24px(640 미만 20px)·설명 14px·제목 아래 4px, 카드 안쪽·칸 사이 16px·제목 18px·다크 gray-800', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $json = (string) json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $header = g7b_sp_node($layout, 'gbuilder-admin-header');
    T::true(in_array('gbuilder:gap-1', g7b_sp_tokens($header), true), '제목 아래 4px');
    $h1 = $header['children'][0]['children'][0] ?? null;
    T::same('H1', $h1['name'] ?? null, '제목은 h1');
    T::true(in_array('gbuilder:text-2xl', g7b_sp_tokens($h1), true) && in_array('gbuilder:font-semibold', g7b_sp_tokens($h1), true), '24px semibold');
    T::true(in_array('gbuilder:text-xl', g7b_sp_tokens($h1, '0-639'), true), '640 미만 20px');
    T::true(in_array('gbuilder:text-sm', g7b_sp_tokens($header['children'][1] ?? null), true), '설명 14px');
    $card = g7b_sp_node($layout, 'gbuilder-admin-section-list');
    foreach (['gbuilder:p-4', 'gbuilder:gap-4', 'gbuilder:rounded-lg', 'gbuilder:border-gray-200', 'gbuilder:dark:bg-gray-800'] as $c) {
        T::true(in_array($c, g7b_sp_tokens($card), true), '카드 '.$c);
    }
    T::same(false, in_array('gbuilder:dark:bg-gray-900', g7b_sp_tokens($card), true), '카드가 감싸개 다크 바탕에 묻히지 않음');
    T::true(in_array('gbuilder:text-lg', g7b_sp_tokens($card['children'][0] ?? null), true), '카드 제목 18px');
    T::same(0, preg_match('/gbuilder:(sm|md|lg|xl|2xl):/', $json), 'Tailwind 폭 접두 0');
    foreach (['admin-card', 'page-heading'] as $core) {
        T::same(0, substr_count($json, '"'.$core) + substr_count($json, ' '.$core.'"') + substr_count($json, ' '.$core.' '), '코어 의미 클래스 없음: '.$core);
    }
});

T::case('080a 아래 단추 줄 — 스크롤 칸 안 sticky 아래 0, 바탕·위 테두리·다크, 코어 편집기 단추 선택자 안 씀', function (): void {
    $layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
    $json = (string) json_encode($layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $bar = g7b_sp_node($layout, 'gbuilder-admin-bottom-bar');
    foreach (['gbuilder:sticky', 'gbuilder:bottom-0', 'gbuilder:border-t', 'gbuilder:bg-white', 'gbuilder:dark:bg-gray-800', 'gbuilder:dark:border-gray-700'] as $c) {
        T::true(in_array($c, g7b_sp_tokens($bar), true), '아래 줄 '.$c);
    }
    T::same(0, substr_count($json, 'g7le-'), '코어 엔진 내부 클래스 0');
    T::same(0, substr_count($json, '_global.settings'), '코어 전역 설정 쓰기 0');
});
