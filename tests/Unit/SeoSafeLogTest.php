<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Support\SafeLog;

/*
 * Logs hold only the exception class name, code and a short reason key set by the builder — no exception message,
 * SQL, bound values or request values. A fake exception imitating an SQL one (SQL and bound values in the message) is
 * thrown and the fake log (Log::$records) must not contain that text. The bot path helpers are those of
 * SeoDegradedTest; the test data are fake values only.
 */

/** Imitates an SQL exception — like the core QueryException: SQL and bound values in the message, an SQLSTATE string as code */
final class G7bFakeQueryException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('SQLSTATE[23000]: Integrity constraint violation (Connection: mysql, SQL: insert into `g7_builder_pages` (`config`) values ({"title":"가짜비밀제목"}))');
        $this->code = '23000';
    }
}

/** All log records as one string (for searching) */
function g7b_log_text(): string
{
    return json_encode(Log::$records, JSON_UNESCAPED_UNICODE) ?: '';
}

/** Text that must never reach the log */
function g7b_log_forbidden(): array
{
    return ['SQLSTATE', 'insert into', 'g7_builder_pages', '가짜비밀제목', 'Connection', 'values'];
}

T::case('4-4 SafeLog — 맥락은 사유 키·예외 클래스·코드(+허용 칸)만, 메시지·바인딩 값 없음', function (): void {
    Log::$records = [];
    SafeLog::warning('block data failed', new G7bFakeQueryException, ['type' => 'recent', 'raw' => '<b>가짜비밀제목</b>', 'Bad Name' => 'x', 'n' => 3, 'arr' => ['x']]);
    T::same([['warning', '[g7-builder] block data failed', ['reason' => 'block data failed', 'exception' => 'G7bFakeQueryException', 'code' => '23000', 'type' => 'recent', 'raw' => '?', 'n' => 3, 'arr' => '?']]], Log::$records, '기록 모양');
    foreach (g7b_log_forbidden() as $s) {
        T::same(false, str_contains(g7b_log_text(), $s), '로그에 없음: '.$s);
    }
    Log::$records = [];
    SafeLog::error('Not A Key!', new class('가짜비밀제목', 7) extends RuntimeException {});
    $ctx = Log::$records[0][2];
    T::same(['error', '[g7-builder] ?'], [Log::$records[0][0], Log::$records[0][1]], '사유 키 모양이 아니면 ?');
    T::same('RuntimeException@anonymous', $ctx['exception'], '익명 클래스는 파일 경로 없이');
    T::same(7, $ctx['code'], '정수 코드');
    T::same(0, SafeLog::context('x', new class('m') extends RuntimeException {
        public function __construct(string $m)
        {
            parent::__construct($m);
            $this->code = 'bad code; drop';
        }
    })['code'], '코드가 영숫자 10자 밖이면 0');
    T::same(false, str_contains(g7b_log_text(), '가짜비밀제목'), '익명 예외 메시지도 없음');
    Log::$records = [];
});

T::case('4-4 실제 경로 — 봇 리스너 채우기 전체 예외·블록 하나 예외(SQL 예외 흉내) → 로그에 메시지 없음', function (): void {
    $published = new class {
        public function view(string $page): array
        {
            return g7b_login_view();
        }
    };
    $throwing = new class {
        public function fill(array $view, string $page, int $rev, bool $draft, \Plugins\G7\Builder\Data\Audience $aud, string $preset = '-'): array
        {
            throw new G7bFakeQueryException;
        }
    };
    Log::$records = [];
    g7b_degraded_run($published, $throwing);
    T::same('[g7-builder] bot home context failed', Log::$records[0][1] ?? null, '봇 리스너 로그 메시지(1e-2 와 같은 글자)');
    T::same(['reason', 'exception', 'code'], array_keys(Log::$records[0][2] ?? []), '봇 리스너 맥락 칸 = 사유·종류·코드');

    Cache::$store = [];
    $cache = new BlockDataCache;
    $boards = new \Plugins\G7\Builder\Data\BoardPostsSource(new \Modules\Sirsoft\Board\Services\BoardService, $cache);
    $contracts = new \Plugins\G7\Builder\Data\ExtensionContract(new G7bLoginPlugins);
    $failing = new \Plugins\G7\Builder\View\BlockDataService(\Plugins\G7\Builder\Schema\BlockRegistry::defaults(), $boards, $contracts, $cache,
        static function (string $class) {
            throw new G7bFakeQueryException;
        });
    g7b_degraded_run($published, $failing);
    $blocks = array_values(array_filter(Log::$records, static fn (array $r): bool => $r[1] === '[g7-builder] block data failed'));
    T::true($blocks !== [], '블록 예외 로그가 남음');
    T::same(['reason', 'exception', 'code', 'type'], array_keys($blocks[0][2] ?? []), '블록 로그 맥락 칸 = 사유·종류·코드·블록 종류');
    foreach (g7b_log_forbidden() as $s) {
        T::same(false, str_contains(g7b_log_text(), $s), '실제 경로 로그에 없음: '.$s);
    }
    Log::$records = [];
    Cache::$store = [];
});

T::case('4-4 전수 — src 에 예외 메시지(getMessage)·코어 report()·직접 Log 호출이 SafeLog 밖에 0', function (): void {
    $root = dirname(__DIR__, 2).'/src';
    $hits = ['getMessage' => [], 'report' => [], 'Log' => []];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $rel = substr($file->getPathname(), strlen($root) + 1);
        $src = (string) file_get_contents($file->getPathname());
        if (preg_match('/->getMessage\s*\(/', $src) === 1) {
            $hits['getMessage'][] = $rel;
        }
        if ($rel !== 'Support/SafeLog.php' && preg_match('/(?<![\w>:])report\s*\(/', $src) === 1) {
            $hits['report'][] = $rel;
        }
        if ($rel !== 'Support/SafeLog.php' && preg_match('/(?<![\w\\\\])Log::|Facades\\\\Log\b|logger\s*\(/', $src) === 1) {
            $hits['Log'][] = $rel;
        }
    }
    T::same(['getMessage' => [], 'report' => [], 'Log' => []], $hits, '0 건(파일 목록)');
});
