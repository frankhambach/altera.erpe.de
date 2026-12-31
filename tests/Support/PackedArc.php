<?php

namespace Tests\Support;

/** Arcs for tests, packed the way the `arcs` table stores them. */
class PackedArc
{
    /** @param  array{float, float}  ...$points  longitude and latitude in degrees */
    public static function of(array ...$points): string
    {
        return pack('V*', ...array_map(fn (float $degrees) => (int) round($degrees * 1e6), array_merge(...$points)));
    }
}
