<?php

use Plugins\G7\Builder\Import\ImportOutput;

/*
 * 1e-2 명령서 4-2(1e 검토 #2·#9) — 가져오기 보고서·표준출력에는 보고서만, 구성은 `--result` 파일에만. 두 파일 0600·덮어쓰기 거부·umask 복원.
 * 시험 자료는 ImportHomeWidgetsTest 의 가짜 구성(g7b_hw_fake)뿐이다. 파일은 컨테이너 임시 폴더(tmpfs)에만 만든다.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';

/** 이 시험만 쓰는 빈 임시 폴더 */
function g7b_out_dir(): string
{
    $dir = sys_get_temp_dir().'/g7b-out-'.bin2hex(random_bytes(6));
    mkdir($dir, 0700);

    return $dir;
}

/** 가짜 구성의 제목·HTML 원문(보고서에 0 이어야 하는 문자열) */
function g7b_out_secrets(): array
{
    return ['새 글', '알림', '사진', '읽을거리', '안내', '안녕', '<p>'];
}

T::case('4-2 보고서 문서에는 보고서만 — 제목·HTML 원문 0, 구성은 결과 문서에만', function (): void {
    [$imp] = g7b_importer();
    $out = $imp->run(g7b_hw_fake(), 'file', [1, 2, 4, 5, 8], false, null);
    $report = ImportOutput::reportJson($out['report']);
    $decoded = json_decode($report, true);
    T::same(['report'], array_keys($decoded), '보고서 문서의 최상위 칸 = report 하나(result 없음)');
    foreach (g7b_out_secrets() as $s) {
        T::same(0, substr_count($report, $s), '보고서에 원문 0: '.$s);
    }
    T::same(false, str_contains($report, '"props"') || str_contains($report, '"columns"'), '보고서에 구성 구조(props·columns) 0');
    $result = ImportOutput::resultJson($out['result']);
    T::same($out['result'], json_decode($result, true), '결과 문서 = 정제된 구성 그대로');
    foreach (['새 글', '알림', '사진', '읽을거리', '안내'] as $s) {
        T::true(str_contains($result, $s), '결과 문서에는 구성이 있음: '.$s);
    }
});

T::case('4-2 명령 — 표준출력·--report 는 reportJson, 구성(resultJson)은 --result 파일 손잡이에만', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/src/Console/Commands/ImportHomeWidgetsCommand.php');
    T::same(0, substr_count($src, "'result' => \$out['result']"), '보고서와 결과를 한 문서로 묶는 코드 0(1e 의 묶음 제거)');
    T::same(2, substr_count($src, 'ImportOutput::resultJson('), '결과 문서를 만드는 곳 2(1e-3: 쓰기 직전 인코딩 확인 1 + 쓰기 1)');
    T::same(1, substr_count($src, '$this->writeFile($resultFh, ImportOutput::resultJson('), '결과 문서는 --result 손잡이에만 씀');
    T::same(1, substr_count($src, '$json = ImportOutput::reportJson($out[\'report\']);'), '표준출력·--report 문서 = 보고서 문서');
    T::same(0, substr_count($src, 'chmod('), '만든 뒤 chmod 하지 않음');
    T::same(0, substr_count($src, '$e->getMessage()'), '예외 메시지(구성 원문이 섞일 수 있음)를 내지 않음');
    T::same(0, substr_count($src, "fopen("), '파일은 ImportOutput::create 로만 만든다');
});

T::case('4-2 파일 만들기 — 만든 직후 0600, umask 077 은 그 순간만(원래 값으로 복원)', function (): void {
    $dir = g7b_out_dir();
    $old = umask(0022);
    $path = $dir.'/report.json';
    $fh = ImportOutput::create($path);
    T::true(is_resource($fh), '만듦');
    clearstatcache();
    T::same('0600', substr(sprintf('%o', fileperms($path)), -4), '만든 직후(쓰기 전) 권한 0600');
    T::same(0022, umask(), 'umask 복원(0022)');
    T::true(ImportOutput::write($fh, '{"report":{}}'), '쓰고 닫음');
    clearstatcache();
    T::same('0600', substr(sprintf('%o', fileperms($path)), -4), '쓴 뒤에도 0600');
    umask(0002);
    $fh2 = ImportOutput::create($dir.'/result.json');
    clearstatcache();
    T::same('0600', substr(sprintf('%o', fileperms($dir.'/result.json')), -4), '다른 umask(0002)에서도 0600');
    T::same(0002, umask(), 'umask 복원(0002)');
    ImportOutput::write($fh2, '{}');
    umask(0022);
    T::same(false, ImportOutput::create($path), '있는 파일 → 거부(덮어쓰기 없음)');
    T::same('{"report":{}}'."\n", file_get_contents($path), '있던 파일 내용 그대로');
    T::same(0022, umask(), '거부해도 umask 복원');
    $seen = null;
    try {
        ImportOutput::create($dir.'/boom.json', static function (string $p) use (&$seen) {
            $seen = umask();
            throw new RuntimeException('열기 실패');
        });
        T::true(false, '예외가 나와야 함');
    } catch (RuntimeException) {
        T::true(true, '예외는 그대로 올라감');
    }
    T::same(0077, $seen, '여는 순간 umask 077');
    T::same(0022, umask(), '예외가 나도 umask 복원');
    T::same(false, file_exists($dir.'/boom.json'), '예외 경로에 파일 없음');
    umask($old);
    unlink($path);
    unlink($dir.'/result.json');
    rmdir($dir);
});

T::case('4-2 경로 규칙 — 절대경로·새 파일·있는 폴더만, 링크·폴더 끝 거부, 버리기는 이번 파일만', function (): void {
    $dir = g7b_out_dir();
    T::same(true, ImportOutput::acceptablePath($dir.'/new.json'), '있는 폴더 안 새 파일');
    T::same(false, ImportOutput::acceptablePath('relative.json'), '상대경로');
    T::same(false, ImportOutput::acceptablePath($dir.'/no-such/x.json'), '없는 폴더');
    T::same(false, ImportOutput::acceptablePath($dir.'/'), '폴더 끝 /');
    file_put_contents($dir.'/old.json', 'x');
    T::same(false, ImportOutput::acceptablePath($dir.'/old.json'), '있는 파일');
    symlink($dir.'/missing-target', $dir.'/link.json');
    T::same(false, ImportOutput::acceptablePath($dir.'/link.json'), '깨진 링크도 거부');
    $fh = ImportOutput::create($dir.'/half.json');
    ImportOutput::discard($fh, $dir.'/half.json');
    T::same(false, file_exists($dir.'/half.json'), '버리기 → 지움');
    unlink($dir.'/link.json');
    unlink($dir.'/old.json');
    rmdir($dir);
});
