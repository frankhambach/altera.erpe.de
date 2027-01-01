<?php

namespace App\Console\Commands;

use App\Enums\BorderKind;
use App\Enums\PolityKind;
use App\Enums\Resolution;
use App\Enums\ShapeKind;
use App\Enums\TopologyLayer;
use App\Exceptions\InvalidTopology;
use App\Models\Polity;
use App\Support\Import\NameNormalizer;
use App\Support\Import\PolityDirectory;
use App\Support\Topology\Assembler;
use App\Support\Topology\Borders;
use App\Support\Topology\Measurer;
use App\Support\Topology\Merger;
use App\Support\Topology\Topology;
use App\Support\Topology\TopologyReader;
use App\Support\Topology\Waters;
use Illuminate\Console\Command;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Imports the map: its arcs in four resolutions, and the land, sea and lakes of
 * every atomic polity. Derives from them who borders whom. Replaces all arcs,
 * shapes and borders, and the areas `import:polities` took from the spreadsheet.
 *
 * Nothing is stored unless the four files are the same map. Gaps in the source
 * data, such as a country without a shape, are reported and do not stop the
 * import. A union's outline in the file is only compared with its members'.
 *
 * Decoding the full map takes close to a gigabyte of memory.
 */
class ImportTopology extends Command
{
    /** Arcs per insert. The full resolution averages half a kilobyte an arc. */
    private const ARCS_PER_INSERT = 500;

    private const BORDERS_PER_INSERT = 1000;

    /** The layers the import cannot do without. */
    private const REQUIRED_LAYERS = [
        TopologyLayer::ExclusiveEconomicZones,
        TopologyLayer::FederalStates,
        TopologyLayer::FederatedStates,
        TopologyLayer::UnitaryStates,
    ];

    protected $description = 'Import the arcs of the map and the shapes and borders of the polities, replacing them all';

    protected $signature = 'import:topology
        {full : TopoJSON file at full resolution}
        {--high= : The same map at high resolution}
        {--medium= : The same map at medium resolution}
        {--low= : The same map at low resolution}';

    private PolityDirectory $directory;

    public function handle(TopologyReader $reader): int
    {
        // The full resolution comes first, so that the others are compared with it.
        $paths = [Resolution::Full->value => $this->argument('full')];
        foreach ([Resolution::High, Resolution::Medium, Resolution::Low] as $resolution) {
            $paths[$resolution->value] = $this->option($resolution->value);
        }
        $missing = array_keys($paths, null, true);
        if ($missing !== []) {
            $this->error('Name a file for --'.implode(' and --', $missing).' too.');

            return Command::FAILURE;
        }

        try {
            $topologies = $reader->readResolutions($paths);
        } catch (InvalidTopology $exception) {
            $this->error($exception->getMessage());

            return Command::FAILURE;
        }

        $topology = $topologies[Resolution::Full->value];
        foreach (self::REQUIRED_LAYERS as $layer) {
            if (! isset($topology->layers[$layer->value])) {
                $this->error("The files have no layer '{$layer->value}'.");

                return Command::FAILURE;
            }
        }
        foreach ($topology->unknownLayers() as $layer) {
            $this->warn("Ignoring the unknown layer '$layer'");
        }

        $this->directory = new PolityDirectory;
        $assembler = new Assembler($topology->arcs);
        $land = $this->matchToPolities($topology, TopologyLayer::UnitaryStates, TopologyLayer::FederalStates);
        $waters = new Waters($land, $this->matchToPolities($topology, TopologyLayer::ExclusiveEconomicZones));
        $shapes = [ShapeKind::Land->value => $land, ...$waters->split()];

        $measurer = new Measurer($assembler);
        $borders = DB::transaction(function () use ($measurer, $shapes, $topologies) {
            $this->storeArcs($topologies);
            $this->storeShapes($measurer, $shapes);
            $this->storeAreas();

            return $this->storeBorders($measurer, $shapes);
        });

        $this->reportMissingLand($land);
        $this->reportForeignShores($waters);
        $this->reportUnionOutlines($topology, new Merger($assembler), $land);

        $this->info(sprintf('Stored %d arcs', count($topology->arcs)));
        foreach ($shapes as $kind => $polities) {
            $this->info(sprintf("Stored the shape '%s' of %d polities", $kind, count($polities)));
        }
        foreach ($borders as $kind => $count) {
            $this->info(sprintf("Stored %d borders of the kind '%s'", $count, $kind));
        }

        return Command::SUCCESS;
    }

