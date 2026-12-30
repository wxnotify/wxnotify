<?php

use App\Http\Controllers\Admin\ShapefileLayerGeoJsonController;
use App\Http\Controllers\AppAuthorizationController;
use App\Http\Controllers\GeocoderController;
use App\Http\Controllers\PlaceFileController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    // return view('welcome');
    return redirect()->route('filament.dashboard.auth.login');
});

Route::middleware(['auth'])->get(
    '/admin/shapefile-layers/{shapefileLayer}/geojson',
    ShapefileLayerGeoJsonController::class,
)->name('admin.shapefile-layers.geojson');

// The dashboard map picker's address lookup.
Route::middleware(['auth', 'verified:filament.dashboard.auth.email-verification.prompt', 'throttle:60,1'])
    ->get('/dashboard-geocoder/reverse', [GeocoderController::class, 'reverse'])
    ->name('dashboard.geocoder.reverse');

Route::middleware(['auth', 'throttle:app-authorize'])->prefix('app-auth')->group(function () {
    Route::get('/authorize', [AppAuthorizationController::class, 'show'])->name('app-auth.authorize');
    Route::post('/authorize', [AppAuthorizationController::class, 'store'])->name('app-auth.authorize.store');
});

// Radar place files: read by radar programs that cannot keep a session, so nothing here starts one or sets a cookie.
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
])->prefix('place-files')->group(function () {
    Route::get('/', [PlaceFileController::class, 'index'])->middleware('throttle:place-files')->name('place-files.index');

    Route::get('/{name}.txt', [PlaceFileController::class, 'publicFile'])
        ->whereIn('name', PlaceFileController::PUBLIC_NAMES)
        ->middleware('throttle:place-files')
        ->name('place-files.public');

    Route::get('/me/{token}/{file}.txt', [PlaceFileController::class, 'privateFile'])
        ->where('token', '[A-Za-z0-9]{1,128}')
        ->whereIn('file', ['places', 'live'])
        ->middleware('throttle:place-files-private')
        ->name('place-files.private');
});
