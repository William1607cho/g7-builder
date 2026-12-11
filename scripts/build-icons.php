<?php

/**
 * 아이콘 묶음 생성기·대조기(1c).
 *
 *   php scripts/build-icons.php <저장소 루트>                                   묶음을 다시 쓴다
 *   php scripts/build-icons.php <저장소 루트> --check                           쓰지 않고 대조만 한다
 *   php scripts/build-icons.php <저장소 루트> --import <svgs/solid 폴더> <LICENSE.txt>
 *                                                                              원본 사본을 들인 뒤 묶음을 쓴다(처음 한 번)
 *
 * 원본: `resources/icons/icons.json`(이름 목록 단일 원본), `resources/icons/fa-solid/<이름>.svg`
 *       (Font Awesome Free 6.4.0 Solid 원본을 바꾸지 않은 사본), `resources/js/main.js`(컴포넌트 원본, 묶음 자리 비움)
 * 생성물: `dist/js/plugin.iife.js`
 *
 * 대조(--check): ① 목록의 이름마다 원본 사본이 있고 목록 밖 사본이 없다 ② 사본마다 FA 6.4.0 표시·viewBox·path 1개
 * ③ 생성 결과 = 커밋된 묶음 ④ 묶음에 style 문자열·외부 주소 없음.
 * 네트워크를 끊은 일회용 PHP 컨테이너에서 돈다. 끝 줄: BUILD_ICONS_OK / BUILD_ICONS_FAIL
 */

declare(strict_types=1);

$root = $argv[1] ?? '';
$args = array_slice($argv, 2);
$check = in_array('--check', $args, true);
$importAt = array_search('--import', $args, true);

if ($root === '' || ! is_file($root.'/resources/icons/icons.json')) {
    fwrite(STDERR, "사용법: php scripts/build-icons.php <저장소 루트> [--check | --import <svgs/solid 폴더> <LICENSE.txt>]\n");
    exit(2);
}

const FA_MARK = 'Font Awesome Free 6.4.0';
const PLACEHOLDER = '/*__G7BUILDER_ICONS__*/';

$list = json_decode((string) file_get_contents($root.'/resources/icons/icons.json'), true, 16, JSON_THROW_ON_ERROR);
$names = $list['icons'] ?? [];
$dir = $root.'/resources/icons/fa-solid';
$problems = [];

if ($importAt !== false) {
    $src = (string) ($args[$importAt + 1] ?? '');
    $license = (string) ($args[$importAt + 2] ?? '');

    if (! is_dir($src) || ! is_file($license)) {
        fwrite(STDERR, "--import 에는 svgs/solid 폴더와 LICENSE.txt 가 필요합니다.\n");
        exit(2);
    }

    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    foreach ($names as $name) {
        $from = $src.'/'.$name.'.svg';

        if (! is_file($from)) {
            $problems[] = "원본에 없음: {$name}";

            continue;
        }

        $raw = (string) file_get_contents($from);
        file_put_contents($dir.'/'.$name.'.svg', $raw);
        chmod($dir.'/'.$name.'.svg', 0644);
    }

    file_put_contents($root.'/resources/icons/FA-LICENSE.txt', (string) file_get_contents($license));
    chmod($root.'/resources/icons/FA-LICENSE.txt', 0644);
    echo 'imported: '.count($names)." svg + FA-LICENSE.txt\n";
}

// ① 목록과 사본 대조
$seen = [];

foreach ($names as $name) {
    if (! is_string($name) || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+){0,5}$/', $name) !== 1) {
        $problems[] = '이름 형식: '.json_encode($name);

        continue;
    }

    if (isset($seen[$name])) {
        $problems[] = "목록 중복: {$name}";
    }

    $seen[$name] = true;
}

foreach (glob($dir.'/*.svg') ?: [] as $file) {
    $base = basename($file, '.svg');

    if (! isset($seen[$base])) {
        $problems[] = "목록 밖 사본: {$base}.svg";
    }
}

// ② 사본 해석
$map = [];
$sums = [];