    /**
     * The polygons of every atomic polity in some layers. Several shapes naming
     * one polity are its pieces.
     *
     * @return array<int, list<list<list<int>>>> polity id => polygons
     */
    private function matchToPolities(Topology $topology, TopologyLayer ...$layers): array
    {
        $matched = [];
        foreach ($layers as $layer) {
            foreach ($topology->layers[$layer->value] as $id => $polygons) {
                $name = NameNormalizer::feature((string) $id);
                $candidates = $this->directory->candidates($name);
                $polity = $candidates->first(fn (Polity $polity) => $polity->kind->isAtomic());
                if ($polity === null) {
                    $this->warn($candidates->isEmpty()
                        ? "Could not find a polity for $name in '{$layer->value}'"
                        : "Refusing a shape for $name in '{$layer->value}', which is a union of members");

                    continue;
                }

                $matched[$polity->id] = [...$matched[$polity->id] ?? [], ...$polygons];
            }
        }

        return $matched;
    }

    private function name(int $polityId): string
    {
        return $this->directory->get($polityId)->nameText();
    }

    private function reportForeignShores(Waters $waters): void
    {
        foreach ($waters->foreignShores() as $polityId => $owners) {
            $names = implode(' and ', array_map($this->name(...), $owners));
            $this->warn("A shore of {$this->name($polityId)} lies in the waters of $names");
        }
    }

    /** @param  array<int, list<list<list<int>>>>  $land */
    private function reportMissingLand(array $land): void
    {
        foreach (Polity::atomic()->with('names')->whereNotIn('id', array_keys($land))->orderBy('id')->get() as $polity) {
            $this->warn("No land for {$polity->nameText()}");
        }
    }

    /**
     * Compares the union outlines in the file with those merged from the
     * members, which are the ones the site uses.
     *
     * @param  array<int, list<list<list<int>>>>  $land
     */
    private function reportUnionOutlines(Topology $topology, Merger $merger, array $land): void
    {
        $members = [];
        foreach ($land as $polityId => $polygons) {
            $polity = $this->directory->get($polityId);
            if ($polity->kind->isMember()) {
                $members[$polity->parentId][] = $polygons;
            }
        }

        foreach ($topology->layers[TopologyLayer::FederatedStates->value] as $id => $polygons) {
            $name = NameNormalizer::feature((string) $id);
            $union = $this->directory->candidates($name)->first(fn (Polity $polity) => $polity->kind->isFederal());
            if ($union === null) {
                $this->warn("Could not find a union for $name");

                continue;
            }

            try {
                $merged = $merger->merge(...$members[$union->id] ?? []);
            } catch (InvalidTopology $exception) {
                $this->warn("Could not merge the members of $name: {$exception->getMessage()}");

                continue;
            }
            if ($this->sortedArcs($merged) !== $this->sortedArcs($polygons)) {
                $this->warn("The outline of $name differs from that of its members");
            }
        }
    }

    /**
     * @param  list<list<list<int>>>  $polygons
     * @return list<int>
     */
    private function sortedArcs(array $polygons): array
    {
        $arcs = array_merge(...array_merge(...$polygons));
        sort($arcs);

        return $arcs;
    }

    /** @param  array<string, Topology>  $topologies */
    private function storeArcs(array $topologies): void
    {
        DB::table('arcs')->delete();

        $numbers = array_keys($topologies[Resolution::Full->value]->arcs);
        foreach (array_chunk($numbers, self::ARCS_PER_INSERT) as $chunk) {
            DB::table('arcs')->insert(array_map(fn (int $number) => [
                'id' => $number,
                ...array_map(fn (Topology $topology) => $topology->arcs[$number], $topologies),
            ], $chunk));
        }
    }

