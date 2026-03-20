<?php

use App\Enums\MapAspect;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\ContinentController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\FederalStateController;
use App\Http\Controllers\FederatedStateController;
use App\Http\Controllers\LandmassController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\QuarterController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\UnitaryStateController;
use App\Models\Country;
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

Route::get('/alteradle', function () {
    $country = Country::inRandomOrder()->first();

    return Inertia::render('Alteradle', [
        'country' => [
            //'name' => $country->state->name->name,
            'geometry' => $country->state->geometry->land,
        ],
        'attempts' => [],
        'countries' => Country::all()->map(fn ($country) => $country->state->name->name),
    ]);
});

// Explore map page: build and pass `groups`, all culture/language data (no geometries) and the data endpoint URL;
// the client will fetch geometries in pages from the MapController.
Route::get('/explore/map/{aspect?}', [MapController::class, 'map'])->whereIn('aspect', ['languages', 'regions', 'religions', 'scripts'] /*MapAspect::cases()*/);

// Data endpoint for paginated cultures (AJAX)
Route::get('/explore/map/data', [MapController::class, 'data'])->name('map.data');

Route::apiResource('/landmass', LandmassController::class);
Route::apiResource('/continent', ContinentController::class);
Route::apiResource('/region', RegionController::class);
Route::apiResource('/quarter', QuarterController::class);
Route::apiResource('/area', AreaController::class);
Route::apiResource('/country', CountryController::class);
Route::apiResource('/unitarystates', UnitaryStateController::class);
Route::apiResource('/federalstates', FederalStateController::class);
Route::apiResource('/federatedstates', FederatedStateController::class);

require __DIR__.'/auth.php';
