<?php

use App\Enums\Dimension;
use App\Http\Controllers\MapController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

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
Route::get('/explore/globe/with/{aspect?}', [MapController::class, 'map'])->whereIn('aspect', Dimension::urlSegments());

Route::get('/explore/country/{countrySlug?}', [MapController::class, 'country']);
Route::get('/explore/country/{countrySlug?}/on/globe/with/{aspect}', [MapController::class, 'country'])->whereIn('aspect', Dimension::urlSegments());

require __DIR__.'/auth.php';
