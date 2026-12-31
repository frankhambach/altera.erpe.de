<?php

namespace App\Support\Topology;

use App\Exceptions\InvalidTopology;
use JsonException;

/**
 * Reads TopoJSON files.
 *
 * The source files wind their rings the opposite way from what d3 expects, for
 * which such a ring encloses the whole globe except the shape. They are reversed
 * here, once, so that nothing that uses them has to.
 *
 * Decoding the JSON of the full map takes several hundred megabytes for a
 * moment, so a caller has to allow for that. Files are read one after the
 * other, and what remains of each is small.
 */
class TopologyReader
{
    /** Packed coordinates are in millionths of a degree. */
    private const UNITS_PER_DEGREE = 1_000_000;

    /** @throws InvalidTopology */
    public function parse(string $json): Topology
    {
        try {
            $content = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidTopology("The file is not valid JSON: {$exception->getMessage()}.", previous: $exception);
        }

        if (! is_array($content) || ($content['type'] ?? null) !== 'Topology' || ! isset($content['arcs'], $content['objects'])) {
            throw new InvalidTopology('The file is not a topology.');
        }
        // Without a transform the coordinates are absolute instead of steps
        // from one point to the next, which would need a second way to read.
        if (! isset($content['transform'])) {
            throw new InvalidTopology('The topology is not quantized; it has no transform.');
        }

        $layers = [];
        foreach ($content['objects'] as $name => $object) {
            $layers[$name] = $this->readLayer((string) $name, $object, count($content['arcs']));
        }

        $arcs = [];
        foreach ($content['arcs'] as $index => $points) {
            $arcs[$index + 1] = $this->packArc($points, $content['transform'], $index + 1);
        }

        return new Topology($arcs, $layers);
    }

    /** @throws InvalidTopology */
    public function read(string $path): Topology
    {
        $json = is_file($path) ? file_get_contents($path) : false;
        if ($json === false) {
            throw new InvalidTopology("Cannot read $path.");
        }

        try {
            return $this->parse($json);
        } catch (InvalidTopology $exception) {
            throw new InvalidTopology("$path: {$exception->getMessage()}", previous: $exception);
        }
    }

    /**
     * Reads the same map in several precisions, and refuses files that are not
     * the same map. Only then can a shape be stored once for all of them.
     *
     * @param  array<string, string>  $paths  resolution => path
     * @return array<string, Topology> resolution => topology
     *
     * @throws InvalidTopology
     */
    public function readResolutions(array $paths): array
    {
        $topologies = [];
        foreach ($paths as $resolution => $path) {
            $topology = $this->read($path);

            $first = array_key_first($topologies);
            $differences = $first === null ? [] : $topologies[$first]->differencesFrom($topology);
            if ($differences !== []) {
                throw new InvalidTopology("The resolutions '$first' and '$resolution' are not the same map. ".implode(' ', $differences));
            }

            $topologies[$resolution] = $topology;
        }

        return $topologies;
    }

    /**
     * @param  list<array{int, int}>  $points  the first point, then the step to each next one
     * @param  array{scale: array{float, float}, translate: array{float, float}}  $transform
     */
    private function packArc(array $points, array $transform, int $number): string
    {
        if (count($points) < 2) {
            throw new InvalidTopology("Arc $number has fewer than two points.");
        }

        [$scaleX, $scaleY] = $transform['scale'];
        [$translateX, $translateY] = $transform['translate'];

        $x = $y = 0;
        $coordinates = [];
        foreach ($points as [$stepX, $stepY]) {
            $x += $stepX;
            $y += $stepY;
            $coordinates[] = (int) round(($x * $scaleX + $translateX) * self::UNITS_PER_DEGREE);
            $coordinates[] = (int) round(($y * $scaleY + $translateY) * self::UNITS_PER_DEGREE);
        }

        return pack('V*', ...$coordinates);
    }

    /** @return array<int|string, list<list<list<int>>>> name => polygons */
    private function readLayer(string $layer, array $object, int $arcCount): array
    {
        $shapes = [];
        foreach ($object['geometries'] ?? throw new InvalidTopology("The layer '$layer' is not a collection of shapes.") as $geometry) {
            $name = $geometry['id'] ?? throw new InvalidTopology("The layer '$layer' has a shape without a name.");
            if (isset($shapes[$name])) {
                throw new InvalidTopology("The layer '$layer' has two shapes named '$name'.");
            }

            $polygons = match ($geometry['type']) {
                'MultiPolygon' => $geometry['arcs'],
                'Polygon' => [$geometry['arcs']],
                default => throw new InvalidTopology("The shape '$name' in '$layer' is neither a polygon nor a multipolygon."),
            };

            // TopoJSON counts arcs from 0 and writes a reversed one as its
            // complement, so -1 is arc 0 backwards. Counting from 1 turns that
            // into a plain minus sign and leaves negative numbers as they are.
            array_walk_recursive($polygons, function (int &$arc) use ($arcCount, $layer, $name) {
                $arc = $arc < 0 ? $arc : $arc + 1;
                if (abs($arc) > $arcCount) {
                    throw new InvalidTopology("The shape '$name' in '$layer' uses an arc that does not exist.");
                }
            });

            $shapes[$name] = array_map(fn (array $rings) => array_map($this->reverse(...), $rings), $polygons);
        }

        return $shapes;
    }

    /**
     * @param  list<int>  $ring
     * @return list<int>
     */
    private function reverse(array $ring): array
    {
        return array_map(fn (int $arc) => -$arc, array_reverse($ring));
    }
}
