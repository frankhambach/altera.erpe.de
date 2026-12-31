<?php

use App\Support\Topology\Assembler;
use App\Support\Topology\Measurer;
use Tests\Support\PackedArc;

test('a cell of one degree has its area on the ellipsoid', function (int $south, float $area) {
    expect(measurerOf([0, $south], [0, $south + 1], [1, $south + 1], [1, $south], [0, $south])->area([[[1]]]))
        ->toEqualWithDelta($area, 0.1);
})->with([
    'at the equator' => [0, 12308.5],
    'at 60° north' => [60, 6123.1],
    'south of the equator' => [-1, 12308.5],
]);

test('the globe has the area of the earth', function () {
    expect(measurerOf([-180, -90], [-180, 90], [180, 90], [180, -90], [-180, -90])->area([[[1]]]))
        ->toEqualWithDelta(510_065_622, 1);
});

test('a hole takes its area away and moves the centre', function () {
    $measurer = new Measurer(new Assembler([
        1 => PackedArc::of([0, 0], [0, 2], [4, 2], [4, 0], [0, 0]),
        2 => PackedArc::of([2, 0], [4, 0], [4, 2], [2, 2], [2, 0]),
    ]));

    expect($measurer->area([[[1], [2]]]))->toEqualWithDelta($measurer->area([[[1]]]) / 2, 0.001)
        ->and($measurer->centre([[[1], [2]]])[0])->toEqualWithDelta(1, 0.001);
});

test('long edges do not pull the centre aside', function () {
    // A thin triangle, five degrees long: its centre is the middle of its corners.
    $corners = [[0, 0], [2.5, 0.1], [5, 0]];

    expect(measurerOf(...[...$corners, [0, 0]])->centre([[[1]]]))->toEqualWithDelta([2.5, 0.1 / 3], 0.002);
});

test('the centre of a shape cut at 180° lies on the cut', function () {
    $measurer = new Measurer(new Assembler([
        1 => PackedArc::of([178, -1], [178, 1], [180, 1], [180, -1], [178, -1]),
        2 => PackedArc::of([-180, -1], [-180, 1], [-178, 1], [-178, -1], [-180, -1]),
    ]));

    [$longitude, $latitude] = $measurer->centre([[[1]], [[2]]]);

    expect(abs($longitude))->toEqualWithDelta(180, 0.000001)
        ->and($latitude)->toEqualWithDelta(0, 0.000001);
});

test('a tiny island has an exact centre', function () {
    $measurer = measurerOf([50, 40], [50, 40.0002], [50.0002, 40.0002], [50.0002, 40], [50, 40]);

    expect($measurer->centre([[[1]]]))->toEqualWithDelta([50.0001, 40.0001], 0.000001);
});

test('the box of a polygon is that of its outer ring', function () {
    expect(measurerOf([-3, 1], [2, 5], [4, -6], [-3, 1])->box([[1]]))->toEqual([-3, -6, 4, 5]);
});

test('the box around several polygons takes the shorter way around the globe', function (array $boxes, array $around) {
    expect((new Measurer(new Assembler([])))->boxAround($boxes))->toEqual($around);
})->with([
    'one' => [[[1, 2, 3, 4]], [1, 2, 3, 4]],
    'side by side' => [[[5, 0, 6, 1], [1, -2, 3, 4]], [1, -2, 6, 4]],
    'one inside another' => [[[0, 0, 100, 1], [10, 0, 20, 1], [110, 0, 120, 1]], [0, 0, 120, 1]],
    'cut at 180°' => [[[-180, 0, -170, 1], [175, 0, 180, 1]], [175, 0, -170, 1]],
    'on both sides of 180°' => [[[-175, 0, -170, 1], [175, 0, 178, 1], [160, 0, 165, 1]], [160, 0, -170, 1]],
    'all around' => [[[-180, -90, 180, -60]], [-180, -90, 180, -60]],
]);

/** Measures an arc of these points, which must be closed to be a ring. */
function measurerOf(array ...$points): Measurer
{
    return new Measurer(new Assembler([1 => PackedArc::of(...$points)]));
}
