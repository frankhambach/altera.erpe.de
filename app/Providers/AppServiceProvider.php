<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Every node subclass reports `node` as its morph class, so the one
        // entry covers all taxonomies; reads hydrate the right subclass.
        Relation::enforceMorphMap([
            'area' => 'App\Models\Area',
            'continent' => 'App\Models\Continent',
            'landmass' => 'App\Models\Landmass',
            'node' => 'App\Models\Node',
            'polity' => 'App\Models\Polity',
            'quarter' => 'App\Models\Quarter',
            'region' => 'App\Models\Region',
        ]);

        Model::preventLazyLoading(true);
        /*DB::listen(function ($query) {
            dump(
                $query->sql,
                [
                    'bindings' => $query->bindings,
                    'time' => $query->time,
                ]
            );
        });*/
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }
}
