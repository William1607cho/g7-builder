<?php

namespace Plugins\G7\Builder\Support;

use App\Seo\Contracts\SeoCacheManagerInterface;
use Illuminate\Support\Facades\DB;

/**
 * 일반 페이지(`page/show`) 봇 SEO 캐시 비우기 — 한 곳(2b).
 *
 * 묶음이 들어간 일반 페이지의 봇 화면은 묶음 게시본·블록 데이터가 바뀌면 낡는다. 어느 페이지에 어느 묶음이 들었는지 색인이 없으므로
 * 레이아웃 단위로 비운다(`invalidateByLayout('page/show')`, 페이지 모듈 SEO 캐시 리스너와 같은 공개 수단).
 *
 * - 비우기는 늘 **커밋 뒤**다(`DB::afterCommit` — 트랜잭션 밖이면 바로). 커밋 전에 비우면 그 틈의 봇 요청이 옛 데이터로 다시 채운다.
 * - 실패는 경고 로그(사유 키·예외 클래스)만 남기고 삼킨다 — 저장을 되돌리지 않고 호출한 쪽 응답도 성공 그대로다.
 */
final class PageShowCache
{
    public const LAYOUT = 'page/show';

    public static function invalidate(): void
    {
        try {
            DB::afterCommit(static function (): void {
                try {
                    app(SeoCacheManagerInterface::class)->invalidateByLayout(self::LAYOUT);
                } catch (\Throwable $e) {
                    SafeLog::warning('page show cache invalidation failed', $e);
                }
            });
        } catch (\Throwable $e) {
            SafeLog::warning('page show cache invalidation failed', $e);
        }
    }
}
