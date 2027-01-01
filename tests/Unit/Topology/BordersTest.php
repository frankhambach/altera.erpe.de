<?php

use App\Support\Topology\Assembler;
use App\Support\Topology\Borders;
use Tests\Support\PackedArc;

test('two countries that share arcs border each other', function () {
    $arcs = [1 => [[0, 0], [0, 1]], 2 => [[0, 1], [1, 1]], 3 => [[1, 1], [0, 0]], 4 => [[0, 1], [3, 0], [1, 1]]];

    expect(bordersBetween(['Osa' => [[[1, 2, 3]]], 'Una' => [[[-2, 4]]]], $arcs))->toEqual([
        'Osa, Una' => [[[0, 1], [1, 1]]],
        'Una, Osa' => [[[1, 1], [0, 1]]],
    ]);
});

test('a country in the hole of another borders it', function () {
    $arcs = [1 => [[0, 0], [0, 9], [9, 0], [0, 0]], 2 => [[1, 1], [1, 2], [2, 1], [1, 1]]];

    expect(bordersBetween(['Osa' => [[[1], [-2]]], 'Una' => [[[2]]]], $arcs))->toHaveKeys(['Osa, Una', 'Una, Osa']);
});

test('the pieces of one country do not border each other', function () {
    $arcs = [1 => [[0, 0], [0, 1]], 2 => [[0, 1], [0, 0]], 3 => [[0, 1], [1, 1], [0, 0]]];

    expect(bordersBetween(['Osa' => [[[1, 2]], [[-2, 3]]]], $arcs))->toBe([]);
});

test('a country without neighbours has no borders', function () {
    $arcs = [1 => [[0, 0], [0, 1], [1, 0], [0, 0]], 2 => [[5, 0], [5, 1], [6, 0], [5, 0]]];

    expect(bordersBetween(['Osa' => [[[1]]], 'Una' => [[[2]]]], $arcs))->toBe([]);
});

test('two countries that meet at 180° border each other as far as both reach', function () {
    expect(bordersBetween(['Osa' => [[[1]]], 'Una' => [[[2]]]], [1 => cellWestOfCut(0, 5), 2 => cellEastOfCut(3, 9)]))->toEqual([
        'Osa, Una' => [[[180, 3], [180, 5]]],
        'Una, Osa' => [[[-180, 3], [-180, 5]]],
    ]);
});

test('one country can meet several at 180°', function () {
    $arcs = [1 => cellWestOfCut(0, 9), 2 => cellEastOfCut(-2, 4), 3 => cellEastOfCut(6, 8)];

    $borders = bordersBetween(['Osa' => [[[1]]], 'Una' => [[[2]]], 'Ena' => [[[3]]]], $arcs);

    expect($borders)->toHaveCount(4)
        ->and($borders['Osa, Una'])->toEqual([[[180, 0], [180, 4]]])
        ->and($borders['Osa, Ena'])->toEqual([[[180, 6], [180, 8]]]);
});

test('the cut at 180° through one country is not a border', function () {
    expect(bordersBetween(['Osa' => [[[1]], [[2]]]], [1 => cellWestOfCut(0, 5), 2 => cellEastOfCut(0, 5)]))->toBe([]);
});

test('countries that only touch the same point at 180° do not border each other', function () {
    expect(bordersBetween(['Osa' => [[[1]]], 'Una' => [[[2]]]], [1 => cellWestOfCut(0, 5), 2 => cellEastOfCut(5, 9)]))->toBe([]);
});

test('the edge of the map along a pole is not a border', function () {
    $arcs = [1 => [[-180, -90], [-180, -80], [180, -80], [180, -90], [-180, -90]], 2 => cellEastOfCut(0, 5)];

    expect(bordersBetween(['Osa' => [[[1]]], 'Una' => [[[2]]]], $arcs))->toBe([]);
});

test('a border can run along arcs and along 180°', function () {
    // Osa lies on both sides of the cut, and Una north of its western half.
    $arcs = [
        1 => [[178, 0], [178, 5], [180, 5], [180, 0], [178, 0]],
        2 => [[-180, 3], [-178, 3]],
        3 => [[-178, 3], [-178, 0], [-180, 0], [-180, 3]],
        4 => [[-180, 3], [-180, 9], [-178, 9], [-178, 3]],
    ];

    expect(bordersBetween(['Osa' => [[[1]], [[2, 3]]], 'Una' => [[[4, -2]]]], $arcs)['Osa, Una'])
        ->toEqual([[[-180, 3], [-178, 3]], [[180, 3], [180, 5]]]);
});

/**
 * @param  array<int, list<array{float, float}>>  $arcs
 * @return array<string, list<list<array{float, float}>>> country and neighbour => lines
 */
function bordersBetween(array $shapes, array $arcs): array
{
    $borders = [];
    $assembler = new Assembler(array_map(fn (array $points) => PackedArc::of(...$points), $arcs));
    foreach ((new Borders($assembler))->between($shapes) as [$country, $neighbour, $lines]) {
        $borders["$country, $neighbour"] = $lines;
    }

    return $borders;
}

/** A ring two degrees wide whose western edge lies on the cut. */
function cellEastOfCut(int $south, int $north): array
{
    return [[-180, $south], [-180, $north], [-178, $north], [-178, $south], [-180, $south]];
}

/** A ring two degrees wide whose eastern edge lies on the cut. */
function cellWestOfCut(int $south, int $north): array
{
    return [[178, $south], [178, $north], [180, $north], [180, $south], [178, $south]];
}
