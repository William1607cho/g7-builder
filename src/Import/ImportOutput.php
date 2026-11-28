<?php

namespace Plugins\G7\Builder\Import;

use Closure;

/**
 * `import-home-widgets` 의 출력 규칙(1e-2, 명령서 4-2 — 1e 검토 #2·#9).
 *
 * - 보고서(`--report` 파일 또는 표준출력)에는 **보고서만** 싣는다 — 구성(위젯 제목·HTML 본문)은 싣지 않는다.
 * - 변환 결과(정제된 구성)는 선택 칸 `--result` 파일에만 쓴다.
 * - 두 파일 모두 「있는 폴더 안의 새 파일 절대경로」만 받고(덮어쓰기 거부), 처음부터 0600 으로 만든다 —
 *   만들 때만 umask 를 077 로 두고 곧바로(예외가 나도) 되돌린다. 만든 뒤 chmod 하지 않는다.
 */
final class ImportOutput
{
    public const UMASK = 0077;

    /**
     * 새 파일 경로로 받을 수 있는가 — 절대경로, 아직 없음, 상위 폴더가 있음.
     */
    public static function acceptablePath(string $path): bool
    {
        return str_starts_with($path, '/')
            && ! str_ends_with($path, '/')
            && ! file_exists($path)
            && ! is_link($path)
            && is_dir(dirname($path));
    }

    /**
     * 새 파일을 0600 으로 만든다(`x` — 있으면 실패). umask 는 그 순간만 077, 끝나면 원래 값.
     *
     * @param  (Closure(string): (resource|false))|null  $opener  시험에서 바꾼다(기본 `fopen($path, 'x')`)
     * @return resource|false
     */
    public static function create(string $path, ?Closure $opener = null)
    {
        $previous = umask(self::UMASK);

        try {
            $handle = $opener !== null ? $opener($path) : @fopen($path, 'x');
        } finally {
            umask($previous);
        }

        return is_resource($handle) ? $handle : false;
    }

    /**
     * 보고서 문서 — 보고서 칸만(구성 없음).
     *
     * @param  array<string, mixed>  $report
     */
    public static function reportJson(array $report): string
    {
        return self::encode(['report' => $report]);
    }

    /**
     * 결과 문서 — 정제된 구성(`--result` 파일에만 쓴다).
     *
     * @param  array<string, mixed>  $config
     */
    public static function resultJson(array $config): string
    {
        return self::encode($config);
    }

    /**
     * 요약 줄(표준오류) — 입력 상태·섹션·블록 수·결과(1e-2, 4-3). 이름·건수만, 구성 원문 없음.
     *
     * @param  array<string, mixed>  $r  보고서
     */
    public static function summary(array $r): string
    {
        $result = match (true) {
            ($r['written'] ?? false) === true => HomeWidgetsImporter::APPLY_WRITTEN.'(백업 '.(is_int($r['backup_id'] ?? null) ? $r['backup_id'] : '없음').')',
            is_string($r['apply'] ?? null) => $r['apply'].' — 쓰지 않음',
            default => '쓰지 않음',
        };
        $state = in_array($r['state'] ?? null, [HomeWidgetsImporter::STATE_STORED, HomeWidgetsImporter::STATE_DEFAULTS, HomeWidgetsImporter::STATE_FILE], true) ? $r['state'] : '?';

        return '입력: '.$state.' / 섹션: '.(int) ($r['sections'] ?? 0).' / 블록: '.(int) ($r['blocks'] ?? 0).' / 결과: '.$result;
    }

    /**
     * 게시판 목록 → slug => id(처음 것 — 프리셋 적용의 `??=` 와 같은 규칙). 빈 slug·0 이하 id 는 뺀다. 순수 함수.
     *
     * @param  iterable<array{id: int, slug: string}>  $boards
     * @return array<string, int>
     */
    public static function idBySlug(iterable $boards): array
    {
        $out = [];
        foreach ($boards as $board) {
            $slug = (string) ($board['slug'] ?? '');
            $id = (int) ($board['id'] ?? 0);
            if ($slug !== '' && $id > 0) {
                $out[$slug] ??= $id;
            }
        }

        return $out;
    }

    /**
     * 열린 파일에 쓰고 닫는다.
     *
     * @param  resource  $handle
     */
    public static function write($handle, string $text): bool
    {
        $ok = fwrite($handle, $text."\n") !== false;

        return fclose($handle) && $ok;
    }

    /**
     * 이번 실행이 만든 파일을 버린다(실패 경로 — 비었거나 쓰다 만 파일을 남기지 않는다).
     *
     * @param  resource|false|null  $handle
     */
    public static function discard($handle, string $path): void
    {
        if (is_resource($handle)) {
            fclose($handle);
        }
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }
}
