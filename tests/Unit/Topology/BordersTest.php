<?php

use App\Support\Topology\Borders;

// Which arcs run where is all that matters here, so there are no coordinates.
// Positive and negative numbers are the two sides of an arc.

test('two countries that share arcs border each other', function () {
    $borders = (new Borders)->between([
        'Osa' => [[[1, 2, 3]]],
        'Una' => [[[-3, -2, 4]]],
    ]);

    expect($borders)->toBe([
        'Osa' => ['Una' => [2, 3]],
        'Una' => ['Osa' => [-3, -2]],
    ]);
});

test('a country in the hole of another borders it', function () {
    $borders = (new Borders)->between([
        'Osa' => [[[1], [-2]]],
        'Una' => [[[2]]],
    ]);

    expect($borders)->toBe(['Osa' => ['Una' => [-2]], 'Una' => ['Osa' => [2]]]);
});

test('the pieces of one country do not border each other', function () {
    expect((new Borders)->between(['Osa' => [[[1, 2]], [[-2, 3]]]]))->toBe([]);
});

test('a country without neighbours has no borders', function () {
    expect((new Borders)->between(['Osa' => [[[1]]], 'Una' => [[[2]]]]))->toBe([]);
});
