<?php

use App\Exceptions\InvalidTopology;
use App\Support\Topology\TopologyReader;

// Two squares side by side. Arc 1 is the border between them, arc 2 the rest
// of the western square, arc 3 the rest of the eastern one.

test('a file that is no topology is refused', function (string $json, string $message) {
    expect(fn () => (new TopologyReader)->parse($json))->toThrow(InvalidTopology::class, $message);
})->with([
    'broken JSON' => ['{', 'The file is not valid JSON'],
    'GeoJSON' => ['{"type": "FeatureCollection", "features": []}', 'The file is not a topology.'],
    'no transform' => ['{"type": "Topology", "objects": {}, "arcs": []}', 'it has no transform'],
]);

test('a layer cannot name two shapes alike', function () {
    $file = twoSquares();
    $file['objects']['Unitary States']['geometries'][1]['id'] = 'West';

    (new TopologyReader)->parse(json_encode($file));
})->throws(InvalidTopology::class, "The layer 'Unitary States' has two shapes named 'West'.");

test('a missing file is refused', function () {
    (new TopologyReader)->read(__DIR__.'/missing.topojson');
})->throws(InvalidTopology::class, 'Cannot read');

test('a shape cannot use an arc that does not exist', function (int $arc) {
    $file = twoSquares();
    $file['objects']['Unitary States']['geometries'][0]['arcs'] = [[$arc]];

    (new TopologyReader)->parse(json_encode($file));
})->with([3, -4])->throws(InvalidTopology::class, "The shape 'West' in 'Unitary States' uses an arc that does not exist.");

test('a shape must be an area', function () {
    $file = twoSquares();
    $file['objects']['Unitary States']['geometries'][0] = ['type' => 'Point', 'coordinates' => [0, 0], 'id' => 'West'];

    (new TopologyReader)->parse(json_encode($file));
})->throws(InvalidTopology::class, "The shape 'West' in 'Unitary States' is neither a polygon nor a multipolygon.");

test('arcs are numbered from one, and rings are reversed for d3', function () {
    $topology = (new TopologyReader)->parse(json_encode(twoSquares()));

    expect(array_keys($topology->arcs))->toBe([1, 2, 3])
        ->and($topology->layers['Unitary States'])->toBe(['West' => [[[-2, -1]]], 'East' => [[[-3, 1]]]]);
});

test('arcs hold absolute coordinates in millionths of a degree', function () {
    $topology = (new TopologyReader)->parse(json_encode(twoSquares()));

    expect(coordinatesOf($topology->arcs[1]))->toBe([10_000_000, 0, 10_000_000, 10_000_000])
        ->and(coordinatesOf($topology->arcs[2]))->toBe([10_000_000, 10_000_000, 0, 10_000_000, 0, 0, 10_000_000, 0]);
});

test('coordinates are scaled and moved as the file says', function () {
    $file = twoSquares();
    $file['transform'] = ['scale' => [0.5, 0.1], 'translate' => [-180, -90]];

    $topology = (new TopologyReader)->parse(json_encode($file));

    expect(coordinatesOf($topology->arcs[1]))->toBe([-175_000_000, -90_000_000, -175_000_000, -89_000_000]);
});

test('resolutions of another map are refused', function (Closure $change, string $message) {
    $other = twoSquares();
    $change($other);

    expect(fn () => readTopologies(['full' => twoSquares(), 'low' => $other]))
        ->toThrow(InvalidTopology::class, "The resolutions 'full' and 'low' are not the same map. $message");
})->with([
    'an arc ends elsewhere' => [fn (array &$file) => $file['arcs'][2][3] = [-9, 0], 'These arcs have different end points: 3.'],
    'an arc more' => [fn (array &$file) => $file['arcs'][] = [[0, 0], [1, 1]], 'One has 3 arcs, the other 4.'],
    'another layer' => [
        fn (array &$file) => $file['objects']['Biomes'] = ['type' => 'GeometryCollection', 'geometries' => []],
        "Only one of them has the layer 'Biomes'.",
    ],
    'another shape' => [
        fn (array &$file) => $file['objects']['Unitary States']['geometries'][0]['id'] = 'North',
        "Only one of them has these shapes in 'Unitary States': West, North.",
    ],
    'other arcs' => [
        fn (array &$file) => $file['objects']['Unitary States']['geometries'][0]['arcs'] = [[2, 0]],
        "These shapes in 'Unitary States' are made of different arcs: West.",
    ],
]);

test('resolutions of one map may differ between the ends of an arc', function () {
    $coarse = twoSquares();
    $coarse['arcs'][1] = [[10, 10], [0, -10]];
    $coarse['objects']['Unitary States']['geometries'] = array_reverse($coarse['objects']['Unitary States']['geometries']);

    $topologies = readTopologies(['full' => twoSquares(), 'low' => $coarse]);

    expect(array_keys($topologies))->toBe(['full', 'low'])
        ->and(coordinatesOf($topologies['low']->arcs[2]))->toBe([10_000_000, 10_000_000, 10_000_000, 0]);
});

test('unknown layers are found', function () {
    $file = twoSquares();
    $file['objects']['Biomes'] = ['type' => 'GeometryCollection', 'geometries' => []];

    expect((new TopologyReader)->parse(json_encode($file))->unknownLayers())->toBe(['Biomes']);
});

/** @return int[] */
function coordinatesOf(string $arc): array
{
    // `l` is the machine's byte order, which is little-endian on every
    // machine this runs on; PHP has no signed little-endian code.
    return array_values(unpack('l*', $arc));
}

/**
 * Writes each content to a file and reads them all back.
 *
 * @param  array<string, array>  $contents  resolution => decoded TopoJSON
 */
function readTopologies(array $contents): array
{
    $paths = array_map(function (array $content) {
        $path = tempnam(sys_get_temp_dir(), 'topology');
        file_put_contents($path, json_encode($content));

        return $path;
    }, $contents);

    try {
        return (new TopologyReader)->readResolutions($paths);
    } finally {
        array_map(unlink(...), $paths);
    }
}

/** The two squares as a decoded TopoJSON file, in whole degrees. */
function twoSquares(): array
{
    return [
        'type' => 'Topology',
        'transform' => ['scale' => [1, 1], 'translate' => [0, 0]],
        'objects' => ['Unitary States' => ['type' => 'GeometryCollection', 'geometries' => [
            ['type' => 'Polygon', 'arcs' => [[0, 1]], 'id' => 'West'],
            ['type' => 'MultiPolygon', 'arcs' => [[[-1, 2]]], 'id' => 'East'],
        ]]],
        'arcs' => [
            [[10, 0], [0, 10]],
            [[10, 10], [-10, 0], [0, -10], [10, 0]],
            [[10, 10], [10, 0], [0, -10], [-10, 0]],
        ],
    ];
}
