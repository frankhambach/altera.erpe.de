<?php

namespace App\Http\Controllers;

use App\Enums\Dimension;
use App\Map\DimensionMap;
use App\Map\PolityDetail;
use Illuminate\Routing\Controller as BaseController;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Both props are closures on purpose: selecting a polity reloads only the
 * detail prop, and a closure is what lets that partial reload skip building
 * the map.
 */
class MapController extends BaseController
{
    public function country(string $countrySlug, string $aspect = null): Response
    {
        return Inertia::render('ExploreMap', [
            'map' => fn () => $this->getMap($aspect),
            'country' => fn () => (new PolityDetail())->build($countrySlug),
        ]);
    }

    public function map(string $aspect = null): Response
    {
        return Inertia::render('ExploreMap', [
            'map' => fn () => $this->getMap($aspect),
            'country' => fn () => null,
        ]);
    }

    private function getMap(?string $aspect): array
    {
        $dimension = $aspect === null ? Dimension::Federations : Dimension::from($aspect);
        $map = (new DimensionMap())->build($dimension);

        return [
            'groups' => $map['groups'],
            'cultures' => $map['polities'],
            'aspect' => $dimension === Dimension::Federations ? 'countries' : $dimension->value,
        ];
    }
}
