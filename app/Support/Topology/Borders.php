<?php

namespace App\Support\Topology;

use Generator;

/**
 * Finds out who borders whom among shapes that do not overlap, such as the land
 * of all countries.
 *
 * Two neighbours follow the border between them in opposite directions, so a
 * border is made of the arcs that one shape uses forwards and another backwards.
 *
 * The exception is 180° longitude, where the source map cuts every shape. What
 * meets there has an edge on either side of the map and shares no arc, so the
 * latitudes of those edges are compared instead. Mostly it is one country that
 * continues on the other side, and the cut through it is not a border.
 */
final readonly class Borders
{
    public function __construct(private Assembler $assembler) {}

    /**
     * Every border comes twice, once from each side. A line is a list of points
     * as longitude and latitude. The lines are assembled one border at a time,
     * because those of a whole map take a lot of memory.
     *
     * @param  array<int|string, list<list<list<int>>>>  $shapes  country => polygons
     * @return Generator<int, array{int|string, int|string, non-empty-list<list<array{float, float}>>}> the country, its neighbour and the lines between them
     */
    public function between(array $shapes): Generator
    {
        $owners = [];
        foreach ($shapes as $country => $polygons) {
            foreach (array_merge(...array_merge(...$polygons)) as $arc) {
                $owners[$arc] = $country;
            }
        }

        $arcs = $this->sharedArcs($owners);
        $cuts = $this->linesAlongCut($owners);
        foreach (array_keys($arcs + $cuts) as $country) {
            foreach (array_keys(($arcs[$country] ?? []) + ($cuts[$country] ?? [])) as $neighbour) {
                yield [$country, $neighbour, [
                    ...array_map($this->assembler->line(...), $arcs[$country][$neighbour] ?? []),
                    ...$cuts[$country][$neighbour] ?? [],
                ]];
            }
        }
    }

    /**
     * The edges along 180° longitude, from south to north on each side of the
     * map.
     *
     * @param  array<int, int|string>  $owners  arc => country
     * @return array{list<array{float, float, int|string}>, list<array{float, float, int|string}>} the edges at 180° and at -180°, as south, north and country
     */
    private function edgesAlongCut(array $owners): array
    {
        $east = $west = [];
        foreach ($owners as $arc => $country) {
            $previous = null;
            foreach ($this->assembler->line($arc) as $point) {
                // The edge of the map along a pole runs from one side to the other.
                // Compared loosely, since a division without remainder gives an integer.
                if ($previous !== null && abs($point[0]) == 180 && $point[0] == $previous[0]) {
                    $edge = [min($point[1], $previous[1]), max($point[1], $previous[1]), $country];
                    if ($point[0] > 0) {
                        $east[] = $edge;
                    } else {
                        $west[] = $edge;
                    }
                }
                $previous = $point;
            }
        }
        sort($east);
        sort($west);

        return [$east, $west];
    }

    /**
     * Where different countries meet at 180° longitude.
     *
     * @param  array<int, int|string>  $owners  arc => country
     * @return array<int|string, array<int|string, list<list<array{float, float}>>>> country => neighbour => lines
     */
    private function linesAlongCut(array $owners): array
    {
        [$east, $west] = $this->edgesAlongCut($owners);

        // The edges on one side do not overlap, so both lists can be walked
        // together, always leaving behind the edge that ends first.
        $lines = [];
        $i = $j = 0;
        while (isset($east[$i], $west[$j])) {
            [$eastSouth, $eastNorth, $eastCountry] = $east[$i];
            [$westSouth, $westNorth, $westCountry] = $west[$j];
            $south = max($eastSouth, $westSouth);
            $north = min($eastNorth, $westNorth);
            if ($south < $north && $eastCountry !== $westCountry) {
                $lines[$eastCountry][$westCountry][] = [[180.0, $south], [180.0, $north]];
                $lines[$westCountry][$eastCountry][] = [[-180.0, $south], [-180.0, $north]];
            }
            if ($eastNorth < $westNorth) {
                $i++;
            } else {
                $j++;
            }
        }

        return $lines;
    }

    /**
     * @param  array<int, int|string>  $owners  arc => country
     * @return array<int|string, array<int|string, list<int>>> country => neighbour => arcs, as the country follows them
     */
    private function sharedArcs(array $owners): array
    {
        $shared = [];
        foreach ($owners as $arc => $country) {
            $neighbour = $owners[-$arc] ?? $country;
            // Two pieces of one country can border each other.
            if ($neighbour !== $country) {
                $shared[$country][$neighbour][] = $arc;
            }
        }

        return $shared;
    }
}
