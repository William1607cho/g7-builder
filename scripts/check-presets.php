<?php

/**
 * Preset checker — read only. Part of the convention checks.
 *
 *   php scripts/check-presets.php <repo root> --check
 *
 * Checks (any failure gives PRESETS_FAIL):
 *   1. the 4 registered ids (PresetRegistry::IDS) = the 4 files resources/presets/<id>.json (a development tool, so only
 *      here is the folder listed — run-time code never lists it)
 *   2. each file: fields (id, name, description, page), id = file name, page passes the sanitizer and is the
 *      same before and after (idempotent, no notes)
 *   3. block types inside the registry, sections and blocks within the limits (sanitizer rules)
 *   4. every link field passes the link checker (Schema/LinkUrl) and is empty, a `#` anchor or an allowed site path.
 *      Social links only https or mailto on the example domain (example.com), no uploaded icon address anywhere, and
 *      number highlight labels marked as examples
 *   5. image fields are empty or a preset SVG path (file present)
 *   6. text contrast 4.5:1 or more on sections, heroes and call-to-action bands with a background (light and dark — tone
 *      from the server Contrast::toneFor, the layer minimum for image backgrounds)
 *   7. exactly one h1 per preset (a hero h1 with a title)
 *   8. boards are never numeric ids (empty ids; "only" uses the slug marker)
 *   9. SVG: no forbidden element (script, foreignObject, on* attributes, external/javascript:/data: addresses, external
 *      use references, @import or url( in style, ENTITY, DOCTYPE), viewBox present, each file 30KB or less and all files
 *      300KB or less
 *  10. no section `name` key in a bundled file (1.1.0 — a section name is the admin's own label)
 * Last line: PRESETS_OK / PRESETS_FAIL
 */

declare(strict_types=1);

$root = $argv[1] ?? '';

if ($root === '' || ! is_dir($root.'/src') || ! in_array('--check', array_slice($argv, 2), true)) {
    fwrite(STDERR, "사용법: php scripts/check-presets.php <저장소 루트> --check\n");
    exit(2);
}

require_once __DIR__.'/admin-autoload.php';

use G7BuilderDev\PresetChecks;
use Plugins\G7\Builder\Presets\PresetRegistry;
use Plugins\G7\Builder\Schema\BlockRegistry;
use Plugins\G7\Builder\Schema\Contrast;
use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\LinkUrl;
use Plugins\G7\Builder\Schema\PageSanitizer;

/** Site paths a preset link may point to (only paths a stock site has) */
const G7B_SITE_PATHS = ['/', '/boards/notice', '/boards/free'];

/** Preset social links use the example domain only (never a real account or site) */
const G7B_SOCIAL_EXAMPLE = '~^(mailto:[a-z0-9._-]+@example\.com|https://example\.com(/[a-z0-9/_-]*)?)$~';

$problems = [];
$report = [];
$registry = new PresetRegistry($root);
$blocks = BlockRegistry::defaults();
$sanitizer = new PageSanitizer($blocks);
$imgDir = $root.'/resources/presets/img';

/** Collects link and image fields as (field name, value, kind), repeated items included */
function g7b_urls(array $fields, array $props, string $at): array
{
    $out = [];
    foreach ($fields as $name => $field) {
        $kind = $field['kind'] ?? '';
        if (in_array($kind, ['link', 'image', 'social_link', 'upload_icon'], true)) {
            $out[] = [$at.'.'.$name, (string) ($props[$name] ?? ''), $kind];
        } elseif ($kind === 'list') {
            foreach (is_array($props[$name] ?? null) ? $props[$name] : [] as $i => $item) {
                $out = [...$out, ...g7b_urls($field['item'] ?? [], is_array($item) ? $item : [], "{$at}.{$name}[{$i}]")];
            }
        }
    }

    return $out;
}

function g7b_asset_ok(string $url, string $imgDir): bool
{
    if (! str_starts_with($url, PresetRegistry::ASSET_PREFIX)) {
        return false;
    }
    $name = substr($url, strlen(PresetRegistry::ASSET_PREFIX));

    return preg_match('/^[a-z0-9-]+\.svg$/', $name) === 1 && is_file($imgDir.'/'.$name);
}

