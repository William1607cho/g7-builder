<?php

namespace Plugins\G7\Builder\Http\Controllers;

use App\Enums\PermissionType;
use App\Http\Controllers\Api\Base\PublicBaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugins\G7\Builder\Data\Audience;
use Plugins\G7\Builder\Data\BlockDataCache;
use Plugins\G7\Builder\Support\BuilderPermission;
use Plugins\G7\Builder\Support\PageKeys;
use Plugins\G7\Builder\Support\PreviewGate;
use Plugins\G7\Builder\Support\SafeLog;
use Plugins\G7\Builder\View\BlockDataService;
use Plugins\G7\Builder\View\DraftPageService;
use Plugins\G7\Builder\View\EmbedPageService;
use Plugins\G7\Builder\View\PresetPageService;
use Plugins\G7\Builder\View\PublishedPageService;

/**
 * 공개 페이지 화면 데이터 API — `GET /api/plugins/g7-builder/pages/{page}`.
 *
 * - 기본은 게시본이다. 게시본이 없으면 `has_sections: false` 와 빈 섹션 목록이다.
 * - `?draft=1`: 로그인 사용자가 빌더 권한(`g7-builder.pages.manage`)을 가졌을 때만 초안을 준다
 *   (데이터 캐시에 넣지 않고, 응답은 `Cache-Control: private, no-store`). 그 밖에는 게시본을 준다(403 을 주지 않는다).
 *   비회원은 판정 없이 게시본이다({@see \Plugins\G7\Builder\Support\DraftGate}).
 * - 1d-2 `?preset=<id>`(명령서 4-5, {@see PreviewGate}): 허용 목록 값이면 설정 없이 누구에게나 그 프리셋을 그린다(DB 쓰기 없음).
 *   `draft` 는 무시한다. 허용 목록 밖 값은 `?preset` 이 없는 것과 같다(입력값을 응답에 되돌려 쓰지 않는다).
 *   게시본이 없어도 그린다(같은 overlay 자리 — `has_sections: true`).
 * - 페이지 키는 라우트 제약으로 허용 목록만 받는다. 봇 화면은 같은 서비스를 컨텍스트 필터로 받는다.
 * - 1c: 뼈대에 게시판 블록 데이터를 요청마다 채운다({@see BlockDataService}, 호출자 기준 열람 권한).
 * - 묶음 키 `embed-<이름>` 은 게시본만({@see EmbedPageService}). 없는 이름·게시본 없음·형식 틀린 키는 같은 빈 응답(200).
 *   라우트 모양에 맞지 않는 키(대문자·다른 접두·33자 이상)는 라우트가 맞지 않아 404 — 이름이 있는지와 무관하다.
 */
class PageController extends PublicBaseController
{
    public function __construct(
        private readonly PublishedPageService $service,
        private readonly DraftPageService $drafts,
        private readonly BlockDataService $data,
        private readonly PresetPageService $presets,
        private readonly EmbedPageService $embeds,
    ) {
        parent::__construct();
    }

    public function show(Request $request, string $page): JsonResponse
    {
        // 홈이 아닌 키(묶음 `embed-<이름>`)는 게시본만 — `draft`·`preset` 은 보지 않는다. 홈 갈래는 아래 그대로.
        if ($page !== PageKeys::HOME) {
            $view = $this->embeds->view($page);

            return $this->success('common.success', $this->filled($view, $page, (int) ($view['revision'] ?? 0), false));
        }

        $can = static fn (object $user): bool => method_exists($user, 'hasPermission')
            && $user->hasPermission(BuilderPermission::MANAGE, PermissionType::Admin) === true;
        $choice = PreviewGate::decide(
            // 다듬기(TrimStrings) 전 원문 — 앞뒤 공백 거부(4-5)
            PreviewGate::rawQuery($request->server('QUERY_STRING'), 'preset'),
            $request->query('draft'),
            $request->user(),
            $can,
        );

        if ($choice['preset'] !== null) {
            // slot numbers: the overwritten slot only for the builder permission, else the bundled default
            $user = $request->user();
            $resolved = $this->presets->resolve($choice['preset'], $user !== null && $can($user));

            if ($resolved !== null) {
                $response = $this->success('common.success', $this->filled($resolved['view'], $page, 0, false, $resolved['tag']));

                if ($resolved['modified']) {
                    $response->headers->set('Cache-Control', 'private, no-store');
                }

                return $response;
            }
        }

        if (! $choice['draft']) {
            $view = $this->service->view($page);

            return $this->success('common.success', $this->filled($view, $page, (int) ($view['revision'] ?? 0), false));
        }

        $view = $this->drafts->view($page);
        $isDraft = ($view['is_draft'] ?? false) === true;
        $response = $this->success('common.success', $this->filled($view, $page, $isDraft ? 0 : (int) ($view['revision'] ?? 0), $isDraft));
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * 데이터 채우기 — 실패해도 화면을 깨뜨리지 않고 입력(`_data`)만 지운 뼈대를 준다.
     *
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    private function filled(array $view, string $page, int $revision, bool $draft, string $preset = BlockDataCache::NO_PRESET): array
    {
        try {
            // 사람 화면은 호출자 기준(봇 화면만 비회원 기준 — SeoHomeContextListener).
            return $this->data->fill($view, $page, $revision, $draft, Audience::caller(), $preset);
        } catch (\Throwable $e) {
            SafeLog::error('page data fill failed', $e);

            return BlockDataService::strip($view);
        }
    }
}
