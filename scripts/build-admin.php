<?php

/**
 * 관리자 편집 화면 생성기·대조기(1b-2).
 *
 *   php scripts/build-admin.php <저장소 루트>           생성물을 다시 쓴다
 *   php scripts/build-admin.php <저장소 루트> --check   쓰지 않고 「생성 결과 = 커밋된 파일」 + 구조 검사만 한다
 *
 * 원본: 블록 등록부(`src/Schema/BlockRegistry.php` → 각 블록 `fields()`), 섹션 설정(`src/Schema/SectionSettings.php`),
 *       생성 규칙(`scripts/AdminLayoutGenerator.php`), 번역(`resources/lang/{ko,en}.json`)
 * 생성물: `resources/layouts/admin/builder_page.json`
 *
 * 네트워크를 끊은 일회용 PHP 컨테이너에서 돈다(호스트에 php 가 없다). 끝 줄: BUILD_ADMIN_OK / BUILD_ADMIN_FAIL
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
