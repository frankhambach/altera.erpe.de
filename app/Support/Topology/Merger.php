<?php

namespace App\Support\Topology;

use App\Exceptions\InvalidTopology;

/**
 * Joins shapes into one, such as the members of a union into its outline or a
 * country's land and waters into its realm.
 *
 * Two neighbours follow the border between them in opposite directions. Leaving
 * out every arc that is used both ways therefore leaves the outline of the
 * whole, without any geometry being calculated.
 */
final readonly class Merger
{
    public function __construct(private Assembler $assembler) {}

    /**
     * @param  list<list<list<int>>>  ...$shapes  the polygons of each shape
     * @return list<list<list<int>>> the polygons of the whole, outer ring first
     *
     * @throws InvalidTopology if the shapes overlap
     */
    public function merge(array ...$shapes): array
    {
        $merged = [];
        foreach ($this->connected(array_merge(...array_values($shapes))) as $polygons) {
            $rings = $this->rings($this->outline($polygons));
            if ($rings !== []) {
                $merged[] = $this->outerRingFirst($rings);
            }
        }

        return $merged;
    }

    /**
     * Groups polygons that share a border, directly or through others. Each
     * group becomes one polygon. Polygons that only touch at a point stay apart.
     *
     * @param  list<list<list<int>>>  $polygons
     * @return list<list<list<list<int>>>>
     */
    private function connected(array $polygons): array
    {
        $users = [];
        foreach ($polygons as $index => $rings) {
            foreach (array_merge(...$rings) as $arc) {
                $users[abs($arc)][] = $index;
            }
        }

        $groups = [];
        $seen = [];
        foreach (array_keys($polygons) as $start) {
            if (isset($seen[$start])) {
                continue;
            }

            $seen[$start] = true;
            $group = [];
            $queue = [$start];
            while ($queue !== []) {
                $index = array_pop($queue);
                $group[] = $polygons[$index];
                foreach (array_merge(...$polygons[$index]) as $arc) {
                    foreach ($users[abs($arc)] as $neighbour) {
                        if (! isset($seen[$neighbour])) {
                            $seen[$neighbour] = true;
                            $queue[] = $neighbour;
                        }
                    }
                }
            }
            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * A connected polygon has exactly one outer ring, and it encloses all the
     * others.
     *
     * @param  list<list<int>>  $rings
     * @return list<list<int>>
     */
    private function outerRingFirst(array $rings): array
    {
        if (count($rings) > 1) {
            $sizes = array_map($this->size(...), $rings);
            $outer = array_search(max($sizes), $sizes, true);
            array_unshift($rings, ...array_splice($rings, $outer, 1));
        }

        return $rings;
    }

    /**
     * The arcs that are not followed both ways.
     *
     * @param  list<list<list<int>>>  $polygons
     * @return list<int>
     */
    private function outline(array $polygons): array
    {
        $arcs = [];
        foreach ($polygons as $rings) {
            foreach (array_merge(...$rings) as $arc) {
                if (isset($arcs[$arc])) {
                    throw new InvalidTopology('Shapes that overlap cannot be merged; two of them lie on the same side of arc '.abs($arc).'.');
                }
                $arcs[$arc] = true;
            }
        }

        return array_values(array_filter(array_keys($arcs), fn (int $arc) => ! isset($arcs[-$arc])));
    }

    /**
     * Links arcs into closed rings. Where several rings meet in a point, which
     * way each goes on is arbitrary; the area they enclose is the same.
     *
     * @param  list<int>  $arcs
     * @return list<list<int>>
     */
    private function rings(array $arcs): array
    {
        $startingAt = [];
        foreach ($arcs as $arc) {
            $startingAt[$this->assembler->endPoints($arc)[0]][] = $arc;
        }

        $rings = [];
        $used = [];
        foreach ($arcs as $arc) {
            if (isset($used[$arc])) {
                continue;
            }

            [$start, $end] = $this->assembler->endPoints($arc);
            array_splice($startingAt[$start], array_search($arc, $startingAt[$start], true), 1);
            $used[$arc] = true;
            $ring = [$arc];
            while ($end !== $start) {
                if (empty($startingAt[$end])) {
                    throw new InvalidTopology("The outline is not closed: nothing continues arc $arc.");
                }
                $next = array_shift($startingAt[$end]);
                $used[$next] = true;
                $ring[] = $next;
                $arc = $next;
                $end = $this->assembler->endPoints($next)[1];
            }
            $rings[] = $ring;
        }

        return $rings;
    }

    /**
     * How much a ring encloses, in square degrees. Good enough to tell a ring
     * from those inside it, but not an area: degrees shrink towards the poles.
     *
     * @param  list<int>  $ring
     */
    private function size(array $ring): float
    {
        $points = $this->assembler->ring($ring);
        $sum = 0;
        for ($i = 1, $count = count($points); $i < $count; $i++) {
            $sum += $points[$i - 1][0] * $points[$i][1] - $points[$i][0] * $points[$i - 1][1];
        }

        return abs($sum) / 2;
    }
}
