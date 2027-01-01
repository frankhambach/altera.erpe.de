<?php

use App\Support\Topology\Waters;

// Which arcs run where is all that matters here, so there are no coordinates.
// Positive and negative numbers are the two sides of an arc.

test('a zone with an open edge is at sea, one with a shore all around is a lake', function () {
    $waters = new Waters(
        land: ['Osa' => [[[1], [2]]]],
        waters: ['Osa' => [[[3], [-1]], [[-2]]]],
    );

    expect($waters->split())->toBe([
        'lakes' => ['Osa' => [[[-2]]]],
        'sea' => ['Osa' => [[[3], [-1]]]],
    ]);
});

test('a zone reaches the ocean through its neighbours', function () {
    // Inner touches only shores and Middle, and Middle only shores and Outer.
    $waters = new Waters(
        land: ['Osa' => [[[1, 2]]]],
        waters: ['Inner' => [[[-1, 3]]], 'Middle' => [[[-3, -2, 4]]], 'Outer' => [[[-4, 5]]]],
    );

    expect($waters->split()['sea'])->toHaveKeys(['Inner', 'Middle', 'Outer'])
        ->and($waters->split()['lakes'])->toBe([]);
});

test('the zones of a shared lake are all on a lake', function () {
    $waters = new Waters(
        land: ['Osa' => [[[1]]], 'Una' => [[[2]]]],
        waters: ['Osa' => [[[-1, 3]]], 'Una' => [[[-2, -3]]]],
    );

    expect($waters->split()['lakes'])->toHaveKeys(['Osa', 'Una'])
        ->and($waters->split()['sea'])->toBe([]);
});

test('shores in the waters of another country are found', function () {
    $waters = new Waters(
        land: ['Osa' => [[[1]]], 'Una' => [[[2]]]],
        waters: ['Osa' => [[[-1, -2, 3]]]],
    );

    expect($waters->foreignShores())->toBe(['Una' => ['Osa']]);
});
