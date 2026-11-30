<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FactController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\PublishController;
use App\Http\Controllers\ResearchController;
use App\Http\Controllers\SourceController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WebsiteEditController;
use Illuminate\Support\Facades\Route;

// The home page just sends people to the dashboard.
// If they are not logged in, the "auth" middleware sends them on to the login page.
Route::get('/', function () {
    return redirect()->route('dashboard');
});

// PUBLIC pages (no login). Anyone can open a PUBLISHED website.
// The "where" lines reject odd-looking addresses before our code runs,
// and "throttle" limits how fast one visitor can load pages.
Route::get('/sites/{slug}', [PublicSiteController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:120,1')
    ->name('sites.show');
Route::get('/sites/{slug}/photos/{sourceId}', [PublicSiteController::class, 'photo'])
    ->where('slug', '[a-z0-9-]+')
    ->whereNumber('sourceId')
    ->middleware('throttle:300,1')
    ->name('sites.photo');

// Pages for people who are NOT logged in.
Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('register.store');

    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.attempt');
});

// Pages for logged-in users only.
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Create, show, edit, update and delete a business.
    // We skip "index" because the dashboard already lists businesses.
    // parameters(...) names the URL part {id} instead of {business}.
    Route::resource('businesses', BusinessController::class)
        ->except(['index'])
        ->parameters(['businesses' => 'id']);

    // Links and files that belong to a business.
    Route::post('/businesses/{id}/links', [SourceController::class, 'storeLink'])
        ->name('sources.links.store');
    Route::post('/businesses/{id}/files', [SourceController::class, 'storeFiles'])
        ->name('sources.files.store');
    Route::get('/businesses/{id}/sources/{sourceId}/file', [SourceController::class, 'showFile'])
        ->name('sources.file');
    Route::post('/businesses/{id}/sources/{sourceId}/extract', [SourceController::class, 'extract'])
        ->name('sources.extract');
    Route::delete('/businesses/{id}/sources/{sourceId}', [SourceController::class, 'destroy'])
        ->name('sources.destroy');

    // Phase 6: reading links and researching online.
    // Searches can cost money, so they are limited to a few per minute.
    Route::post('/businesses/{id}/sources/{sourceId}/read', [ResearchController::class, 'readLink'])
        ->middleware('throttle:20,1')
        ->name('sources.read');
    Route::post('/businesses/{id}/sources/{sourceId}/confirm', [ResearchController::class, 'confirmPlace'])
        ->name('sources.confirm');
    Route::post('/businesses/{id}/research/web', [ResearchController::class, 'searchWeb'])
        ->middleware('throttle:6,1')
        ->name('research.web');
    Route::post('/businesses/{id}/research/places', [ResearchController::class, 'searchPlaces'])
        ->middleware('throttle:6,1')
        ->name('research.places');

    // Phase 7: reviewing and confirming facts.
    Route::get('/businesses/{id}/facts', [FactController::class, 'index'])->name('facts.index');
    Route::post('/businesses/{id}/facts', [FactController::class, 'store'])->name('facts.store');
    Route::post('/businesses/{id}/facts/extract', [FactController::class, 'extract'])->name('facts.extract');
    Route::post('/businesses/{id}/facts/{factId}/confirm', [FactController::class, 'confirm'])->name('facts.confirm');
    Route::post('/businesses/{id}/facts/{factId}/reject', [FactController::class, 'reject'])->name('facts.reject');
    Route::delete('/businesses/{id}/facts/{factId}', [FactController::class, 'destroy'])->name('facts.destroy');

    // Phase 9 and 10: generating the website content and previewing the draft.
    // Every generation uses the AI, so it is limited to a few per minute.
    Route::get('/businesses/{id}/website', [WebsiteController::class, 'show'])->name('websites.show');
    Route::post('/businesses/{id}/website/generate', [WebsiteController::class, 'generate'])
        ->middleware('throttle:5,1')
        ->name('websites.generate');
    Route::get('/businesses/{id}/website/preview', [WebsiteController::class, 'preview'])
        ->name('websites.preview');

    // Phase 11: editing, regenerating one section, refreshing facts and restoring versions.
    Route::put('/businesses/{id}/website/sections/{section}', [WebsiteEditController::class, 'update'])
        ->name('websites.sections.update');
    Route::post('/businesses/{id}/website/sections/{section}/regenerate', [WebsiteEditController::class, 'regenerate'])
        ->middleware('throttle:10,1')
        ->name('websites.sections.regenerate');
    Route::post('/businesses/{id}/website/refresh-facts', [WebsiteEditController::class, 'refreshFacts'])
        ->name('websites.facts.refresh');
    Route::post('/businesses/{id}/website/revisions/{revisionId}/restore', [WebsiteEditController::class, 'restore'])
        ->name('websites.revisions.restore');

    // Phase 12: publishing.
    Route::get('/businesses/{id}/website/publish', [PublishController::class, 'show'])
        ->name('websites.publish.show');
    Route::post('/businesses/{id}/website/publish', [PublishController::class, 'publish'])
        ->name('websites.publish');
    Route::post('/businesses/{id}/website/unpublish', [PublishController::class, 'unpublish'])
        ->name('websites.unpublish');
    Route::put('/businesses/{id}/website/slug', [PublishController::class, 'updateSlug'])
        ->name('websites.slug');
});