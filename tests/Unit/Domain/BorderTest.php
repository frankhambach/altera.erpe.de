<?php

use App\Enums\BorderKind;
use App\Models\Border;
use App\Models\Polity;
use Illuminate\Database\QueryException;
use Tests\Support\WorldBuilder;

beforeEach(function () {
    $world = (new WorldBuilder)->region('Kalmar')->area('Isles');
    $this->osa = $world->independency('Osa')->lastPolity();
    $this->una = $world->independency('Una')->lastPolity();
});

test('two polities can border each other on land and at sea', function () {
    $this->osa->borders()->create(borderWith($this->una, BorderKind::Land));
    $this->osa->borders()->create(borderWith($this->una, BorderKind::Sea));

    $borders = $this->osa->borders()->with('neighbour')->orderBy('kind')->get();
    expect($borders->pluck('kind')->all())->toBe([BorderKind::Land, BorderKind::Sea])
        ->and($borders[0]->neighbour->slug)->toBe('una')
        ->and($borders[0]->lengthKm)->toBe(12.5);
});

test('two polities have one border of each kind', function () {
    $this->osa->borders()->create(borderWith($this->una, BorderKind::Land));
    $this->osa->borders()->create(borderWith($this->una, BorderKind::Land));
})->throws(QueryException::class);

test('borders go with the polity on either side', function () {
    $this->osa->borders()->create(borderWith($this->una, BorderKind::Land));
    $this->una->borders()->create(borderWith($this->osa, BorderKind::Land));

    $this->una->delete();

    expect(Border::query()->count())->toBe(0);
});

function borderWith(Polity $neighbour, BorderKind $kind): array
{
    return ['bearing' => 90, 'kind' => $kind, 'lengthKm' => 12.5, 'neighbourId' => $neighbour->id];
}
