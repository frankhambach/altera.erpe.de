<?php

namespace App\Support\Topology;

/**
 * Finds out who borders whom among shapes that do not overlap, such as the land
 * of all countries.
 *
 * Two neighbours follow the border between them in opposite directions, so a
 * border is made of the arcs that one shape uses forwards and another backwards.
 */
final readonly class Borders
{
    /**
     * Every border appears twice, once from each side.
     *
     * @param  array<int|string, list<list<list<int>>>>  $shapes  country => polygons
     * @return array<int|string, array<int|string, list<int>>> country => neighbour => arcs, as the country follows them
     */
    public function between(array $shapes): array
    {
        $owners = [];
        foreach ($shapes as $country => $polygons) {
            foreach (array_merge(...array_merge(...$polygons)) as $arc) {
                $owners[$arc] = $country;
            }
        }

        $borders = [];
        foreach ($owners as $arc => $country) {
            $neighbour = $owners[-$arc] ?? $country;
            // Two pieces of one country can border each other.
            if ($neighbour !== $country) {
                $borders[$country][$neighbour][] = $arc;
            }
        }

        return $borders;
    }
}
