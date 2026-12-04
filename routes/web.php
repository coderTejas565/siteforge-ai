<?php

use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessPdfSourceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/businesses/create', [BusinessController::class, 'create'])->name('businesses.create');
Route::post('/businesses', [BusinessController::class, 'store'])->name('businesses.store');
Route::get('/businesses/{business:slug}', [BusinessController::class, 'show'])->name('businesses.show');
Route::post('/businesses/{business:slug}/pdf', [BusinessPdfSourceController::class, 'store'])->name('businesses.pdf.store');
