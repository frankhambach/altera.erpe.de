<?php

namespace App\Console\Commands;

use App\Models\Dependency;
use App\Models\FederalState;
use App\Models\FederatedState;
use App\Models\TerritoryName;
use App\Models\UnitaryState;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use MatanYadaev\EloquentSpatial\Objects\Geometry;
use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;
use MatanYadaev\EloquentSpatial\Objects\Polygon;

class ImportGeometries extends Command
{
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:geometries {geoJson*} {--resolution=}';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $resolution = $this->option('resolution') ?? 'high';
        foreach ($this->argument('geoJson') as $fileName) {
            $this->readGeoJson(File::get($fileName), $resolution);
        }

        // After importing, generate a cached GeoJSON for this resolution
        $this->generateGeoJson($resolution);
        $this->info("GeoJSON for resolution '{$resolution}' generated in storage/app/public/geojson/");

        return Command::SUCCESS;
    }

    /**
     * Generate a GeoJSON FeatureCollection containing all geometries at the given resolution.
     * Each feature's properties will include id (culture id), name (territory name) and countryName.
     */
    private function generateGeoJson(string $resolution)
    {
        // load cultures with state geometries at the requested resolution
        $cultures = \App\Models\Culture::with(['state.geometries' => function ($q) use ($resolution) {
            $q->where('resolution', $resolution)->select(['id', 'territory_id', 'territory_type', 'geometry']);
        },
            'state' => function (MorphTo $morphTo) {
                $morphTo->morphWith([
                    UnitaryState::class => ['name'],
                    FederalState::class => ['name'],
                    FederatedState::class => ['name', 'federalState.name'],
                    Dependency::class => ['country.state.name'],
                ]);
            }])->get();

        $features = [];
        foreach ($cultures as $culture) {
            if (! $culture->state) {
                continue;
            }
            if ($culture->state->geometries->count() === 0) {
                continue;
            }

            $geom = $culture->state->geometries[0]->geometry;
            if (! $geom) {
                continue;
            }

            // convert geometry object to associative array
            $geometry = json_decode($geom->toJson(), true);

            $name = $culture->state->name?->name ?? '';
            $countryName = '';
            if ($culture->state instanceof FederatedState) {
                $countryName = $culture->state->federalState->name?->name ?? '';
            } elseif ($culture->state instanceof Dependency) {
                $countryName = $culture->state->country?->state?->name?->name ?? '';
            }

            if ($culture->state instanceof UnitaryState || $culture->state instanceof FederatedState || $culture->state instanceof Dependency) {
                $features[] = [
                    'type' => 'Feature',
                    'geometry' => $this->rewindGeometry($geometry),
                    'properties' => [
                        'id' => $culture->id,
                        'name' => $name,
                        'countryName' => $countryName,
                        'slug' => $culture->state->slug,
                    ],
                ];
            }
        }

        $collection = ['type' => 'FeatureCollection', 'features' => $features];

        $outDir = storage_path('app/public/geojson');
        if (! File::exists($outDir)) {
            File::makeDirectory($outDir, 0755, true);
        }

        $fileName = 'territories.d3.'.$resolution.'.geojson';
        $tmp = $outDir.DIRECTORY_SEPARATOR.$fileName.'.tmp';
        $final = $outDir.DIRECTORY_SEPARATOR.$fileName;

        // write atomically
        File::put($tmp, json_encode($collection));
        if (File::exists($final)) {
            File::delete($final);
        }
        File::move($tmp, $final);
    }

    private function isClockwise(array $ring): bool
    {
        // Shoelace formula (signed area)
        $sum = 0;
        $count = count($ring);

        for ($i = 0; $i < $count - 1; $i++) {
            $x1 = $ring[$i][0];
            $y1 = $ring[$i][1];
            $x2 = $ring[$i + 1][0];
            $y2 = $ring[$i + 1][1];

            $sum += ($x2 - $x1) * ($y2 + $y1);
        }

        return $sum > 0; // true = clockwise
    }

    private function normalizeFeatureId(string $id): string
    {
        return Str::of($id)->rtrim('+')->before('(');
    }

    private function readGeoJson(string $geoJson, string $resolution)
    {
        $featureCollection = json_decode($geoJson);
        foreach ($featureCollection->features as $feature) {
            $name = $this->normalizeFeatureId($feature->properties->id);
            $territoryName = TerritoryName::where('name', $name)->whereIn('territory_type', ['unitary_state', 'federal_state', 'federated_state', 'dependency'])->first();
            if (! $territoryName) {
                $this->warn("Could not find territory for $name");
            } else {
                $geometry = Geometry::fromJson(json_encode($feature->geometry), 4326);
                if ($geometry instanceof Polygon) {
                    $geometry = new MultiPolygon([$geometry], 4326);
                }

                $territoryName->territory->geometries()->create(['geometry' => $geometry, 'resolution' => $resolution]);
            }
        }
    }

    private function rewindGeometry(array $geometry): array
    {
        switch ($geometry['type']) {
            case 'Polygon':
                $geometry['coordinates'] = $this->rewindPolygon($geometry['coordinates']);
                break;

            case 'MultiPolygon':
                $geometry['coordinates'] = Arr::map($geometry['coordinates'], function ($polygon) {
                    return $this->rewindPolygon($polygon);
                });
                break;
        }

        return $geometry;
    }

    private function rewindPolygon(array $rings): array
    {
        return array_map(function ($ring, $index) {
            $isClockwise = $this->isClockwise($ring);

            // D3 expectation:
            // Outer ring → clockwise
            // Holes → counterclockwise
            if ($index === 0) {
                return $isClockwise ? $ring : array_reverse($ring);
            } else {
                return ! $isClockwise ? $ring : array_reverse($ring);
            }
        }, $rings, array_keys($rings));
    }
}
