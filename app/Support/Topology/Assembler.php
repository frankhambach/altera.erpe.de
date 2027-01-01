<?php

namespace App\Support\Topology;

/**
 * Turns lists of arc numbers into coordinates. The arcs may be of any
 * resolution, and need only include those the rings use.
 */
final readonly class Assembler
{
    private const UNITS_PER_DEGREE = 1_000_000;

    /** @param  array<int, string>  $arcs  number => points, packed as in `Topology` */
    public function __construct(private array $arcs) {}

    /**
     * The first and the last point of an arc in the direction its sign gives,
     * packed, to find out which arcs meet.
     *
     * @return array{string, string}
     */
    public function endPoints(int $arc): array
    {
        $points = $this->arcs[abs($arc)];
        $first = substr($points, 0, Topology::POINT_BYTES);
        $last = substr($points, -Topology::POINT_BYTES);

        return $arc > 0 ? [$first, $last] : [$last, $first];
    }

    /**
     * The points of one arc as longitude and latitude in degrees, in the
     * direction its sign gives.
     *
     * @return list<array{float, float}>
     */
    public function line(int $arc): array
    {
        // `l` reads the machine's own byte order, because PHP has no code for
        // signed little-endian integers. Every machine in use is little-endian.
        $points = array_map(
            fn (array $point) => [$point[0] / self::UNITS_PER_DEGREE, $point[1] / self::UNITS_PER_DEGREE],
            array_chunk(unpack('l*', $this->arcs[abs($arc)]), 2),
        );

        return $arc > 0 ? $points : array_reverse($points);
    }

    /**
     * @param  list<list<list<int>>>  $polygons
     * @return list<list<list<array{float, float}>>> the coordinates of a GeoJSON multipolygon
     */
    public function polygons(array $polygons): array
    {
        return array_map(fn (array $rings) => array_map($this->ring(...), $rings), $polygons);
    }

    /**
     * The points of a ring as longitude and latitude in degrees. The last
     * repeats the first, as in GeoJSON.
     *
     * @param  list<int>  $arcs
     * @return list<array{float, float}>
     */
    public function ring(array $arcs): array
    {
        $ring = [];
        foreach ($arcs as $arc) {
            $points = $this->line($arc);
            // An arc starts where the one before it ended.
            foreach ($ring === [] ? $points : array_slice($points, 1) as $point) {
                $ring[] = $point;
            }
        }

        return $ring;
    }
}
