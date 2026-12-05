<?php

use App\Enums\Dimension;
use App\Http\Controllers\MapController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/explore/globe', [MapController::class, 'map']);
Route::get('/explore/globe/with/{dimension?}', [MapController::class, 'map'])->whereIn('dimension', Dimension::urlSegments());

Route::get('/explore/country/{politySlug?}', [MapController::class, 'polity']);
Route::get('/explore/country/{politySlug?}/on/globe/with/{dimension}', [MapController::class, 'polity'])->whereIn('dimension', Dimension::urlSegments());

require __DIR__.'/auth.php';
