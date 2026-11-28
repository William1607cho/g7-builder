<?php

use Illuminate\Support\Facades\Route;
use Plugins\G7\Builder\Http\Controllers\Admin\PageAdminController;
use Plugins\G7\Builder\Http\Controllers\PageController;

/*
 * g7-builder 플러그인 API 라우트
 *
 * URL prefix: /api/plugins/g7-builder  (PluginRouteServiceProvider 자동 적용)
 * 페이지 키는 허용 목록(home)만 받는다. 그 밖은 라우트가 맞지 않아 404.
 *
 * 1d-1(명령서 4-2): 이 경로의 모든 응답(오류 포함)에 `Cache-Control: private, no-store` + `Vary: Authorization` 을 붙인다 —
 * 라우트 미들웨어가 아니라 요청 처리 끝 이벤트에서({@see \Plugins\G7\Builder\Http\Middleware\NoStoreResponse}).
 */

// 공개 페이지 화면 데이터 — 게시본만(권한 있는 로그인 사용자의 ?draft=1 은 초안). 코어 공개 조회 관례: optional.sanctum + throttle:600,1.
Route::get('pages/{page}', [PageController::class, 'show'])
    ->where('page', 'home')
    ->middleware(['optional.sanctum', 'throttle:600,1'])
    ->name('pages.show');

// 관리자 편집 API — 판정은 코어 미들웨어에 맡긴다(home-widgets·easy-topmenu 관리자 API 와 같은 형태).
Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'permission:admin,g7-builder.pages.manage'])->group(function () {
    Route::get('pages/{page}/draft', [PageAdminController::class, 'showDraft'])
        ->where('page', 'home')
        ->name('pages.draft.show');

    Route::put('pages/{page}/draft', [PageAdminController::class, 'saveDraft'])
        ->where('page', 'home')
        ->name('pages.draft.save');

    Route::delete('pages/{page}/draft', [PageAdminController::class, 'discardDraft'])
        ->where('page', 'home')
        ->name('pages.draft.discard');

    Route::post('pages/{page}/publish', [PageAdminController::class, 'publish'])
        ->where('page', 'home')
        ->name('pages.publish');

    Route::get('pages/{page}/history', [PageAdminController::class, 'history'])
        ->where('page', 'home')
        ->name('pages.history.index');

    Route::post('pages/{page}/history/{historyId}/restore', [PageAdminController::class, 'restore'])
        ->where('page', 'home')
        ->whereNumber('historyId')
        ->name('pages.history.restore');

    // 1d-2: 프리셋을 초안에 적용(본문 preset — 적용 전 구성은 이력에 자동 백업, 게시본은 그대로)
    Route::post('pages/{page}/preset', [PageAdminController::class, 'applyPreset'])
        ->where('page', 'home')
        ->name('pages.preset.apply');

    // 1c: 게시판 선택 칩 목록(활성 게시판 id·slug·이름만)
    Route::get('boards', [PageAdminController::class, 'boards'])
        ->name('boards.index');
});
