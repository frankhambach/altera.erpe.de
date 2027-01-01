<?php

use App\Enums\BorderKind;
use App\Enums\ShapeKind;
use App\Models\Border;
use App\Models\Polity;
use App\Models\Shape;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\Support\PackedArc;
use Tests\Support\WorldBuilder;

// A union of two members on one island. West has a lake and no waters of its
// own at sea; its shore lies in East's. Skerry has no shape, and nobody knows
// Atlantis.

beforeEach(function () {
    $this->world = new WorldBuilder;
    $this->world->region('Kalmar')->area('Isles')
        ->federation('Unia')->member('West')->member('East')
        ->independency('Skerry');
    $this->paths = [];
});

afterEach(fn () => array_map(unlink(...), $this->paths));

test('the arcs and shapes of the map are stored', function () {
    importTopology(islandOfUnia())->assertSuccessful()->execute();

    $land = Shape::query()->where('kind', ShapeKind::Land)->with('polity')->get()->keyBy('polity.slug');
    expect(DB::table('arcs')->orderBy('id')->pluck('id')->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and(DB::table('arcs')->where('id', 1)->value('low'))->toBe(PackedArc::of([10, 0], [10, 10]))
        ->and($land->keys()->sort()->values()->all())->toBe(['east', 'west'])
        ->and($land['east']->polygons)->toEqual([['bbox' => [10, 0, 20, 10], 'rings' => [[1, 3]]]])
        ->and([$land['east']->west, $land['east']->south, $land['east']->east, $land['east']->north])->toEqual([10, 0, 20, 10])
        ->and($land['east']->areaKm2)->toBeGreaterThan(1_200_000)
        ->and($land['east']->centreLon)->toEqualWithDelta(15, 0.001);
});

test('each resolution keeps its own points', function () {
    $coarse = islandOfUnia();
    $coarse['arcs'][4] = [[-5, -5], [30, 20], [0, 0], [-30, -20]];

    importTopology(islandOfUnia(), low: $coarse)->assertSuccessful()->execute();

    $arc = DB::table('arcs')->find(5);
    expect($arc->full)->toBe($arc->high)
        ->and($arc->low)->toBe(PackedArc::of([-5, -5], [25, 15], [25, 15], [-5, -5]));
});

test('waters are at sea or on lakes', function () {
    importTopology(islandOfUnia())->assertSuccessful()->execute();

    $waters = Shape::query()->whereNot('kind', ShapeKind::Land)->with('polity')->get()
        ->mapWithKeys(fn (Shape $shape) => [$shape->polity->slug => $shape->kind]);
    expect($waters->sortKeys()->all())->toBe(['east' => ShapeKind::Sea, 'west' => ShapeKind::Lakes]);
});

test('neighbours on land have a border on each side', function () {
    importTopology(islandOfUnia())->expectsOutput("Stored 1 borders of the kind 'land'")->assertSuccessful()->execute();

    $borders = Border::query()->with('neighbour', 'polity')->get()->keyBy('polity.slug');
    expect($borders->keys()->sort()->values()->all())->toBe(['east', 'west'])
        ->and($borders['west']->kind)->toBe(BorderKind::Land)
        ->and($borders['west']->neighbour->slug)->toBe('east')
        ->and($borders['west']->lengthKm)->toEqualWithDelta(1105.9, 1)
        ->and($borders['west']->bearing)->toEqualWithDelta(90, 2)
        ->and($borders['east']->neighbour->slug)->toBe('west')
        ->and($borders['east']->lengthKm)->toEqualWithDelta($borders['west']->lengthKm, 0.000001)
        ->and($borders['east']->bearing)->toEqualWithDelta(270, 2);
});

test('the length of a border comes from the full resolution', function () {
    $coarse = islandOfUnia();
    $coarse['arcs'][0] = [[10, 0], [9, 5], [-9, 5]];

    importTopology(islandOfUnia(), low: $coarse)->assertSuccessful()->execute();

    expect(Border::query()->first()->lengthKm)->toEqualWithDelta(1105.9, 1);
});

test('neighbours at sea and on a lake have borders of their own kind', function () {
    // East gets half of the lake in West, and Skerry a zone all around East's.
    $file = islandOfUnia();
    $file['arcs'][3] = [[3, 3], [2, 0], [0, 2]];
    $file['arcs'][] = [[5, 5], [-2, 0], [0, -2]];
    $file['arcs'][] = [[5, 5], [-2, -2]];
    $file['arcs'][] = [[-9, -9], [40, 0], [0, 30], [-40, 0], [0, -30]];
    $file['objects']['Federal States']['geometries'][0]['arcs'] = [[0, 1], [-7, -4]];
    $file['objects']['Federated States']['geometries'][0]['arcs'] = [[1, -3], [-7, -4]];
    $file['objects']['Exclusive Economic Zones']['geometries'] = [
        ['type' => 'MultiPolygon', 'arcs' => [[[4], [-2, 2]], [[-8, 6]]], 'id' => 'East'],
        ['type' => 'Polygon', 'arcs' => [[3, 7]], 'id' => 'West'],
        ['type' => 'Polygon', 'arcs' => [[8], [-5]], 'id' => 'Skerry'],
    ];

    importTopology($file)->assertSuccessful()->execute();

    $pairs = Border::query()->with('neighbour', 'polity')->get()
        ->map(fn (Border $border) => "{$border->kind->value}: {$border->polity->slug}, {$border->neighbour->slug}");
    expect($pairs->sort()->values()->all())->toBe([
        'lake: east, west', 'lake: west, east', 'land: east, west', 'land: west, east', 'sea: east, skerry', 'sea: skerry, east',
    ]);

    // Two degrees each way, and west of East's land even though it is on a lake.
    $lake = Border::query()->where('kind', BorderKind::Lake)->whereRelation('polity', 'slug', 'east')->sole();
    expect($lake->lengthKm)->toEqualWithDelta(313.4, 1)
        ->and($lake->bearing)->toEqualWithDelta(270, 10);
});

test('countries that meet at 180° are neighbours, the halves of one country are not', function () {
    // Skerry lies on both sides of the cut; Atlantis meets it from the east.
    $this->world->independency('Atlantis');
    $file = islandOfUnia();
    $file['arcs'][] = [[178, 0], [2, 0], [0, 4], [-2, 0], [0, -4]];
    $file['arcs'][] = [[-180, 0], [2, 0], [0, 2], [-2, 0], [0, -2]];
    $file['arcs'][5] = [[-180, 2], [2, 0], [0, 2], [-2, 0], [0, -2]];
    $file['objects']['Unitary States']['geometries'][] = ['type' => 'MultiPolygon', 'arcs' => [[[6]], [[7]]], 'id' => 'Skerry'];

    importTopology($file)->assertSuccessful()->execute();

    $borders = Border::query()->with('neighbour', 'polity')->get()->keyBy('polity.slug');
    expect($borders->keys()->sort()->values()->all())->toBe(['atlantis', 'east', 'skerry', 'west'])
        ->and($borders['skerry']->neighbour->slug)->toBe('atlantis')
        ->and($borders['skerry']->lengthKm)->toEqualWithDelta(221.1, 0.1)
        ->and($borders['atlantis']->lengthKm)->toEqualWithDelta(221.1, 0.1)
        ->and($borders['atlantis']->bearing)->toEqualWithDelta(270, 2);
});

test('a second import replaces the first', function () {
    importTopology(islandOfUnia())->assertSuccessful()->execute();
    importTopology(islandOfUnia())->assertSuccessful()->execute();

    expect(DB::table('arcs')->count())->toBe(6)
        ->and(Shape::query()->count())->toBe(4)
        ->and(Border::query()->count())->toBe(2);
});

test('polities take their area from the map', function () {
    Polity::query()->update(['area_km2' => 7]);

    importTopology(islandOfUnia())->assertSuccessful()->execute();

    // Two cells of ten degrees at the equator, less a lake of two degrees in West.
    $areas = Polity::query()->pluck('area_km2', 'slug');
    expect($areas['east'])->toEqualWithDelta(1_224_000, 5_000)
        ->and($areas['east'] - $areas['west'])->toEqualWithDelta(49_100, 200)
        ->and($areas['unia'])->toEqualWithDelta($areas['east'] + $areas['west'], 1)
        ->and($areas['skerry'])->toBe(7, 'It has no land, so the spreadsheet decides.');
});

test('a member without land counts towards its union with the area it has', function () {
    $this->world->federation('Dua')->member('Lone', attributes: ['areaKm2' => 40])->member('Unmeasured');

    importTopology(islandOfUnia())->assertSuccessful()->execute();

    expect(Polity::query()->where('slug', 'dua')->value('area_km2'))->toBe(40);
});

test('the dependency of a country does not count towards its area', function () {
    $this->world->dependency('Atlantis', of: $this->world->lastPolity());
    Polity::query()->where('slug', 'skerry')->update(['area_km2' => 7]);

    importTopology(islandOfUnia())->assertSuccessful()->execute();

    $areas = Polity::query()->pluck('area_km2', 'slug');
    expect($areas['skerry'])->toBe(7)
        ->and($areas['atlantis'])->toBeGreaterThan(40_000);
});

test('gaps in the source data are reported', function () {
    $file = islandOfUnia();
    $file['objects']['Biomes'] = ['type' => 'GeometryCollection', 'geometries' => []];

    importTopology($file)
        ->expectsOutput("Ignoring the unknown layer 'Biomes'")
        ->expectsOutput("Could not find a polity for Atlantis in 'Unitary States'")
        ->expectsOutput('No land for Skerry')
        ->expectsOutput('A shore of West lies in the waters of East')
        ->doesntExpectOutput('The outline of Unia differs from that of its members')
        ->assertSuccessful();
});

test('a union is refused a shape and its outline is compared', function () {
    $file = islandOfUnia();
    $file['objects']['Unitary States']['geometries'][0]['id'] = 'Unia';
    $file['objects']['Federated States']['geometries'][0]['arcs'] = [[1, -3, -1]];

    importTopology($file)
        ->expectsOutput("Refusing a shape for Unia in 'Unitary States', which is a union of members")
        ->expectsOutput('The outline of Unia differs from that of its members')
        ->assertSuccessful();
});

test('nothing changes if the files are not the same map', function () {
    importTopology(islandOfUnia())->assertSuccessful()->execute();
    $other = islandOfUnia();
    $other['arcs'][0] = [[10, 0], [0, 9]];

    importTopology(islandOfUnia(), low: $other)
        ->expectsOutputToContain("The resolutions 'full' and 'low' are not the same map.")
        ->assertFailed()->execute();

    expect(Shape::query()->count())->toBe(4);
});

test('all four resolutions are needed', function () {
    $this->artisan('import:topology', ['full' => 'map.topojson', '--high' => 'map.topojson'])
        ->expectsOutput('Name a file for --medium and --low too.')
        ->assertFailed();
});

test('a file without a needed layer is refused', function () {
    $file = islandOfUnia();
    unset($file['objects']['Federal States']);

    importTopology($file)->expectsOutput("The files have no layer 'Federal States'.")->assertFailed();
});

/** Imports a decoded TopoJSON file as every resolution, or another one as the low. */
function importTopology(array $file, ?array $low = null): PendingCommand
{
    $write = function (array $content) {
        $path = tempnam(sys_get_temp_dir(), 'topology');
        file_put_contents($path, json_encode($content));
        test()->paths = [...test()->paths, $path];

        return $path;
    };
    $path = $write($file);

    return test()->artisan('import:topology', [
        'full' => $path, '--high' => $path, '--medium' => $path, '--low' => $low === null ? $path : $write($low),
    ]);
}

/** As the source files have it: outer rings counterclockwise, arcs counted from 0. */
function islandOfUnia(): array
{
    $layer = fn (array $shapes) => ['type' => 'GeometryCollection', 'geometries' => array_map(
        fn (string $name, array $rings) => ['type' => 'Polygon', 'arcs' => $rings, 'id' => $name],
        array_keys($shapes), $shapes,
    )];

    return [
        'type' => 'Topology',
        'transform' => ['scale' => [1, 1], 'translate' => [0, 0]],
        'objects' => [
            'Unitary States' => $layer(['Atlantis' => [[5]]]),
            'Federal States' => $layer(['West' => [[0, 1], [-4]], 'East' => [[-3, -1]]]),
            'Federated States' => $layer(['Unia' => [[1, -3], [-4]]]),
            'Exclusive Economic Zones' => $layer(['East' => [[4], [-2, 2]], 'West' => [[3]]]),
        ],
        'arcs' => [
            [[10, 0], [0, 10]],
            [[10, 10], [-10, 0], [0, -10], [10, 0]],
            [[10, 10], [10, 0], [0, -10], [-10, 0]],
            [[3, 3], [2, 0], [0, 2], [-2, 0], [0, -2]],
            [[-5, -5], [30, 0], [0, 20], [-30, 0], [0, -20]],
            [[40, 0], [2, 0], [0, 2], [-2, 0], [0, -2]],
        ],
    ];
}
