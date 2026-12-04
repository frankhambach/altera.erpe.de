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
    public function map(?string $dimension = null): Response
    {
        return Inertia::render('ExploreMap', [
            'map' => fn () => $this->getMap($dimension),
            'polity' => fn () => null,
        ]);
    }

    public function polity(string $politySlug, ?string $dimension = null): Response
    {
        return Inertia::render('ExploreMap', [
            'map' => fn () => $this->getMap($dimension),
            'polity' => fn () => (new PolityDetail())->build($politySlug),
        ]);
    }

    private function getMap(?string $urlSegment): array
    {
        $dimension = $urlSegment === null ? Dimension::Federations : Dimension::from($urlSegment);

        return [
            ...app(DimensionMap::class)->build($dimension),
            'dimension' => $dimension->value,
        ];
    }
}
