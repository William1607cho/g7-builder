<?php

use Illuminate\Support\Facades\Route;
use Plugins\G7\Builder\Http\Controllers\Admin\BundleAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\IconAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\LinkAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\PageAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\PresetAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\ImageAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\MediaCheckController;
use Plugins\G7\Builder\Http\Controllers\IconController;
use Plugins\G7\Builder\Http\Controllers\ImageController;
use Plugins\G7\Builder\Http\Controllers\PageController;
use Plugins\G7\Builder\Schema\ImageRef;

/*
 * g7-builder 플러그인 API 라우트
 *
 * URL prefix: /api/plugins/g7-builder  (PluginRouteServiceProvider 자동 적용)
 * 페이지 키는 `home` 또는 `embed-<이름>` 모양(제약 문자열 = PageKeys::ROUTE_PATTERN). 그 밖은 라우트가 맞지 않아 404.
 * 묶음이 있는지는 컨트롤러가 본다(공개: 없는 이름·게시본 없음 = 같은 빈 응답, 관리자: 404).
 *
 * 이 경로의 모든 응답(오류 포함)에 `Cache-Control: private, no-store` + `Vary: Authorization` 을 붙인다 —
 * 라우트 미들웨어가 아니라 요청 처리 끝 이벤트에서({@see \Plugins\G7\Builder\Http\Middleware\NoStoreResponse}).
 * Exception: a found uploaded icon or image file (`icons.show`, `images.show`, 200) gets a long public cache header — an
 * icon's name is made from its stored content, an image's name is random and never written over.
 */

// 공개 페이지 화면 데이터 — 게시본만(홈은 권한 있는 로그인 사용자의 ?draft=1 이 초안, 묶음은 늘 게시본). 코어 공개 조회 관례: optional.sanctum + throttle:600,1.
Route::get('pages/{page}', [PageController::class, 'show'])
    ->where('page', 'home|embed-[a-z0-9-]{1,32}')
    ->middleware(['optional.sanctum', 'throttle:600,1'])
    ->name('pages.show');

// Uploaded icons for visitors — read only, file name shape fixed (32 hex + png|webp|jpg)
Route::get('icons/{name}', [IconController::class, 'show'])
    ->where('name', '[a-f0-9]{32}\.(png|webp|jpg)')
    ->middleware(['throttle:g7-builder-icons'])
    ->name('icons.show');

// Stored copies of uploaded images for visitors — read only, file name shape fixed (random value + size of the largest stored copy + copy)
Route::get('images/{name}', [ImageController::class, 'show'])
    ->where('name', ImageRef::ROUTE_PATTERN)
    ->middleware(['throttle:g7-builder-images'])
    ->name('images.show');

