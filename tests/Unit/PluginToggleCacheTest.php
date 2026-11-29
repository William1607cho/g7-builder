<?php

/*
 * 빌더 켜기·끄기의 일반 페이지(page/show) 봇 캐시 비우기 시점.
 *
 * 코어는 플러그인의 activate()/deactivate() 를 **먼저** 부르고, 그 뒤에 상태 기록·레이아웃 확장 등록/해제·미들웨어 색인 비우기·
 * 훅 캐시 굽기·after 훅을 한다. 그 사이의 봇 렌더가 옛 상태를 캐시에 남길 수 있으므로, 지금 비우기에 더해 요청(명령) 끝
 * (`app()->terminating()` — 웹은 응답 뒤, artisan 은 명령 끝)에 한 번 더 비운다.
 * plugin.php 원문을 이름공간만 바꿔 읽고(변이 사본도 같은 방식), 코어 순서를 흉내 낸 흐름에서 비우기가 언제 불렸는지 남긴다.
 */

require_once dirname(__DIR__).'/stubs/FrameworkStubs.php';
require_once dirname(__DIR__).'/stubs/DbStubs.php';
require_once dirname(__DIR__).'/stubs/PluginStubs.php';

/** 비우기가 불린 단계를 남기는 가짜 봇 캐시 관리자 */
final class G7bPhaseRecorder
{
    public static string $phase = '';

    /** @var list<string> */
    public array $calls = [];

    public bool $throw = false;

    public function invalidateByLayout(string $layout): int
    {
        $this->calls[] = self::$phase.':'.$layout;
        if ($this->throw) {
            throw new RuntimeException('가짜 캐시 실패 /secret/path');
        }

        return 0;
    }
}

/** plugin.php 원문을 이름공간만 바꿔 읽는다 — $mutate 로 글자를 바꾼 변이 사본도 만든다. 클래스 이름을 돌려준다. */
function g7b_plugin_variant(string $ns, ?Closure $mutate = null): string
{
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/plugin.php');
    $src = str_replace('namespace Plugins\\G7\\Builder;', 'namespace '.$ns.';', $src, $count);
    T::same(1, $count, '이름공간 줄 1개');
    if ($mutate !== null) {
        $before = $src;
        $src = $mutate($src);
        T::true($src !== $before, $ns.': 변이 자리 있음');
    }
    eval('?>'.$src);

    return $ns.'\\Plugin';
}

/**
 * 코어 켜기·끄기 순서 흉내(PluginManager::activatePlugin·deactivatePlugin, 7.2.0):
 * 플러그인 메서드 → 코어 뒤처리(상태 기록·레이아웃 확장 등록/해제·미들웨어 색인 비우기·훅 캐시 굽기·after 훅) → 응답 → terminate.
 *
 * @return list<string> 비우기 호출마다 「단계:레이아웃」
 */
function g7b_toggle_trace(string $class, string $method, G7bPhaseRecorder $rec): array
{
    $GLOBALS['g7b_app']['App\\Seo\\Contracts\\SeoCacheManagerInterface'] = $rec;
    G7bApp::$terminating = [];
    G7bPhaseRecorder::$phase = 'plugin';
    $ok = (new $class)->{$method}();
    T::same(true, $ok, $method.'() 성공');
    G7bPhaseRecorder::$phase = 'core';
    // (코어 뒤처리 — 이 단계에 비우기가 불리면 그 뒤의 처리 전이라 소용이 없다)
    G7bPhaseRecorder::$phase = 'terminate';
    G7bApp::terminate();
    unset($GLOBALS['g7b_app']['App\\Seo\\Contracts\\SeoCacheManagerInterface']);
    G7bPhaseRecorder::$phase = '';

    return $rec->calls;
}

const G7B_TOGGLE_WANT = ['plugin:page/show', 'terminate:page/show'];

T::case('빌더 켜기·끄기 — 지금 1회 + 코어 뒤처리를 모두 마친 요청 끝에 1회 더(page/show)', function (): void {
    $class = g7b_plugin_variant('G7bPluginReal');
    foreach (['activate', 'deactivate'] as $method) {
        T::same(G7B_TOGGLE_WANT, g7b_toggle_trace($class, $method, new G7bPhaseRecorder), $method.': 비우기 차례');
    }
});

