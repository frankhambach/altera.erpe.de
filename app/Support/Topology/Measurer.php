<?php

namespace App\Support\Topology;

/**
 * Measures shapes: how large they are, where their centre lies and which part
 * of the globe they span.
 */
final readonly class Measurer
{
    private const ECCENTRICITY = 0.0818191908426215;

    /** The WGS 84 ellipsoid: its longer radius in km, and its eccentricity. */
    private const EQUATORIAL_RADIUS = 6378.137;

    public function __construct(private Assembler $assembler) {}

    /**
     * The area in km² on the WGS 84 ellipsoid. On a sphere, areas would come
     * out up to half a percent too large near the equator and up to one percent
     * too small near the poles.
     *
     * @param  list<list<list<int>>>  $polygons
     */
    public function area(array $polygons): float
    {
        $sum = 0.0;
        foreach (array_merge(...$polygons) as $ring) {
            $previousX = $previousY = null;
            foreach ($this->assembler->ring($ring) as [$longitude, $latitude]) {
                $x = deg2rad($longitude);
                $y = $this->areaBelow(sin(deg2rad($latitude)));
                if ($previousX !== null) {
                    $sum += ($x - $previousX) * ($y + $previousY) / 2;
                }
                [$previousX, $previousY] = [$x, $y];
            }
        }

        return $sum;
    }

    /**
     * The box around one polygon. The source map cuts polygons at 180°
     * longitude, so none crosses it.
     *
     * @param  list<list<int>>  $rings
     * @return array{float, float, float, float} west, south, east, north
     */
    public function box(array $rings): array
    {
        // Holes lie inside the outer ring.
        $points = $this->assembler->ring($rings[0]);
        $longitudes = array_column($points, 0);
        $latitudes = array_column($points, 1);

        return [min($longitudes), min($latitudes), max($longitudes), max($latitudes)];
    }

    /**
     * The smallest box around several boxes. Its west lies east of its east
     * where the shorter way around the globe crosses 180° longitude.
     *
     * @param  non-empty-list<array{float, float, float, float}>  $boxes
     * @return array{float, float, float, float} west, south, east, north
     */
    public function boxAround(array $boxes): array
    {
        $south = min(array_column($boxes, 1));
        $north = max(array_column($boxes, 3));

        // The box is what remains outside the widest gap. The gap that spans
        // 180° is the first candidate, and wins if no other is wider.
        usort($boxes, fn (array $a, array $b) => $a[0] <=> $b[0]);
        $west = $boxes[0][0];
        $east = max(array_column($boxes, 2));
        $widest = $west + 360 - $east;

        $reached = $boxes[0][2];
        foreach ($boxes as $box) {
            if ($widest < $box[0] - $reached) {
                $widest = $box[0] - $reached;
                [$west, $east] = [$box[0], $reached];
            }
            $reached = max($reached, $box[2]);
        }

        return [$west, $south, $east, $north];
    }

    /**
     * The centre of gravity, as longitude and latitude. It need not lie inside
     * the shape: that of a ring of islands lies in the sea between them.
     *
     * @param  list<list<list<int>>>  $polygons
     * @return array{float, float}
     */
    public function centre(array $polygons): array
    {
        // Along a ring, the cross products of each point with the next, scaled
        // to the length of the great circle between them, add up to a vector
        // that points to the centre of what the ring encloses. Holes run the
        // other way and subtract themselves.
        $sum = [0.0, 0.0, 0.0];
        foreach (array_merge(...$polygons) as $ring) {
            $origin = $previous = null;
            foreach ($this->assembler->ring($ring) as [$longitude, $latitude]) {
                $radius = cos(deg2rad($latitude));
                $point = [$radius * cos(deg2rad($longitude)), $radius * sin(deg2rad($longitude)), sin(deg2rad($latitude))];
                $origin ??= $point;
                if ($previous !== null) {
                    // Outer rings run clockwise, hence the reversed product.
                    $product = $this->crossProduct($point, $previous);
                    $sine = min(1.0, sqrt($product[0] ** 2 + $product[1] ** 2 + $product[2] ** 2));
                    $stretch = $sine > 0 ? asin($sine) / $sine - 1 : 0.0;

                    // Around a closed ring, taking the points relative to the
                    // first one does not change the sum of the products, but
                    // keeps it exact for small islands.
                    $relative = $this->crossProduct($this->subtract($point, $origin), $this->subtract($previous, $origin));
                    foreach ($sum as $axis => $value) {
                        $sum[$axis] = $value + $relative[$axis] + $stretch * $product[$axis];
                    }
                }
                $previous = $point;
            }
        }

        return [rad2deg(atan2($sum[1], $sum[0])), rad2deg(atan2($sum[2], hypot($sum[0], $sum[1])))];
    }

    /**
     * The area between the equator and a latitude, for a strip one radian of
     * longitude wide. Negative in the south.
     */
    private function areaBelow(float $sine): float
    {
        $e = self::ECCENTRICITY;
        $q = (1 - $e ** 2) * ($sine / (1 - ($e * $sine) ** 2) + atanh($e * $sine) / $e);

        return self::EQUATORIAL_RADIUS ** 2 * $q / 2;
    }

    /**
     * @param  array{float, float, float}  $a
     * @param  array{float, float, float}  $b
     * @return array{float, float, float}
     */
    private function crossProduct(array $a, array $b): array
    {
        return [$a[1] * $b[2] - $a[2] * $b[1], $a[2] * $b[0] - $a[0] * $b[2], $a[0] * $b[1] - $a[1] * $b[0]];
    }

    /**
     * @param  array{float, float, float}  $a
     * @param  array{float, float, float}  $b
     * @return array{float, float, float}
     */
    private function subtract(array $a, array $b): array
    {
        return [$a[0] - $b[0], $a[1] - $b[1], $a[2] - $b[2]];
    }
}