// 관리자 편집 API — 판정은 코어 미들웨어에 맡긴다(home-widgets·easy-topmenu 관리자 API 와 같은 형태).
Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'permission:admin,g7-builder.pages.manage'])->group(function () {
    Route::get('pages/{page}/draft', [PageAdminController::class, 'showDraft'])
        ->where('page', 'home|embed-[a-z0-9-]{1,32}')
        ->name('pages.draft.show');

    Route::put('pages/{page}/draft', [PageAdminController::class, 'saveDraft'])
        ->where('page', 'home|embed-[a-z0-9-]{1,32}')
        ->name('pages.draft.save');

    Route::delete('pages/{page}/draft', [PageAdminController::class, 'discardDraft'])
        ->where('page', 'home|embed-[a-z0-9-]{1,32}')
        ->name('pages.draft.discard');

    // 0.8.0: direct edit — save straight into the published layout (the one before goes to the history)
    Route::put('pages/{page}/published', [PageAdminController::class, 'saveDirect'])
        ->where('page', 'home|embed-[a-z0-9-]{1,32}')
        ->name('pages.published.save');

    // 0.8.0: draft edit — copy the published layout into the draft
    Route::post('pages/{page}/draft/copy', [PageAdminController::class, 'copyToDraft'])
        ->where('page', 'home|embed-[a-z0-9-]{1,32}')
        ->name('pages.draft.copy');

    Route::post('pages/{page}/publish', [PageAdminController::class, 'publish'])
        ->where('page', 'home|embed-[a-z0-9-]{1,32}')
        ->name('pages.publish');

    Route::get('pages/{page}/history', [PageAdminController::class, 'history'])
        ->where('page', 'home|embed-[a-z0-9-]{1,32}')
        ->name('pages.history.index');

    Route::post('pages/{page}/history/{historyId}/restore', [PageAdminController::class, 'restore'])
        ->where('page', 'home|embed-[a-z0-9-]{1,32}')
        ->whereNumber('historyId')
        ->name('pages.history.restore');

    // 1d-2: 프리셋을 초안에 적용(본문 preset — 적용 전 구성은 이력에 자동 백업, 게시본은 그대로)
    Route::post('pages/{page}/preset', [PageAdminController::class, 'applyPreset'])
        ->where('page', 'home|embed-[a-z0-9-]{1,32}')
        ->name('pages.preset.apply');

    // 묶음 목록·만들기
    Route::get('bundles', [BundleAdminController::class, 'index'])
        ->name('bundles.index');

    Route::post('bundles', [BundleAdminController::class, 'store'])
        ->name('bundles.store');

    // 묶음 표시 이름 바꾸기 — 묶음 키만(홈은 입구 없음). 이름(키)을 바꾸는 입구는 두지 않는다.
    Route::patch('bundles/{page}', [BundleAdminController::class, 'updateLabel'])
        ->where('page', 'embed-[a-z0-9-]{1,32}')
        ->name('bundles.label');

    // 묶음 지우기 — 묶음 키만(홈은 입구 없음)
    Route::delete('bundles/{page}', [BundleAdminController::class, 'destroy'])
        ->where('page', 'embed-[a-z0-9-]{1,32}')
        ->name('bundles.destroy');

    // 1c: 게시판 선택 칩 목록(활성 게시판 id·slug·이름만)
    Route::get('boards', [PageAdminController::class, 'boards'])
        ->name('boards.index');

    // Page linking: pages with template codes; put a template's code into a page body / take it out
    // (page edit right is checked per page by PageLinks; home has no code)
    Route::get('links', [LinkAdminController::class, 'index'])
        ->name('links.index');

    Route::post('pages/{page}/links', [LinkAdminController::class, 'link'])
        ->where('page', 'embed-[a-z0-9-]{1,32}')
        ->name('pages.links.store');

    Route::delete('pages/{page}/links/{pageId}', [LinkAdminController::class, 'unlink'])
        ->where(['page' => 'embed-[a-z0-9-]{1,32}', 'pageId' => '[0-9]{1,9}'])
        ->name('pages.links.destroy');

    // Preset slots 1–4: the four cards; overwrite a slot with a template's saved layout; back to the bundled default
    Route::get('presets', [PresetAdminController::class, 'index'])
        ->name('presets.index');

    Route::put('presets/{slot}', [PresetAdminController::class, 'overwrite'])
        ->where('slot', '[1234]')
        ->name('presets.overwrite');

    Route::delete('presets/{slot}', [PresetAdminController::class, 'reset'])
        ->where('slot', '[1234]')
        ->name('presets.reset');

    // Uploaded icons: list with usage, upload (checked and encoded again), delete by hand
    Route::get('icons', [IconAdminController::class, 'index'])
        ->name('icons.index');

    Route::post('icons', [IconAdminController::class, 'store'])
        ->middleware('throttle:g7-builder-icon-upload')
        ->name('icons.store');

    Route::delete('icons/{name}', [IconAdminController::class, 'destroy'])
        ->where('name', '[a-f0-9]{32}\.(png|webp|jpg)')
        ->name('icons.destroy');

    // Uploaded images: list with sizes and usage, upload (checked, stored as resized copies), delete by hand
    Route::get('images', [ImageAdminController::class, 'index'])
        ->name('images.index');

    Route::post('images', [ImageAdminController::class, 'store'])
        ->middleware('throttle:g7-builder-image-upload')
        ->name('images.store');

    Route::delete('images/{name}', [ImageAdminController::class, 'destroy'])
        ->where('name', ImageRef::BASE_ROUTE_PATTERN)
        ->name('images.destroy');

    // What the builder makes of a YouTube address or a Google Maps code (the string is read, nothing is fetched)
    Route::post('media-check', [MediaCheckController::class, 'check'])
        ->middleware('throttle:g7-builder-media-check')
        ->name('media.check');
});