// 1. registry = files
$files = array_map(static fn (string $p): string => basename($p, '.json'), glob($root.'/resources/presets/*.json') ?: []);
sort($files);
$ids = PresetRegistry::IDS;
sort($ids);
if ($files !== $ids || count($ids) !== 4) {
    $problems[] = '등록부와 파일이 다르다: 등록부 '.implode(',', $ids).' / 파일 '.implode(',', $files);
}

foreach (PresetRegistry::IDS as $id) {
    $path = $registry->path($id);
    $doc = is_string($path) && is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
    if (! is_array($doc)) {
        $problems[] = "{$id}: 파일이 없거나 JSON 이 아니다";

        continue;
    }
    $keys = array_keys($doc);
    sort($keys);
    if ($keys !== ['description', 'id', 'name', 'page']) {
        $problems[] = "{$id}: 필드가 다르다(".implode(',', $keys).')';
    }
    if (($doc['id'] ?? null) !== $id || ! is_string($doc['name'] ?? null) || $doc['name'] === '' || mb_strlen($doc['name']) > 40
        || ! is_string($doc['description'] ?? null) || mb_strlen($doc['description']) > 120 || str_contains((string) $doc['description'], "\n")) {
        $problems[] = "{$id}: id·name·description 형식";
    }

    // 10. no section names in a bundled file
    foreach (PresetChecks::sectionNameProblems($doc['page'] ?? null) as $p) {
        $problems[] = "{$id}: {$p}(동봉 프리셋에는 섹션 이름을 넣지 않는다)";
    }

    // 2. passes the sanitizer, idempotent
    $r = $sanitizer->sanitize($doc['page'] ?? null);
    if (! $r->ok || $r->config === null) {
        $problems[] = "{$id}: 정제 실패 ".implode(' / ', $r->errors);

        continue;
    }
    if ($r->notes !== []) {
        $problems[] = "{$id}: 정제 메모 ".count($r->notes).'건(첫째: '.$r->notes[0].')';
    }
    if ($r->config !== $doc['page']) {
        $problems[] = "{$id}: 통과 전후가 다르다(파일을 정제 결과 모양으로)";
    }

    // no uploaded icon address anywhere in the page (also not inside text or HTML)
    if (str_contains((string) json_encode($r->config, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), IconRef::PREFIX)) {
        $problems[] = "{$id}: 올린 아이콘 주소가 들어 있다";
    }

    $h1 = 0;
    $blockCount = 0;
    $minContrast = INF;
    foreach ($r->config['sections'] as $si => $section) {
        $bg = (string) ($section['settings']['background'] ?? '');
        foreach ($section['columns'] as $ci => $column) {
            foreach ($column['blocks'] as $bi => $block) {
                $blockCount++;
                $at = "{$id} s{$si}c{$ci}b{$bi}({$block['type']})";
                // 3. types
                if (! in_array($block['type'], $blocks->names(), true)) {
                    $problems[] = "{$at}: 등록부 밖 종류";
                }
                $props = $block['props'];
                // 4, 5. links and images
                foreach (g7b_urls($blocks->get($block['type'])->fields(), $props, $at) as [$where, $url, $kind]) {
                    if ($url === '') {
                        continue;
                    }
                    if ($kind === 'upload_icon') {
                        $problems[] = "{$where}: 프리셋에는 올린 아이콘을 넣지 않는다";

                        continue;
                    }
                    if ($kind === 'social_link') {
                        if (LinkUrl::clean($url, LinkUrl::SOCIAL) !== $url || preg_match(G7B_SOCIAL_EXAMPLE, $url) !== 1) {
                            $problems[] = "{$where}: SNS 링크는 예시 주소(example.com)만";
                        }

                        continue;
                    }
                    if (LinkUrl::clean($url, $kind === 'image' ? LinkUrl::IMAGE : LinkUrl::LINK) !== $url) {
                        $problems[] = "{$where}: 링크 검사기 거부";
                    }
                    if ($kind === 'image' && ! g7b_asset_ok($url, $imgDir)) {
                        $problems[] = "{$where}: 이미지는 프리셋 SVG 경로만";
                    }
                    if ($kind === 'link' && ! str_starts_with($url, '#') && ! in_array($url, G7B_SITE_PATHS, true)) {
                        $problems[] = "{$where}: 링크는 빈 값·#앵커·허용 사이트 경로만";
                    }
                }
                // 6. contrast
                if ($bg !== '') {
                    $minContrast = min($minContrast, PresetChecks::toneMin($bg));
                }
                // sample numbers say so in their label
                if ($block['type'] === 'stats') {
                    foreach ($props['items'] ?? [] as $i => $item) {
                        if (! str_contains((string) ($item['label'] ?? ''), '예시')) {
                            $problems[] = "{$at}.items[{$i}]: 숫자 설명에 「예시」 표시가 없다";
                        }
                    }
                }
                if ($block['type'] === 'cta') {
                    $minContrast = min($minContrast, PresetChecks::toneMin((string) ($props['bg'] ?? '')));
                }
                if ($block['type'] === 'hero') {
                    if (($props['background'] ?? '') === 'color' && ($props['bg_color'] ?? '') !== '') {
                        $minContrast = min($minContrast, PresetChecks::toneMin($props['bg_color']));
                    }
                    if (($props['background'] ?? '') === 'image' && ($props['bg_image'] ?? '') !== '') {
                        $minContrast = min($minContrast, Contrast::whiteOnOverlay(((int) $props['overlay']) / 100));
                    }
                    // 7. h1
                    if (($props['heading'] ?? '') === 'h1' && ($props['title'] ?? '') !== '') {
                        $h1++;
                    }
                }
                // 8. board references
                if (is_array($props['boards'] ?? null)) {
                    $b = $props['boards'];
                    if (($b['ids'] ?? []) !== [] || (($b['mode'] ?? '') === 'only' && ! is_string($b['slug'] ?? null)) || ($b['mode'] ?? '') === 'exclude') {
                        $problems[] = "{$at}: 게시판은 「전체」 또는 slug 표식만(숫자 id 금지)";
                    }
                }
            }
        }
    }
    if ($h1 !== 1) {
        $problems[] = "{$id}: h1 이 {$h1}개(정확히 1개)";
    }
    if ($minContrast < 4.5) {
        $problems[] = "{$id}: 배경 글자 대비 최저 ".round($minContrast, 2).' < 4.5';
    }
    $report[] = sprintf('%s: 섹션 %d · 블록 %d · h1 %d · 배경 대비 최저 %s(밝게·다크 같음 — 배경 톤이 색 모드와 무관)', $id, count($r->config['sections']),
        $blockCount, $h1, is_finite($minContrast) ? number_format($minContrast, 2) : '배경 없음');
}

// 9. SVG
$total = 0;
$svgs = glob($imgDir.'/*.svg') ?: [];
sort($svgs);
foreach ($svgs as $svg) {
    $name = basename($svg);
    $text = (string) file_get_contents($svg);
    $size = strlen($text);
    $total += $size;
    $bad = PresetChecks::svgProblems($text);
    if ($bad !== []) {
        $problems[] = "SVG {$name}: ".implode(', ', $bad);
    }
    $report[] = sprintf('SVG %s: %d B', $name, $size);
}
if ($total > PresetChecks::SVG_TOTAL_MAX) {
    $problems[] = "SVG 전체 {$total} B > ".PresetChecks::SVG_TOTAL_MAX;
}
$report[] = 'SVG 전체: '.count($svgs).'개 '.$total.' B';

foreach ($report as $line) {
    echo $line."\n";
}
foreach ($problems as $p) {
    echo 'FAIL: '.$p."\n";
}
echo $problems === [] ? "PRESETS_OK\n" : "PRESETS_FAIL\n";
exit($problems === [] ? 0 : 1);
