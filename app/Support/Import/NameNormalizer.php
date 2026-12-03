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

    /**
     * A feature id in the GeoJSON: without a parenthesised piece number, a
     * trailing `+` or the spaces around them.
     */
    public static function feature(string $value): string
    {
        return Str::of($value)->before('(')->trim()->rtrim('+')->trim()->toString();
    }

    /**
     * A polity as the flag sheet writes it: without its Society of Nations
     * suffix, ` (SON)` or ` ZOA (SON)`, or any other parenthesised note.
     * "Chernobyl ZOA (SON)" is Chernobyl.
     */
    public static function flag(string $value): string
    {
        foreach ([' ZOA (SON)', ' (SON)'] as $suffix) {
            if (Str::endsWith($value, $suffix)) {
                $value = Str::beforeLast($value, $suffix);
                break;
            }
        }

        return Str::before($value, ' (');
    }

    /**
     * A cell's text without surrounding whitespace, including the
     * non-breaking spaces the sheets contain.
     *
     * Not PHP's `trim()`, which takes its characters byte by byte: given the
     * two bytes of a non-breaking space, it would also strip the second byte
     * of a character such as "à".
     */
    public static function trim(mixed $value): string
    {
        $value = (string) $value;

        return preg_replace('/^[\s\x{a0}\x{0}]+|[\s\x{a0}\x{0}]+$/u', '', $value)
            // Not valid UTF-8: only ASCII whitespace can be removed safely.
            ?? trim($value, " \n\r\t\v\x00");
    }
}
