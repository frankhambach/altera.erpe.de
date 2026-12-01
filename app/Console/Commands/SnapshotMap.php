<?php

namespace App\Console\Commands;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Writes what the globe serves to a directory, so two builds of the site can be
 * compared payload by payload.
 *
 * The output is named after URLs, not after models: `map.<dimension>.json` is
 * the `map` prop of /explore/globe/with/<dimension>, `detail.<slug>.json` is
 * the detail prop of /explore/country/<slug>, and `geojson.<resolution>.json`
 * is a copy of the client-side geometry. A build that names the detail prop or
 * the GeoJSON files differently says so through the options, and the files
 * keep their names.
 *
 * The defaults fit the current build. For a build from before the polity
 * rename, pass `--dimensions=countries,… --prop=country --geojson=territories.d3`.
 */
class SnapshotMap extends Command
{
    protected $description = 'Write the map and detail payloads and the GeoJSON to a directory for comparison';

    protected $signature = 'snapshot:map
        {dir : Directory to write the snapshot to; created if missing}
        {--dimensions=federations,languages,regions,religions,scripts : Dimensions to capture; "federations", formerly "countries", is the default view}
        {--prop=polity : Name of the Inertia prop holding a detail page\'s payload}
        {--geojson=polities.d3 : Basename of the GeoJSON files in storage/app/public/geojson}
        {--limit= : Capture only this many detail pages, for a quick check}';

    private ?string $version = null;

    public function handle(Kernel $kernel): int
    {
        $dir = rtrim($this->argument('dir'), '/\\');
        File::ensureDirectoryExists($dir);

        $this->version = app(HandleInertiaRequests::class)->version(Request::create('/'));

        $geojsonBase = $this->option('geojson');
        $resolutions = $this->copyGeoJson($geojsonBase, $dir);
        if (! in_array('low', $resolutions)) {
            throw new RuntimeException("No {$geojsonBase}.low.geojson to read the slugs from.");
        }

        foreach (explode(',', $this->option('dimensions')) as $dimension) {
            $isDefaultView = in_array($dimension, ['federations', 'countries'], true);
            $url = $isDefaultView ? '/explore/globe' : "/explore/globe/with/{$dimension}";
            $props = $this->visit($kernel, $url, ['map']);
            $this->write("{$dir}/map.{$dimension}.json", $props['map']);
            $this->line("map.{$dimension}.json");
        }

        $slugs = $this->drawnSlugs($geojsonBase);
        if ($this->option('limit') !== null) {
            $slugs = array_slice($slugs, 0, (int) $this->option('limit'));
        }

        $prop = $this->option('prop');
        $failures = [];
        $bar = $this->output->createProgressBar(count($slugs));
        foreach ($slugs as $slug) {
            try {
                $props = $this->visit($kernel, "/explore/country/{$slug}", [$prop]);
                $this->write("{$dir}/detail.{$slug}.json", $props[$prop]);
            } catch (RuntimeException $exception) {
                $failures[$slug] = $exception->getMessage();
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        foreach ($failures as $slug => $message) {
            $this->warn("{$slug}: {$message}");
        }
        $this->info(sprintf('%d detail pages, %d failed, written to %s', count($slugs), count($failures), $dir));

        return self::SUCCESS;
    }

    /** @return string[] the resolutions copied */
    private function copyGeoJson(string $base, string $dir): array
    {
        $copied = [];
        foreach (['low', 'medium', 'high'] as $resolution) {
            $path = "geojson/{$base}.{$resolution}.geojson";
            if (Storage::disk('public')->exists($path)) {
                File::copy(Storage::disk('public')->path($path), "{$dir}/geojson.{$resolution}.json");
                $copied[] = $resolution;
                $this->line("geojson.{$resolution}.json");
            }
        }

        return $copied;
    }

    /** The slug of every drawn feature, which is every reachable detail page. */
    private function drawnSlugs(string $base): array
    {
        $geoJson = json_decode(
            Storage::disk('public')->get("geojson/{$base}.low.geojson"),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        $slugs = array_map(fn ($feature) => $feature['properties']['slug'], $geoJson['features']);
        sort($slugs);

        return array_values(array_unique($slugs));
    }

    /**
     * Requests `$url` as an Inertia partial reload of `$only`, which runs only
     * those props' closures, and returns the props.
     */
    private function visit(Kernel $kernel, string $url, array $only): array
    {
        $request = Request::create($url, 'GET', server: [
            'HTTP_X_INERTIA' => 'true',
            'HTTP_X_INERTIA_VERSION' => $this->version ?? '',
            'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'ExploreMap',
            'HTTP_X_INERTIA_PARTIAL_DATA' => implode(',', $only),
            'HTTP_ACCEPT' => 'text/html, application/xhtml+xml',
        ]);

        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        if ($response->getStatusCode() !== 200) {
            $reason = $response->exception?->getMessage() ?? 'no exception';
            throw new RuntimeException("{$url} answered {$response->getStatusCode()}: {$reason}");
        }

        $props = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)['props'];
        foreach ($only as $name) {
            if (! array_key_exists($name, $props)) {
                throw new RuntimeException("{$url} has no prop '{$name}'");
            }
        }

        return $props;
    }

    private function write(string $path, mixed $data): void
    {
        File::put($path, json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }
}
