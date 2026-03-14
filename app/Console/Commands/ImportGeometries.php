<?php

namespace App\Console\Commands;

use App\Models\TerritoryName;
use Illuminate\Console\Command;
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
        foreach ($this->argument('geoJson') as $fileName) {
            $this->readGeoJson(File::get($fileName), $this->option('resolution') ?? 'high');
        }

        return Command::SUCCESS;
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

                $territoryName->territory->geometries()->create(['land' => $geometry, 'resolution' => $resolution]);
            }
        }
    }
}
