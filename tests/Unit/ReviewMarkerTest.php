<?php

/*
 * 1e-3 검토 R2 처리(1e-4) — 검토 번호 표기 줄 점검. 저장소의 src·tests·문서에서 1e-2 검토 번호(1·2번)를 적은 줄은
 * 번호 표기(「1e-2 검토 …번 처리(…)」, 시험 파일 머리는 끝에 「 시험」)만 담는다.
 */

/** @return list<string> 점검할 파일(이 파일 제외) */
function g7b_marker_files(): array
{
    $root = dirname(__DIR__, 2);
    $out = [$root.'/README.md', $root.'/CHANGELOG.md', $root.'/plugin.php'];
    foreach (['src', 'tests', 'database', 'resources'] as $dir) {
        if (! is_dir($root.'/'.$dir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = $file->getPathname();
            if (preg_match('/\.(php|md|json|js|mjs|ts)$/', $path) === 1 && realpath($path) !== realpath(__FILE__)) {
                $out[] = $path;
            }
        }
    }
    sort($out);

    return array_values(array_filter($out, 'is_file'));
}

T::case('R2 처리 — 검토 번호 표기 줄은 번호 표기만', function (): void {
    $seen = 0;
    $bad = [];
    foreach (g7b_marker_files() as $path) {
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $n => $line) {
            if (preg_match('/검토 F[12](?!\d)/u', $line) !== 1) {
                continue;
            }
            $seen++;
            $text = trim((string) preg_replace('#^\s*(//+|/\*\*?|\*)?\s*|\s*\*/\s*$#u', '', $line));
            if (preg_match('/^1e-2 검토 F[12] 처리(\([^)]*\))?( 시험)?\.?$/u', $text) !== 1) {
                $bad[] = basename($path).':'.($n + 1);
            }
        }
    }
    T::true($seen > 0, '표기 줄이 있다(검색 범위 확인)');
    T::same([], $bad, '번호 표기만 담지 않은 줄');
});