foreach (array_keys($seen) as $name) {
    $file = $dir.'/'.$name.'.svg';

    if (! is_file($file)) {
        $problems[] = "사본 없음: {$name}.svg";

        continue;
    }

    $raw = (string) file_get_contents($file);
    $sums[] = hash('sha256', $raw).'  '.$name.'.svg';

    if (! str_contains($raw, FA_MARK)) {
        $problems[] = "FA 6.4.0 표시 없음: {$name}";
    }

    $okBox = preg_match('/viewBox="0 0 (\d{1,4}) (\d{1,4})"/', $raw, $box) === 1;
    $paths = preg_match_all('/<path d="([A-Za-z0-9 .,\-]+)"\s*\/>/', $raw, $pm);

    if (! $okBox || $paths !== 1 || substr_count($raw, '<path') !== 1) {
        $problems[] = "모양 해석 실패: {$name}";

        continue;
    }

    $map[$name] = [(int) $box[1], (int) $box[2], $pm[1][0]];
}

// ③ 묶음 생성·대조
$template = (string) file_get_contents($root.'/resources/js/main.js');

if (substr_count($template, PLACEHOLDER) !== 1) {
    $problems[] = 'main.js 묶음 자리 1개가 아님';
}

$entries = [];

foreach ($map as $name => $def) {
    $entries[] = json_encode($name).':'.json_encode($def, JSON_UNESCAPED_SLASHES);
}

$bundle = str_replace(PLACEHOLDER, "\n        ".implode(",\n        ", $entries)."\n    ", $template);

// comments, indentation and blank lines out (line breaks kept — scripts/JsMinify.php), behind a short notice
// that names the icon licence (the full notice: resources/icons/NOTICE.md)
require_once __DIR__.'/JsMinify.php';
const DIST_NOTICE = '/*! g7-builder — icons: Font Awesome Free 6.4.0 Solid (CC BY 4.0, resources/icons/NOTICE.md) */';
$bundle = DIST_NOTICE."\n".\G7BuilderDev\JsMinify::strip($bundle)."\n";

// ④ 묶음 내용 검사(인라인 스타일·외부 주소). 0.9.0: 허용하는 style 쓰기는 하나 — 문서 루트의 스크롤바 폭 변수
// (`root.style.setProperty('--gbuilder-sbw', …)`, 정확히 1건). 그 밖의 `.style` 은 그대로 막는다.
const SBW_WRITE = "root.style.setProperty('--gbuilder-sbw', ";
if (substr_count($bundle, SBW_WRITE) !== 1) {
    $problems[] = '스크롤바 폭 변수 쓰기가 정확히 1건이 아님';
}
// 0.11.0: one more — the map block's height variable on its own box
const MAP_H_WRITE = "box.style = { '--gbuilder-map-h': ";
if (substr_count($bundle, MAP_H_WRITE) !== 1) {
    $problems[] = '지도 높이 변수 쓰기가 정확히 1건이 아님';
}
// and the height set for a YouTube block, on its own box
const YT_H_WRITE = "box.style = { '--gbuilder-yt-h': ";
if (substr_count($bundle, YT_H_WRITE) !== 1) {
    $problems[] = '유튜브 높이 변수 쓰기가 정확히 1건이 아님';
}
$checked = str_replace([SBW_WRITE, MAP_H_WRITE, YT_H_WRITE], '', $bundle);
if (str_contains($checked, 'style'.'="') || str_contains($checked, '<'.'style') || str_contains($checked, '.style')) {
    $problems[] = '묶음에 style 문자열';
}

if (preg_match_all('#https?://#', $bundle, $urls) !== 1 || ! str_contains($bundle, 'http://www.w3.org/2000/svg')) {
    $problems[] = '묶음에 외부 주소(SVG 이름공간 1건 말고)';
}

$out = $root.'/dist/js/plugin.iife.js';
$current = is_file($out) ? (string) file_get_contents($out) : null;

echo '아이콘: 목록 '.count($names).' / 사본 '.count(glob($dir.'/*.svg') ?: []).' / 묶음 '.count($map)."\n";
echo 'svg sha256 목록 sha256: '.hash('sha256', implode("\n", $sums)."\n")."\n";

if ($current === $bundle) {
    echo "up to date: dist/js/plugin.iife.js (sha256 ".hash('sha256', $bundle).")\n";
} elseif ($check) {
    $problems[] = 'OUT OF DATE: dist/js/plugin.iife.js';
} elseif ($problems === []) {
    if (! is_dir(dirname($out))) {
        mkdir(dirname($out), 0755, true);
    }

    file_put_contents($out, $bundle);
    chmod($out, 0644);
    echo 'written: dist/js/plugin.iife.js (sha256 '.hash('sha256', $bundle).")\n";
}

foreach ($problems as $p) {
    echo "FAIL: {$p}\n";
}

echo $problems === [] ? "BUILD_ICONS_OK\n" : "BUILD_ICONS_FAIL\n";
exit($problems === [] ? 0 : 1);
