<?php

use Illuminate\Support\Facades\Route;
use Plugins\G7\Builder\Http\Controllers\Admin\BundleAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\IconAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\ImageAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\LinkAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\MediaCheckController;
use Plugins\G7\Builder\Http\Controllers\Admin\PageAdminController;
use Plugins\G7\Builder\Http\Controllers\Admin\PresetAdminController;
use Plugins\G7\Builder\Http\Controllers\IconController;
use Plugins\G7\Builder\Http\Controllers\ImageController;
use Plugins\G7\Builder\Http\Controllers\PageController;
use Plugins\G7\Builder\Providers\BuilderServiceProvider;
use Plugins\G7\Builder\Schema\IconRef;
use Plugins\G7\Builder\Schema\ImageRef;
use Plugins\G7\Builder\Support\PageKeys;

/*
 * g7-builder plugin API routes
 *
 * URL prefix: /api/plugins/g7-builder (applied by PluginRouteServiceProvider)
 * A page key is `home` or `embed-<name>` (constraint PageKeys::ROUTE_PATTERN; template-only routes
 * PageKeys::EMBED_ROUTE_PATTERN). Anything else does not match the route: 404.
 * Whether a template exists is for the controller (public: unknown name and no published layout give the same empty
 * answer; admin: 404).
 *
 * Every answer on this path (errors too) gets `Cache-Control: private, no-store` + `Vary: Authorization` — at the end
 * of the request, not as route middleware ({@see \Plugins\G7\Builder\Http\Middleware\NoStoreResponse}).
 * Exception: a found uploaded icon or image file (`icons.show`, `images.show`, 200) gets a long public cache header — an
 * icon's name is made from its stored content, an image's name is random and never written over.
 * Named rate limiters are declared in {@see BuilderServiceProvider}.
 */

// Public screen data — published layouts only (home: a signed-in user with the permission gets the draft with ?draft=1;
// templates: the published layout for the builder permission only). The core's public read convention: optional.sanctum + throttle:600,1.
Route::get('pages/{page}', [PageController::class, 'show'])
    ->where('page', PageKeys::ROUTE_PATTERN)
    ->middleware(['optional.sanctum', 'throttle:600,1'])
    ->name('pages.show');

// Uploaded icons for visitors — read only, file name shape fixed (32 hex + png|webp|jpg)
Route::get('icons/{name}', [IconController::class, 'show'])
    ->where('name', IconRef::ROUTE_PATTERN)
    ->middleware(['throttle:'.BuilderServiceProvider::ICON_READ_LIMIT])
    ->name('icons.show');

// Stored copies of uploaded images for visitors — read only, file name shape fixed (random value + size of the largest stored copy + copy)
Route::get('images/{name}', [ImageController::class, 'show'])
    ->where('name', ImageRef::ROUTE_PATTERN)
    ->middleware(['throttle:'.BuilderServiceProvider::IMAGE_READ_LIMIT])
    ->name('images.show');

