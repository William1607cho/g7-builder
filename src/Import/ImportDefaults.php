<?php

namespace Plugins\G7\Builder\Import;

use Plugins\G7\Builder\Schema\PageSanitizer;
use Plugins\G7\Builder\Support\PresetApplier;

/**
 * 가져오기 입력 상태 판정 보조. 순수 함수(DB·코어 없음).
 * 1e-2 검토 F1 처리(2차, 1e-4).
 */
final class ImportDefaults
{
    /**
     * 원값 없음(원본 기본 구성)을 가져오기와 같은 정리·변환·정제기에 넣은 결과.
     *
     * @return array<string, mixed>|null 정제에 실패하면 null
     */
    public static function baseline(PageSanitizer $sanitizer): ?array
    {
        $layout = new HomeWidgetsLayout;
        $result = $sanitizer->sanitize(HomeWidgetsConverter::convert($layout->normalize(null))['doc']);

        return $result->ok ? $result->config : null;
    }

    /**
     * @param  array<string, mixed>  $config  정제된 구성
     * @param  array<string, mixed>|null  $baseline  {@see self::baseline()}
     * @param  array<string, int>  $idBySlug
     */
    public static function matches(array $config, ?array $baseline, array $idBySlug): bool
    {
        if ($baseline === null || HomeWidgetsImporter::sameConfig($config, $baseline)) {
            return true;
        }

        $config = PresetApplier::resolveSlugs($config, $idBySlug);
        $baseline = PresetApplier::resolveSlugs($baseline, $idBySlug);
        if (HomeWidgetsImporter::sameConfig($config, $baseline)) {
            return true;
        }

        return HomeWidgetsImporter::sameConfig(self::shown($config), self::shown($baseline));
    }

    /**
     * 풀리지 않은 slug 표식을 표시 때와 같은 빈 선택으로({@see \Plugins\G7\Builder\Data\BoardScope::resolve()}).
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private static function shown(array $config): array
    {
        foreach ($config['sections'] ?? [] as $s => $section) {
            foreach ($section['columns'] ?? [] as $c => $column) {
                foreach ($column['blocks'] ?? [] as $b => $block) {
                    $boards = $block['props']['boards'] ?? null;
                    if (is_array($boards) && ($boards['mode'] ?? '') === 'only' && ($boards['ids'] ?? []) === [] && array_key_exists('slug', $boards)) {
                        $config['sections'][$s]['columns'][$c]['blocks'][$b]['props']['boards'] = ['mode' => 'only', 'ids' => []];
                    }
                }
            }
        }

        return $config;
    }
}
