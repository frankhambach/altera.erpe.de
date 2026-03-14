<?php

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
use App\Models\Languoid;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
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

// Explore map page: only build and pass `groups` and the data endpoint URL; the client will fetch cultures in pages
Route::get('/explore/map', function () {
    // Build groups from all languoids and the pivot table (small payload compared to all geometries)
    $languoids = Languoid::with('representation', 'source')->get()->keyBy('id');
    $relations = DB::table('languoids_languoids')->get();

    $parentsMap = [];
    $childrenMap = [];
    foreach ($relations as $rel) {
        $child = (int) $rel->child_languoid_id;
        $parent = (int) $rel->parent_languoid_id;
        $parentsMap[$child][] = $parent;
        $childrenMap[$parent][] = $child;
    }

    $allLanguoidIds = $languoids->keys()->all();
    $familyIds = array_values(array_filter($allLanguoidIds, fn ($id) => empty($parentsMap[$id] ?? [])));

    $groups = array_map(function ($id) use ($languoids, $childrenMap) {
        return [
            'id' => $id,
            'slug' => $languoids[$id]->slug,
            'name' => $languoids[$id]->name,
            'color' => $languoids[$id]->representation?->color ? dechex($languoids[$id]->representation?->color) : Str::substr(md5($languoids[$id]->name), 0, 6),
            'subGroups' => array_values(array_map(fn ($childId) => [
                'id' => $childId,
                'slug' => $languoids[$childId]->slug,
                'name' => $languoids[$childId]->name,
            ], $childrenMap[$id] ?? [])),
        ];
    }, $familyIds);

    return Inertia::render('ExploreMap', [
        'groups' => $groups,
        'dataUrl' => route('map.data'),
        'perPage' => 100,
    ]);
});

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