// Admin editing API — the core middleware decides (the same shape as the home-widgets and easy-topmenu admin APIs).
Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'permission:admin,g7-builder.pages.manage'])->group(function () {
    Route::get('pages/{page}/draft', [PageAdminController::class, 'showDraft'])
        ->where('page', PageKeys::ROUTE_PATTERN)
        ->name('pages.draft.show');

    Route::put('pages/{page}/draft', [PageAdminController::class, 'saveDraft'])
        ->where('page', PageKeys::ROUTE_PATTERN)
        ->name('pages.draft.save');

    Route::delete('pages/{page}/draft', [PageAdminController::class, 'discardDraft'])
        ->where('page', PageKeys::ROUTE_PATTERN)
        ->name('pages.draft.discard');

    // Direct edit — save straight into the published layout (the one before goes to the history)
    Route::put('pages/{page}/published', [PageAdminController::class, 'saveDirect'])
        ->where('page', PageKeys::ROUTE_PATTERN)
        ->name('pages.published.save');

    // Draft edit — copy the published layout into the draft
    Route::post('pages/{page}/draft/copy', [PageAdminController::class, 'copyToDraft'])
        ->where('page', PageKeys::ROUTE_PATTERN)
        ->name('pages.draft.copy');

    Route::post('pages/{page}/publish', [PageAdminController::class, 'publish'])
        ->where('page', PageKeys::ROUTE_PATTERN)
        ->name('pages.publish');

    Route::get('pages/{page}/history', [PageAdminController::class, 'history'])
        ->where('page', PageKeys::ROUTE_PATTERN)
        ->name('pages.history.index');

    Route::post('pages/{page}/history/{historyId}/restore', [PageAdminController::class, 'restore'])
        ->where('page', PageKeys::ROUTE_PATTERN)
        ->whereNumber('historyId')
        ->name('pages.history.restore');

    // Apply a preset to the draft (body `preset` — the layout before is backed up in the history, the published one is kept)
    Route::post('pages/{page}/preset', [PageAdminController::class, 'applyPreset'])
        ->where('page', PageKeys::ROUTE_PATTERN)
        ->name('pages.preset.apply');

    // Template list and creation
    Route::get('bundles', [BundleAdminController::class, 'index'])
        ->name('bundles.index');

    Route::post('bundles', [BundleAdminController::class, 'store'])
        ->name('bundles.store');

    // Change a template's display name — template keys only (no way in for home). There is no way in to change the name (key).
    Route::patch('bundles/{page}', [BundleAdminController::class, 'updateLabel'])
        ->where('page', PageKeys::EMBED_ROUTE_PATTERN)
        ->name('bundles.label');

    // Delete a template — template keys only (no way in for home)
    Route::delete('bundles/{page}', [BundleAdminController::class, 'destroy'])
        ->where('page', PageKeys::EMBED_ROUTE_PATTERN)
        ->name('bundles.destroy');

    // Board chips: active boards' id, slug and name only
    Route::get('boards', [PageAdminController::class, 'boards'])
        ->name('boards.index');

    // Page linking: pages with template codes; put a template's code into a page body / take it out
    // (page edit right is checked per page by PageLinks; home has no code)
    Route::get('links', [LinkAdminController::class, 'index'])
        ->name('links.index');

    Route::post('pages/{page}/links', [LinkAdminController::class, 'link'])
        ->where('page', PageKeys::EMBED_ROUTE_PATTERN)
        ->name('pages.links.store');

    Route::delete('pages/{page}/links/{pageId}', [LinkAdminController::class, 'unlink'])
        ->where(['page' => PageKeys::EMBED_ROUTE_PATTERN, 'pageId' => '[0-9]{1,9}'])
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
        ->middleware('throttle:'.BuilderServiceProvider::ICON_UPLOAD_LIMIT)
        ->name('icons.store');

    Route::delete('icons/{name}', [IconAdminController::class, 'destroy'])
        ->where('name', IconRef::ROUTE_PATTERN)
        ->name('icons.destroy');

    // Uploaded images: list with sizes and usage, upload (checked, stored as resized copies), delete by hand
    Route::get('images', [ImageAdminController::class, 'index'])
        ->name('images.index');

    Route::post('images', [ImageAdminController::class, 'store'])
        ->middleware('throttle:'.BuilderServiceProvider::IMAGE_UPLOAD_LIMIT)
        ->name('images.store');

    Route::delete('images/{name}', [ImageAdminController::class, 'destroy'])
        ->where('name', ImageRef::BASE_ROUTE_PATTERN)
        ->name('images.destroy');

    // What the builder makes of a YouTube address or a Google Maps code (the string is read, nothing is fetched)
    Route::post('media-check', [MediaCheckController::class, 'check'])
        ->middleware('throttle:'.BuilderServiceProvider::MEDIA_CHECK_LIMIT)
        ->name('media.check');
});
