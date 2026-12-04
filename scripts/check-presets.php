<?php

/**
 * 프리셋 검사기(1d-2, 명령서 4-3) — 읽기만 한다. 단계 C 규약 검사에 들어간다.
 *
 *   php scripts/check-presets.php <저장소 루트> --check
 *
 * 검사(하나라도 어기면 PRESETS_FAIL):
 *   1. 등록부(PresetRegistry::IDS) 4개 = resources/presets/*.json 4개(개발 도구라 여기서만 폴더를 센다 — 실행 코드는 열거하지 않는다)
 *   2. 각 파일: 필드(id·name·description·thumbnail·page), id = 파일 이름, page 가 정제기를 통과하고 통과 전후가 같다(멱등, 메모 0)
 *   3. 블록 종류가 등록부 안, 섹션·블록 상한 안(정제기 규칙)
 *   4. 모든 링크 칸이 링크 검사기(Schema/LinkUrl)를 통과하고, 빈 값·`#` 앵커·허용 사이트 경로만.
 *      SNS 링크는 예시 도메인(example.com)의 https·mailto 만, 올린 아이콘 주소는 어디에도 없음, 숫자 강조 설명에 「예시」
 *   5. 이미지 칸·썸네일이 빈 값이거나 프리셋 SVG 경로(파일 있음)뿐
 *   6. 배경 있는 섹션·히어로·행동 유도 띠의 글자 대비 4.5 이상(밝게·다크 — 톤은 서버 Contrast::toneFor, 이미지 배경은 덮개 하한)
 *   7. h1 은 프리셋마다 정확히 하나(히어로 h1 + 제목 있음)
 *   8. 게시판은 숫자 id 를 쓰지 않는다(ids 빈 목록, 포함이면 slug 표식)
 *   9. SVG: 금지 요소 0(script·foreignObject·on* 속성·외부/javascript:/data: 주소·use 외부 참조·style 안 @import·url(·ENTITY·DOCTYPE),
 *      viewBox 있음, 파일 30KB 이하·전체 300KB 이하
 * 끝 줄: PRESETS_OK / PRESETS_FAIL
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

/** 프리셋 링크가 가리켜도 되는 사이트 경로(스테이징에 실제로 있는 것만) */
const G7B_SITE_PATHS = ['/', '/boards/notice', '/boards/free'];

/** 프리셋 SNS 링크는 예시 도메인만(실제 계정·사이트를 가리키지 않게) */
const G7B_SOCIAL_EXAMPLE = '~^(mailto:[a-z0-9._-]+@example\.com|https://example\.com(/[a-z0-9/_-]*)?)$~';

$problems = [];
$report = [];
$registry = new PresetRegistry($root);
$blocks = BlockRegistry::defaults();
$sanitizer = new PageSanitizer($blocks);
$imgDir = $root.'/resources/presets/img';

/** 링크·이미지 칸을 (칸 이름, 값, 종류) 로 모은다(반복 항목 안 포함) */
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

// 1. 등록부 = 파일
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
    if ($keys !== ['description', 'id', 'name', 'page', 'thumbnail']) {
        $problems[] = "{$id}: 필드가 다르다(".implode(',', $keys).')';
    }
    if (($doc['id'] ?? null) !== $id || ! is_string($doc['name'] ?? null) || $doc['name'] === '' || mb_strlen($doc['name']) > 40
        || ! is_string($doc['description'] ?? null) || mb_strlen($doc['description']) > 120 || str_contains((string) $doc['description'], "\n")) {
        $problems[] = "{$id}: id·name·description 형식";
    }
    $thumb = $doc['thumbnail'] ?? null;
    if (! is_string($thumb) || ($thumb !== '' && ! g7b_asset_ok($thumb, $imgDir))) {
        $problems[] = "{$id}: 썸네일은 빈 값이거나 프리셋 SVG 경로";
    }

    // 2. 정제기 통과·멱등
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
                // 3. 종류
                if (! in_array($block['type'], $blocks->names(), true)) {
                    $problems[] = "{$at}: 등록부 밖 종류";
                }
                $props = $block['props'];
                // 4·5. 링크·이미지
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
                // 6. 대비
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
                // 8. 게시판 참조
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