    /**
     * Gives every polity the area of its land, and every union the sum of its
     * members'. A polity without land on the map keeps the spreadsheet's area,
     * which then also counts towards its union.
     */
    private function storeAreas(): void
    {
        $joinLand = fn (JoinClause $join) => $join
            ->on('shapes.polity_id', '=', 'polities.id')
            ->where('shapes.kind', ShapeKind::Land);

        // Summed before rounding, so that the members' errors do not add up.
        $members = array_filter(PolityKind::cases(), fn (PolityKind $kind) => $kind->isMember());
        $unionAreas = DB::table('polities')
            ->leftJoin('shapes', $joinLand)
            ->whereIn('polities.kind', $members)
            ->groupBy('polities.parent_id')
            ->selectRaw('polities.parent_id, sum(coalesce(shapes.area_km2, polities.area_km2)) as area_km2')
            ->pluck('area_km2', 'parent_id');

        DB::table('polities')->join('shapes', $joinLand)->update(['polities.area_km2' => DB::raw('round(shapes.area_km2)')]);
        foreach ($unionAreas->filter() as $unionId => $area) {
            DB::table('polities')->where('id', $unionId)->update(['area_km2' => (int) round($area)]);
        }
    }

    /**
     * Stores every border twice, once from each side.
     *
     * @param  array<string, array<int, list<list<list<int>>>>>  $shapes  kind => polity id => polygons
     * @return array<string, int> kind => number of borders, each counted once
     */
    private function storeBorders(Measurer $measurer, array $shapes): array
    {
        DB::table('borders')->delete();

        $counts = [];
        $centres = [];
        foreach (BorderKind::cases() as $kind) {
            $polities = $shapes[$kind->shapeKind()->value];
            $rows = [];
            foreach ((new Borders)->between($polities) as $polityId => $neighbours) {
                // Seen from the land even at sea; only a polity without any is
                // seen from the middle of its waters.
                $centres[$polityId] ??= $measurer->centre($shapes[ShapeKind::Land->value][$polityId] ?? $polities[$polityId]);
                foreach ($neighbours as $neighbourId => $arcs) {
                    $rows[] = [
                        'bearing' => $measurer->bearing($centres[$polityId], $measurer->middle($arcs)),
                        'kind' => $kind->value,
                        'length_km' => $measurer->length($arcs),
                        'neighbour_id' => $neighbourId,
                        'polity_id' => $polityId,
                    ];
                }
            }
            foreach (array_chunk($rows, self::BORDERS_PER_INSERT) as $chunk) {
                DB::table('borders')->insert($chunk);
            }
            $counts[$kind->value] = intdiv(count($rows), 2);
        }

        return $counts;
    }

    /** @param  array<string, array<int, list<list<list<int>>>>>  $shapes  kind => polity id => polygons */
    private function storeShapes(Measurer $measurer, array $shapes): void
    {
        DB::table('shapes')->delete();

        foreach ($shapes as $kind => $polities) {
            foreach ($polities as $polityId => $polygons) {
                $boxes = array_map($measurer->box(...), $polygons);
                [$west, $south, $east, $north] = $measurer->boxAround($boxes);
                [$longitude, $latitude] = $measurer->centre($polygons);

                $this->directory->get($polityId)->shapes()->create([
                    'areaKm2' => $measurer->area($polygons),
                    'centreLat' => $latitude,
                    'centreLon' => $longitude,
                    'east' => $east,
                    'kind' => ShapeKind::from($kind),
                    'north' => $north,
                    'polygons' => array_map(fn (array $box, array $rings) => ['bbox' => $box, 'rings' => $rings], $boxes, $polygons),
                    'south' => $south,
                    'west' => $west,
                ]);
            }
        }
    }
}
