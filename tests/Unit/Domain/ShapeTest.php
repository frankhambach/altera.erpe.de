<?php

use App\Enums\ShapeKind;
use App\Exceptions\DomainRuleViolation;
use App\Models\Shape;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorldBuilder;

beforeEach(function () {
    $this->world = new WorldBuilder;
    $this->polity = $this->world->region('Kalmar')->area('Isles')->independency('Osa')->lastPolity();
});

test('a polity has one shape of each kind', function () {
    $this->polity->shapes()->create(shapeOf(ShapeKind::Land));
    $this->polity->shapes()->create(shapeOf(ShapeKind::Sea));

    expect(fn () => $this->polity->shapes()->create(shapeOf(ShapeKind::Land)))->toThrow(QueryException::class);
    expect($this->polity->shapes()->count())->toBe(2);
});

test('a shape keeps its polygons and its extent', function () {
    $polygons = [['bbox' => [170.5, -10, -179.25, 2], 'rings' => [[1, -2, 3], [-4]]]];
    $this->polity->shapes()->create([
        ...shapeOf(ShapeKind::Land), 'areaKm2' => 0.25, 'east' => -179.25, 'polygons' => $polygons, 'west' => 170.5,
    ]);

    $shape = $this->polity->shapes()->sole();
    expect($shape->kind)->toBe(ShapeKind::Land)
        ->and($shape->polygons)->toEqual($polygons)
        ->and($shape->areaKm2)->toBe(0.25)
        ->and($shape->west)->toBe(170.5)
        ->and($shape->east)->toBe(-179.25);
});

test('a union has no shape', function () {
    $union = $this->world->federation('Unia')->lastPolity();

    $union->shapes()->create(shapeOf(ShapeKind::Land));
})->throws(DomainRuleViolation::class, 'A federation has no shape of its own; its members have.');

test('a zone cannot belong to a polity', function () {
    $this->polity->shapes()->create(shapeOf(ShapeKind::Zone));
})->throws(DomainRuleViolation::class, 'A zone shape belongs to a node and to no polity.');

test('an arc can be longer than a blob', function () {
    // Pairs of signed little-endian 32-bit integers, 80,000 bytes in all.
    $arc = str_repeat(pack('V2', -80063270, 8017743), 10000);
    DB::table('arcs')->insert(['id' => 1, 'low' => $arc, 'medium' => $arc, 'high' => $arc, 'full' => $arc]);

    expect(DB::table('arcs')->value('full') === $arc)->toBeTrue();
});

test('land cannot belong to a node', function () {
    $node = $this->world->script('Latinic');

    Shape::create([...shapeOf(ShapeKind::Land), 'nodeId' => $node->id]);
})->throws(DomainRuleViolation::class, 'A land shape belongs to a polity and to no node.');

test('shapes go with their polity and their node', function () {
    $node = $this->world->script('Latinic');
    $this->polity->shapes()->create(shapeOf(ShapeKind::Land));
    Shape::create([...shapeOf(ShapeKind::Zone), 'nodeId' => $node->id]);

    $this->polity->delete();
    expect(Shape::query()->pluck('kind')->all())->toBe([ShapeKind::Zone]);

    $node->delete();
    expect(Shape::query()->count())->toBe(0);
});

test('the owner of a shape must fit its kind in the database too', function (string $kind, array $owners) {
    $ids = [
        'node_id' => $this->world->script('Latinic')->id,
        'polity_id' => $this->polity->id,
    ];

    DB::table('shapes')->insert([
        'kind' => $kind, ...array_intersect_key($ids, array_flip($owners)),
        'centre_lon' => 0, 'centre_lat' => 0, 'west' => 0, 'south' => 0, 'east' => 0, 'north' => 0,
    ]);
})->with([
    'land of a node' => ['land', ['node_id']],
    'land of a polity and a node' => ['land', ['node_id', 'polity_id']],
    'land of nothing' => ['land', []],
    'zone of a polity' => ['zone', ['polity_id']],
    'zone of a polity and a node' => ['zone', ['node_id', 'polity_id']],
    'zone of nothing' => ['zone', []],
])->throws(QueryException::class, 'shapes_owner_fits_kind');

/** The attributes of a point at the origin. */
function shapeOf(ShapeKind $kind): array
{
    return ['kind' => $kind, 'centreLon' => 0, 'centreLat' => 0, 'west' => 0, 'south' => 0, 'east' => 0, 'north' => 0];
}
