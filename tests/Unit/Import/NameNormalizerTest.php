<?php

use App\Support\Import\NameNormalizer;

// One case per rule. Each source file writes names its own way, so the rules
// differ on purpose.

test('a country loses its note, article and plus', function () {
    expect(NameNormalizer::country('The Pescadores (Islands)+'))->toBe('Pescadores')
        ->and(NameNormalizer::country('Navarre+'))->toBe('Navarre')
        ->and(NameNormalizer::country('Navarre'))->toBe('Navarre');
});

test('a culture loses its note and article but keeps a plus', function () {
    expect(NameNormalizer::culture('the Pescadores (Islands)'))->toBe('Pescadores')
        ->and(NameNormalizer::culture('Navarre+'))->toBe('Navarre+');
});

test('a feature id loses its plus and its piece number', function () {
    expect(NameNormalizer::feature('Navarre+'))->toBe('Navarre')
        ->and(NameNormalizer::feature('Martinique(2)'))->toBe('Martinique')
        ->and(NameNormalizer::feature('Martinique (2)'))->toBe('Martinique', 'No space is left behind.')
        ->and(NameNormalizer::feature('Navarre+ (2)'))->toBe('Navarre');
});

test('a flag name loses its suffix', function () {
    expect(NameNormalizer::flag('Andamana (SON)'))->toBe('Andamana')
        ->and(NameNormalizer::flag('Chernobyl ZOA (SON)'))->toBe('Chernobyl')
        ->and(NameNormalizer::flag('Mammoth Is. (SON)'))->toBe('Mammoth Is.')
        ->and(NameNormalizer::flag('Navarre (Old)'))->toBe('Navarre')
        ->and(NameNormalizer::flag('Navarre'))->toBe('Navarre');
});

test('an area loses its compass prefix', function () {
    expect(NameNormalizer::area('East Anglia'))->toBe('Anglia')
        ->and(NameNormalizer::area('West Anglia'))->toBe('Anglia')
        ->and(NameNormalizer::area('North Dakota'))->toBe('Dakota')
        ->and(NameNormalizer::area('South Dakota'))->toBe('Dakota')
        ->and(NameNormalizer::area('Eastland'))->toBe('Eastland');
});

test('trim keeps characters that share a byte with a non-breaking space', function () {
    // "à" is C3 A0 and "¿" is C2 BF: each shares a byte with U+00A0
    // (C2 A0), which a byte-wise trim would take apart.
    expect(NameNormalizer::trim("Bogotà\u{a0}"))->toBe('Bogotà')
        ->and(NameNormalizer::trim(' ¿Qué?'))->toBe('¿Qué?')
        ->and(mb_substr(NameNormalizer::trim("x\u{a0}y"), 1, 1))->toBe("\u{a0}", 'Inner spaces stay.');
});

test('trim removes non-breaking spaces', function () {
    expect(NameNormalizer::trim("\u{a0} Navarre\t\u{a0}"))->toBe('Navarre')
        ->and(NameNormalizer::trim(null))->toBe('')
        ->and(NameNormalizer::trim(12))->toBe('12');
});
