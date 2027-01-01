<?php

namespace App\Support\Topology;

/**
 * Tells the zones at sea from those on lakes, which the source map keeps in one
 * layer.
 *
 * Zones that border each other form one body of water. It is part of the ocean
 * if somewhere nothing lies on the other side of its edge, since only the open
 * ocean is left blank on the map. A lake has a shore all around.
 */
final readonly class Waters
{
    /** @var array<int, int|string> arc => the country whose land runs along it */
    private array $landAlong;

    /** @var array<int, int> arc => index of the zone that runs along it */
    private array $zoneAlong;

    /** @var list<array{int|string, list<list<int>>}> the country and the rings of each zone */
    private array $zones;

    /**
     * @param  array<int|string, list<list<list<int>>>>  $land  country => polygons
     * @param  array<int|string, list<list<list<int>>>>  $waters  country => polygons
     */
    public function __construct(array $land, array $waters)
    {
        $landAlong = [];
        foreach ($land as $country => $polygons) {
            foreach (array_merge(...array_merge(...$polygons)) as $arc) {
                $landAlong[$arc] = $country;
            }
        }

        $zones = [];
        $zoneAlong = [];
        foreach ($waters as $country => $polygons) {
            foreach ($polygons as $rings) {
                foreach (array_merge(...$rings) as $arc) {
                    $zoneAlong[$arc] = count($zones);
                }
                $zones[] = [$country, $rings];
            }
        }

        $this->landAlong = $landAlong;
        $this->zones = $zones;
        $this->zoneAlong = $zoneAlong;
    }

    /**
     * Countries with a shore in the waters of another.
     *
     * @return array<int|string, list<int|string>> country => the others
     */
    public function foreignShores(): array
    {
        $shores = [];
        foreach ($this->landAlong as $arc => $country) {
            $zone = $this->zoneAlong[-$arc] ?? null;
            if ($zone !== null && $this->zones[$zone][0] !== $country) {
                $shores[$country][$this->zones[$zone][0]] = true;
            }
        }

        return array_map(array_keys(...), $shores);
    }

    /** @return array<'lakes'|'sea', array<int|string, list<list<list<int>>>>> kind => country => polygons */
    public function split(): array
    {
        $split = ['lakes' => [], 'sea' => []];
        $seen = [];
        foreach (array_keys($this->zones) as $start) {
            if (isset($seen[$start])) {
                continue;
            }

            $seen[$start] = true;
            $body = [];
            $atSea = false;
            $queue = [$start];
            while ($queue !== []) {
                $body[] = $zone = array_pop($queue);
                foreach (array_merge(...$this->zones[$zone][1]) as $arc) {
                    $neighbour = $this->zoneAlong[-$arc] ?? null;
                    if ($neighbour === null) {
                        $atSea = $atSea || $this->isOpen($arc);
                    } elseif (! isset($seen[$neighbour])) {
                        $seen[$neighbour] = true;
                        $queue[] = $neighbour;
                    }
                }
            }

            foreach ($body as $zone) {
                [$country, $rings] = $this->zones[$zone];
                $split[$atSea ? 'sea' : 'lakes'][$country][] = $rings;
            }
        }

        return $split;
    }

    /**
     * Whether an arc at the edge of a body of water has no shore behind it.
     *
     * The map is cut at 180° longitude, so a zone there also has nothing on the
     * other side, although its other half may lie right behind the cut. It counts
     * as open too, which is right as long as no lake lies on that line.
     */
    private function isOpen(int $arc): bool
    {
        return ! isset($this->landAlong[-$arc]);
    }
}
