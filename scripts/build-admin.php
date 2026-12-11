<?php

/**
 * Admin edit screen generator and checker.
 *
 *   php scripts/build-admin.php <repo root>           rewrites the generated file (not when a check fails)
 *   php scripts/build-admin.php <repo root> --check   writes nothing: "generated = committed file" plus structure checks
 *
 * Sources: the block registry (`src/Schema/BlockRegistry.php` → each block's `fields()`), section settings
 *          (`src/Schema/SectionSettings.php`), generation rules (`scripts/AdminLayoutGenerator.php`) and translations
 *          (`resources/lang/{ko,en}.json`)
 * Output: `resources/layouts/admin/builder_page.json`
 *
 * Needs only PHP (it can run in a throwaway container with no network). Last line: BUILD_ADMIN_OK / BUILD_ADMIN_FAIL
 */

declare(strict_types=1);

$root = $argv[1] ?? '';
$check = in_array('--check', array_slice($argv, 2), true);

if ($root === '' || ! is_dir($root.'/src')) {
    fwrite(STDERR, "사용법: php scripts/build-admin.php <저장소 루트> [--check]\n");
    exit(2);
}

require_once __DIR__.'/admin-autoload.php';

use G7BuilderDev\AdminLayoutChecks;
use G7BuilderDev\AdminLayoutGenerator;
use Plugins\G7\Builder\Schema\BlockRegistry;

$out = $root.'/resources/layouts/admin/'.AdminLayoutGenerator::LAYOUT_NAME.'.json';
$layout = (new AdminLayoutGenerator(BlockRegistry::defaults()))->build();
$encoded = AdminLayoutGenerator::encode($layout);

$ko = json_decode((string) file_get_contents($root.'/resources/lang/ko.json'), true, 64, JSON_THROW_ON_ERROR);
$en = json_decode((string) file_get_contents($root.'/resources/lang/en.json'), true, 64, JSON_THROW_ON_ERROR);
$result = AdminLayoutChecks::run($layout, $ko, $en);
$s = $result['stats'];

echo "구조: 노드 {$s['nodes']} / 최대 깊이 {$s['max_depth']}(상한 ".AdminLayoutChecks::MAX_DEPTH_EXCLUSIVE." 미만) / id {$s['ids']} / 핸들러 {$s['handlers']} / 번역 키 {$s['lang_keys']} / 클래스 낱말 {$s['classes']}\n";

$status = 0;

foreach ($result['problems'] as $problem) {
    echo "FAIL: {$problem}\n";
    $status = 1;
}

$current = is_file($out) ? (string) file_get_contents($out) : null;

if ($current === $encoded) {
    echo "up to date: resources/layouts/admin/".AdminLayoutGenerator::LAYOUT_NAME.".json\n";
} elseif ($check) {
    echo "FAIL: OUT OF DATE: resources/layouts/admin/".AdminLayoutGenerator::LAYOUT_NAME.".json\n";
    $status = 1;
} elseif ($status !== 0) {
    echo "not written: the checks failed\n";
} else {
    if (! is_dir(dirname($out))) {
        mkdir(dirname($out), 0755, true);
    }

    file_put_contents($out, $encoded);
    chmod($out, 0644);
    echo "written: resources/layouts/admin/".AdminLayoutGenerator::LAYOUT_NAME.".json (sha256 ".hash('sha256', $encoded).")\n";
}

echo $status === 0 ? "BUILD_ADMIN_OK\n" : "BUILD_ADMIN_FAIL\n";
exit($status);