T::case('빌더 켜기·끄기 — 바깥 트랜잭션 안이어도 지금 비우기는 커밋 뒤, 요청 끝 비우기는 그대로', function (): void {
    $class = 'G7bPluginReal\\Plugin';
    $rec = new G7bPhaseRecorder;
    $GLOBALS['g7b_app']['App\\Seo\\Contracts\\SeoCacheManagerInterface'] = $rec;
    G7bApp::$terminating = [];
    G7bPhaseRecorder::$phase = 'tx';
    Illuminate\Support\Facades\DB::transaction(static function () use ($class, $rec): void {
        (new $class)->activate();
        T::same([], $rec->calls, '커밋 전 0회');
    });
    G7bPhaseRecorder::$phase = 'terminate';
    G7bApp::terminate();
    T::same(['tx:page/show', 'terminate:page/show'], $rec->calls, '커밋 뒤 1회 + 요청 끝 1회');
    unset($GLOBALS['g7b_app']['App\\Seo\\Contracts\\SeoCacheManagerInterface']);
    G7bPhaseRecorder::$phase = '';
});

T::case('빌더 켜기·끄기 — 비우기 실패는 켜기·끄기를 막지 않고 경고 로그(사유 키·예외 클래스·코드만)', function (): void {
    $class = 'G7bPluginReal\\Plugin';
    foreach (['activate', 'deactivate'] as $method) {
        $rec = new G7bPhaseRecorder;
        $rec->throw = true;
        $before = count(Illuminate\Support\Facades\Log::$records);
        T::same(G7B_TOGGLE_WANT, g7b_toggle_trace($class, $method, $rec), $method.': 실패해도 두 번 다 시도');
        $logs = array_slice(Illuminate\Support\Facades\Log::$records, $before);
        T::same(2, count($logs), $method.': 경고 2건');
        foreach ($logs as $log) {
            T::same('warning', $log[0], '수준');
            T::same(['reason', 'exception', 'code'], array_keys((array) $log[2]), '맥락 칸은 사유 키·예외 클래스·코드만');
            T::same('RuntimeException', $log[2]['exception'] ?? null, '예외 클래스');
            T::true(! str_contains((string) json_encode($log, JSON_UNESCAPED_UNICODE), '가짜 캐시 실패'), '예외 메시지 없음');
        }
    }
});

T::case('빌더 켜기·끄기 — 요청 끝 콜백은 코어 클래스만 부른다(꺼진 뒤·업데이트 1회차 옛 클래스 주의)', function (): void {
    $src = (string) file_get_contents(dirname(__DIR__, 2).'/plugin.php');
    T::same(1, substr_count($src, 'app()->terminating('), '요청 끝 콜백 등록 1곳(forgetPageShowCache 안)');
    T::same(2, substr_count($src, 'self::forgetPageShowCache();'), 'activate·deactivate 두 곳');
    $body = substr($src, (int) strpos($src, 'private static function forgetPageShowCache'));
    $body = substr($body, 0, (int) strpos($body, 'public function deactivate'));
    // 빌더 src 클래스는 `Plugins\G7\…` 또는 이 이름공간 기준 상대 이름(`Support\…` 등 — 앞에 역슬래시 없음)으로만 쓸 수 있다
    $srcRef = '/(?<![\\\\\w])(Support|Store|View|Data|Embed|Schema|Http|Listeners)\\\\|Plugins\\\\G7|PageShowCache::|SafeLog::/';
    T::same(0, preg_match($srcRef, $body), '빌더 src 클래스 0');
    T::same(1, preg_match($srcRef, 'x Support\\PageShowCache::invalidate();'), '측정식 시험: 상대 이름은 잡음');
    T::same(0, preg_match($srcRef, 'x \\Illuminate\\Support\\Facades\\Log::warning();'), '측정식 시험: 코어 이름은 안 잡음');
});

T::case('빌더 켜기·끄기 — 변이 시험: 요청 끝 비우기를 빼거나 바로 돌리거나 다른 레이아웃이면 잡힌다', function (): void {
    $mutants = [
        'G7bPluginMutNoEnd' => static fn (string $s): string => str_replace('app()->terminating(', '(static fn (\\Closure $f) => null)(', $s),
        'G7bPluginMutNow' => static fn (string $s): string => str_replace('app()->terminating(', '(static fn (\\Closure $f) => $f())(', $s),
        'G7bPluginMutLayout' => static fn (string $s): string => str_replace("invalidateByLayout('page/show')", "invalidateByLayout('page/list')", $s),
    ];
    foreach ($mutants as $ns => $mutate) {
        $class = g7b_plugin_variant($ns, $mutate);
        $caught = false;
        foreach (['activate', 'deactivate'] as $method) {
            $caught = $caught || g7b_toggle_trace($class, $method, new G7bPhaseRecorder) !== G7B_TOGGLE_WANT;
        }
        T::true($caught, "변이 {$ns} 잡힘");
    }
});
