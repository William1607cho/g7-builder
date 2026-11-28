<?php

namespace Plugins\G7\Builder\Listeners;

use App\Contracts\Extension\HookListenerInterface;
use App\Seo\Contracts\SeoCacheManagerInterface;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Data\ExtensionContract;
use Plugins\G7\Builder\Support\SafeLog;

/**
 * 블록 데이터 캐시 세대 올리기(1c).
 * 원본: g7-home-widgets v0.5.0 src/Listeners/HomeCacheGenerationListener.php(게시판 훅·애드온 활성 훅 부분 복사).
 *
 * - 글 작성·수정·삭제·블라인드·복원, 게시판 수정: 세대만 올린다. 봇 홈 캐시는 게시판 모듈이 같은 이벤트에서 지운다.
 *   세대를 함께 올려야 그 직후의 봇 재렌더가 옛 블록 데이터를 읽지 않는다({@see BlockDataCache}).
 * - g7-webzine-addon 활성·비활성: 웹진 블록이 웹진 ↔ 최근 게시물 대체로 바뀌므로 세대를 올리고 봇 홈 캐시를 지운다
 *   (코어는 비활성화 때 SEO 캐시를 비우지 않는다).
 */
class BlockDataGenerationListener implements HookListenerInterface
{
    public const BOARD_HOOKS = [
        'sirsoft-board.post.after_create',
        'sirsoft-board.post.after_update',
        'sirsoft-board.post.after_delete',
        'sirsoft-board.post.after_blind',
        'sirsoft-board.post.after_restore',
        'sirsoft-board.board.after_update',
    ];

    public const ADDON_TOGGLE_HOOKS = ['core.plugins.activated', 'core.plugins.after_deactivate'];

    public static function getSubscribedHooks(): array
    {
        $hooks = [];
        foreach (self::BOARD_HOOKS as $hook) {
            $hooks[$hook] = ['method' => 'onBoardDataChanged', 'priority' => 30];
        }
        foreach (self::ADDON_TOGGLE_HOOKS as $hook) {
            $hooks[$hook] = ['method' => 'onPluginToggled', 'priority' => 30];
        }

        return $hooks;
    }

    public function handle(...$args): void {}

    public function onBoardDataChanged(...$args): void
    {
        $this->bump();
    }

    /**
     * @param  mixed  $identifier  플러그인 식별자(문자열이 아니면 무시)
     */
    public function onPluginToggled(mixed $identifier = null, mixed ...$rest): void
    {
        if ($identifier !== ExtensionContract::WEBZINE) {
            return;
        }
        $this->bump();

        try {
            app(SeoCacheManagerInterface::class)->invalidateByLayout('home');
        } catch (\Throwable $e) {
            SafeLog::warning('home seo cache invalidation failed', $e);
        }
    }

    private function bump(): void
    {
        try {
            app(BlockDataCache::class)->bump();
        } catch (\Throwable $e) {
            SafeLog::warning('block data generation bump failed', $e);
        }
    }
}
