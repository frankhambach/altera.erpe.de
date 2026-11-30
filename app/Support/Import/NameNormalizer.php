<?php

namespace App\Support\Import;

use Illuminate\Support\Str;

/**
 * Turns the names the source files use into the names stored in the
 * database. Each source writes names its own way, so there is one rule per
 * source; they differ on purpose and are not interchangeable.
 */
class NameNormalizer
{
    /**
     * An area as the geography sheet lists it, without a compass prefix:
     * "East Anglia" is filed under "Anglia".
     */
    public static function area(string $value): string
    {
        if (Str::startsWith($value, ['East ', 'West '])) {
            return Str::substr($value, 5);
        }

        if (Str::startsWith($value, ['North ', 'South '])) {
            return Str::substr($value, 6);
        }

        return $value;
    }

    /**
     * A polity as the world sheet writes it: without a parenthesised note,
     * a leading article or a trailing `+`.
     */
    public static function country(string $value): string
    {
        $value = static::culture($value);

        if (Str::endsWith($value, '+')) {
            $value = Str::substr($value, 0, Str::length($value) - 1);
        }

        return $value;
    }

    /**
     * A polity as the language sheet writes it: without a parenthesised note
     * or a leading article.
     */
    public static function culture(string $value): string
    {
        $value = Str::before($value, ' (');
        if (Str::startsWith($value, ['the ', 'The '])) {
            $value = Str::substr($value, 4);
        }

        return $value;
    }

    /** A feature id in the GeoJSON: without a trailing `+` or a parenthesis. */
    public static function feature(string $value): string
    {
        return Str::of($value)->rtrim('+')->before('(');
    }

    /** A polity as the flag sheet writes it, without its `(SON)` suffixes. */
    public static function flag(string $value): string
    {
        $value = Str::before($value, ' (');
        if (Str::endsWith($value, ' ZOA (SON)')) {
            $value = Str::substr($value, 0, Str::length($value) - 10);
        }

        if (Str::endsWith($value, ' (SON)')) {
            $value = Str::substr($value, 0, Str::length($value) - 6);
        }

        return $value;
    }

    /**
     * A cell's text without surrounding whitespace, including the
     * non-breaking spaces the sheets contain.
     */
    public static function trim(mixed $value): string
    {
        return trim((string) $value, " \n\r\t\v\x00\u{a0}");
    }
}
