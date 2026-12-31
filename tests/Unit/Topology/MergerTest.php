<?php

use App\Exceptions\InvalidTopology;
use App\Support\Topology\Assembler;
use App\Support\Topology\Merger;

// The map these tests use, drawn by hand. Rings run clockwise, as d3 expects.
//
//   10 ┌─────┬─────┐
//      │  W  │  E  │      ┌──┐
//      │ ┌─┐ │     │      │ I│
//      │ └─┘ │     │      └──┘
//    0 └─────┴─────┘
//      0     10    20     30 32
//
// Arc 1 is the border between W and E, going north; arc 2 the rest of W, from
// the north of the border around to its south; arc 3 the rest of E, from the
// north around to the south. Arc 4 is the lake in W, counterclockwise as a
// hole must be, and arc 5 the island I.

test('a hole and an island are assembled', function () {
    $assembler = new Assembler(handDrawnArcs());

    expect($assembler->polygons([westOfBorder(), [[5]]]))->toEqual([
        [
            [[10, 10], [10, 0], [0, 0], [0, 10], [10, 10]],
            [[3, 3], [5, 3], [5, 5], [3, 5], [3, 3]],
        ],
        [[[30, 4], [30, 6], [32, 6], [32, 4], [30, 4]]],
    ]);
});

test('a negative arc runs backwards', function () {
    $assembler = new Assembler(handDrawnArcs());

    expect($assembler->ring([1]))->toEqual([[10, 0], [10, 10]])
        ->and($assembler->ring([-1]))->toEqual([[10, 10], [10, 0]])
        ->and($assembler->endPoints(-1))->toBe(array_reverse($assembler->endPoints(1)));
});

test('fractions of a degree survive', function () {
    $assembler = new Assembler([1 => packPoints([-179.999999, -0.000001], [0.5, 89.123456])]);

    expect($assembler->ring([1]))->toBe([[-179.999999, -0.000001], [0.5, 89.123456]]);
});

test('two neighbours become one without the border between them', function () {
    $merged = mergeShapes([westOfBorder()], [eastOfBorder()]);

    expect($merged)->toBe([[[-2, 3], [4]]]);
});

test('an island stays a polygon of its own', function () {
    expect(mergeShapes([westOfBorder(), [[5]]], [eastOfBorder()]))->toBe([[[-2, 3], [4]], [[5]]]);
});

test('a hole disappears when its content is merged in', function () {
    expect(mergeShapes([westOfBorder()], [[[-4]]]))->toBe([[[-1, -2]]]);
});

test('the outer ring comes first', function () {
    expect(mergeShapes([[[4], [-1, -2]]]))->toBe([[[-1, -2], [4]]]);
});

test('polygons that touch only at a point stay apart', function () {
    $arcs = [
        1 => packPoints([0, 0], [0, 1], [1, 1], [1, 0], [0, 0]),
        2 => packPoints([0, 0], [0, -1], [-1, -1], [-1, 0], [0, 0]),
    ];

    expect((new Merger(new Assembler($arcs)))->merge([[[1]]], [[[2]]]))->toBe([[[1]], [[2]]]);
});

test('nothing merges into nothing', function () {
    expect(mergeShapes())->toBe([])
        ->and(mergeShapes([]))->toBe([]);
});

test('shapes that overlap are refused', function () {
    mergeShapes([westOfBorder()], [westOfBorder()]);
})->throws(InvalidTopology::class, 'Shapes that overlap cannot be merged');

test('an outline that is not closed is refused', function () {
    mergeShapes([[[1]]]);
})->throws(InvalidTopology::class, 'The outline is not closed');

/** @return list<list<int>> */
function eastOfBorder(): array
{
    return [[1, 3]];
}

/** @return array<int, string> */
function handDrawnArcs(): array
{
    return [
        1 => packPoints([10, 0], [10, 10]),
        2 => packPoints([10, 10], [0, 10], [0, 0], [10, 0]),
        3 => packPoints([10, 10], [20, 10], [20, 0], [10, 0]),
        4 => packPoints([3, 3], [5, 3], [5, 5], [3, 5], [3, 3]),
        5 => packPoints([30, 4], [30, 6], [32, 6], [32, 4], [30, 4]),
    ];
}

/** @param  list<list<list<int>>>  ...$shapes */
function mergeShapes(array ...$shapes): array
{
    return (new Merger(new Assembler(handDrawnArcs())))->merge(...$shapes);
}

/** Packs points given in degrees the way the `arcs` table stores them. */
function packPoints(array ...$points): string
{
    return pack('V*', ...array_map(fn (float $degrees) => (int) round($degrees * 1e6), array_merge(...$points)));
}

/** @return list<list<int>> */
function westOfBorder(): array
{
    return [[-1, -2], [4]];
}
