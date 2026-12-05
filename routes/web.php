<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessFactController;
use App\Http\Controllers\BusinessFactExtractionController;
use App\Http\Controllers\BusinessPdfSourceController;
use App\Http\Controllers\BusinessUrlSourceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('businesses.create');
});

// Owner-only operations
Route::middleware('auth')->group(function () {
    Route::get('/businesses/create', [BusinessController::class, 'create'])
        ->name('businesses.create');

    Route::post('/businesses', [BusinessController::class, 'store'])
        ->name('businesses.store');

    Route::post('/businesses/{business:slug}/pdf', [BusinessPdfSourceController::class, 'store'])
        ->name('businesses.pdf.store');

    Route::post('/businesses/{business:slug}/sources/{source}/extract', [BusinessUrlSourceController::class, 'store'])
        ->scopeBindings()
        ->name('businesses.sources.extract');

    Route::post('/businesses/{business:slug}/facts/{fact}/confirm', [BusinessFactController::class, 'confirm'])
        ->scopeBindings()
        ->name('businesses.facts.confirm');

    Route::post('/businesses/{business:slug}/facts/{fact}/reject', [BusinessFactController::class, 'reject'])
        ->scopeBindings()
        ->name('businesses.facts.reject');
});

// Owner-only business review page
Route::get('/businesses/{business:slug}', [BusinessController::class, 'show'])
    ->middleware('auth')
    ->name('businesses.show');

// Guest authentication routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])
        ->name('login');

    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');
});

// Authenticated logout
Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');
Route::post('/businesses/{business:slug}/sources/{source}/facts/extract', [BusinessFactExtractionController::class, 'store'])
    ->scopeBindings()
    ->name('businesses.sources.facts.extract');
