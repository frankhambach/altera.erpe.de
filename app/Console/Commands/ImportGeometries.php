<?php

namespace App\Console\Commands;

use App\Enums\Resolution;
use App\Models\Polity;
use App\Support\Import\NameNormalizer;
use App\Support\Import\PolityDirectory;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use MatanYadaev\EloquentSpatial\Objects\Geometry;
use MatanYadaev\EloquentSpatial\Objects\MultiPolygon;
use MatanYadaev\EloquentSpatial\Objects\Polygon;

/**
 * Imports polity geometries at one resolution, then writes every atomic
 * polity's geometry at that resolution into the GeoJSON file the globe loads.
 */
class ImportGeometries extends Command
{
    protected $description = 'Import polity geometries at one resolution and write the globe\'s GeoJSON';

    protected $signature = 'import:geometries {geoJson*} {--resolution=}';

    public function handle(): int
    {
        $resolution = Resolution::from($this->option('resolution') ?? 'high');

        $directory = new PolityDirectory();
        $read = [];
        foreach ($this->argument('geoJson') as $fileName) {
            $this->readGeoJson($directory, File::get($fileName), $resolution, $read);
        }

        $this->generateGeoJson($resolution);
        $this->info("GeoJSON for resolution '{$resolution->value}' generated in storage/app/public/geojson/");

        return Command::SUCCESS;
    }

    /**
     * Writes `polities.d3.<resolution>.geojson`: one feature per atomic
     * polity with a geometry, identified by the polity id. `parentName` is the
     * union's or the parent country's name, for members and dependencies.
     */
    private function generateGeoJson(Resolution $resolution): void
    {
        $polities = Polity::atomic()
            ->with([
                'geometries' => fn ($query) => $query->where('resolution', $resolution),
                'names',
                'parent.names',
            ])
            ->orderBy('id')
            ->get();

        $features = [];
        foreach ($polities as $polity) {
            $geometry = $polity->geometries->first()?->geometry;
            if (! $geometry) {
                continue;
            }

            $features[] = [
                'type' => 'Feature',
                'geometry' => $this->rewindGeometry(json_decode($geometry->toJson(), true)),
                'properties' => [
                    'id' => $polity->id,
                    'name' => $polity->nameText() ?? '',
                    'parentName' => $polity->parent?->nameText() ?? '',
                    'slug' => $polity->slug,
                ],
            ];
        }

        $outDir = storage_path('app/public/geojson');
        File::ensureDirectoryExists($outDir);

        $fileName = "polities.d3.{$resolution->value}.geojson";
        $tmp = $outDir.DIRECTORY_SEPARATOR.$fileName.'.tmp';
        $final = $outDir.DIRECTORY_SEPARATOR.$fileName;

        // Written next to the target, then moved, so the globe never loads a
        // half-written file.
        File::put($tmp, json_encode(['type' => 'FeatureCollection', 'features' => $features]));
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

    /**
     * Stores each feature on the polity it names, replacing that polity's
     * geometry at this resolution. A union's land is the union of its
     * members', so a feature naming one is refused. Several features naming
     * one polity in the same run are its pieces, and are combined.
     *
     * @param  array<int, MultiPolygon>  $read  polity id => geometry stored in this run
     */
    private function readGeoJson(PolityDirectory $directory, string $geoJson, Resolution $resolution, array &$read): void
    {
        $featureCollection = json_decode($geoJson);
        foreach ($featureCollection->features as $feature) {
            $name = NameNormalizer::feature($feature->properties->id);
            $candidates = $directory->candidates($name);
            $polity = $candidates->first(fn (Polity $polity) => $polity->kind->isAtomic());
            if (! $polity) {
                $this->warn($candidates->isEmpty()
                    ? "Could not find territory for $name"
                    : "Refusing a geometry for $name, which is a union of members");

                continue;
            }

            $geometry = Geometry::fromJson(json_encode($feature->geometry), 4326);
            if ($geometry instanceof Polygon) {
                $geometry = new MultiPolygon([$geometry], 4326);
            }

            if (isset($read[$polity->id])) {
                $this->warn("Several features name $name; their polygons are combined");
                $geometry = new MultiPolygon([...$read[$polity->id]->getGeometries(), ...$geometry->getGeometries()], 4326);
            }
            $read[$polity->id] = $geometry;

            $polity->geometries()->updateOrCreate(['resolution' => $resolution], ['geometry' => $geometry]);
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
