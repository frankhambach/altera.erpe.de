<?php

namespace App\Support\Topology;

use App\Enums\TopologyLayer;

/**
 * The content of one topology file.
 *
 * Arcs are numbered from 1, as in the `arcs` table, and packed the way that
 * table stores them: pairs of longitude and latitude as signed little-endian
 * 32-bit integers, in millionths of a degree. Packed, the full map takes a
 * fraction of the memory it takes as arrays.
 *
 * A layer maps the name of each shape to its polygons, a polygon is a list of
 * rings, and a ring is a list of arc numbers. A negative number means the ring
 * follows that arc backwards. Rings run in the direction d3 expects, the outer
 * one clockwise and holes counterclockwise. PHP turns a name such as `15` into an integer
 * key, so cast names to strings before comparing them.
 */
final readonly class Topology
{
    /** The bytes of one packed point. */
    public const POINT_BYTES = 8;

    /**
     * @param  array<int, string>  $arcs
     * @param  array<string, array<int|string, list<list<list<int>>>>>  $layers
     */
    public function __construct(public array $arcs, public array $layers) {}

    /**
     * What keeps the two from being the same map in different precisions: they
     * must have the same shapes, made of the same arcs, and each arc must start
     * and end at the same points. The order of the shapes does not matter.
     *
     * @return string[] one sentence per difference; empty if they agree
     */
    public function differencesFrom(self $other): array
    {
        $differences = [];

        foreach (array_keys($this->layers + $other->layers) as $layer) {
            if (! isset($this->layers[$layer], $other->layers[$layer])) {
                $differences[] = "Only one of them has the layer '$layer'.";

                continue;
            }

            $shapes = $this->layers[$layer];
            $otherShapes = $other->layers[$layer];
            $unmatched = array_keys(array_diff_key($shapes, $otherShapes) + array_diff_key($otherShapes, $shapes));
            if ($unmatched !== []) {
                $differences[] = "Only one of them has these shapes in '$layer': ".$this->summarize($unmatched).'.';
            }

            $changed = array_keys(array_filter(
                array_intersect_key($shapes, $otherShapes),
                fn (array $polygons, int|string $name) => $polygons !== $otherShapes[$name],
                ARRAY_FILTER_USE_BOTH,
            ));
            if ($changed !== []) {
                $differences[] = "These shapes in '$layer' are made of different arcs: ".$this->summarize($changed).'.';
            }
        }

        if (count($this->arcs) !== count($other->arcs)) {
            $differences[] = sprintf('One has %d arcs, the other %d.', count($this->arcs), count($other->arcs));

            return $differences;
        }

        $moved = array_keys(array_filter(
            $this->arcs,
            fn (string $arc, int $number) => $this->endPoints($arc) !== $this->endPoints($other->arcs[$number]),
            ARRAY_FILTER_USE_BOTH,
        ));
        if ($moved !== []) {
            $differences[] = 'These arcs have different end points: '.$this->summarize($moved).'.';
        }

        return $differences;
    }

    /** @return string[] the names of layers that are not a `TopologyLayer` */
    public function unknownLayers(): array
    {
        return array_values(array_filter(
            array_map(strval(...), array_keys($this->layers)),
            fn (string $layer) => TopologyLayer::tryFrom($layer) === null,
        ));
    }

    private function endPoints(string $arc): string
    {
        return substr($arc, 0, self::POINT_BYTES).substr($arc, -self::POINT_BYTES);
    }

    /** The first few of a list that may have thousands of entries. */
    private function summarize(array $items): string
    {
        $shown = implode(', ', array_slice($items, 0, 5));
        $more = count($items) - 5;

        return $more > 0 ? "$shown and $more more" : $shown;
    }
}
