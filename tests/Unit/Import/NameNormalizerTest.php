<?php

namespace Tests\Unit\Import;

use App\Support\Import\NameNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * One case per rule. Each source file writes names its own way, so the rules
 * differ on purpose.
 */
class NameNormalizerTest extends TestCase
{
    public function test_a_country_loses_its_note_article_and_plus(): void
    {
        $this->assertSame('Pescadores', NameNormalizer::country('The Pescadores (Islands)+'));
        $this->assertSame('Navarre', NameNormalizer::country('Navarre+'));
        $this->assertSame('Navarre', NameNormalizer::country('Navarre'));
    }

    public function test_a_culture_loses_its_note_and_article_but_keeps_a_plus(): void
    {
        $this->assertSame('Pescadores', NameNormalizer::culture('the Pescadores (Islands)'));
        $this->assertSame('Navarre+', NameNormalizer::culture('Navarre+'));
    }

    public function test_a_feature_id_loses_its_plus_and_its_piece_number(): void
    {
        $this->assertSame('Navarre', NameNormalizer::feature('Navarre+'));
        $this->assertSame('Martinique', NameNormalizer::feature('Martinique(2)'));
        $this->assertSame('Martinique', NameNormalizer::feature('Martinique (2)'), 'No space is left behind.');
        $this->assertSame('Navarre', NameNormalizer::feature('Navarre+ (2)'));
    }

    public function test_a_flag_name_loses_its_suffix(): void
    {
        $this->assertSame('Andamana', NameNormalizer::flag('Andamana (SON)'));
        $this->assertSame('Chernobyl', NameNormalizer::flag('Chernobyl ZOA (SON)'));
        $this->assertSame('Mammoth Is.', NameNormalizer::flag('Mammoth Is. (SON)'));
        $this->assertSame('Navarre', NameNormalizer::flag('Navarre (Old)'));
        $this->assertSame('Navarre', NameNormalizer::flag('Navarre'));
    }

    public function test_an_area_loses_its_compass_prefix(): void
    {
        $this->assertSame('Anglia', NameNormalizer::area('East Anglia'));
        $this->assertSame('Anglia', NameNormalizer::area('West Anglia'));
        $this->assertSame('Dakota', NameNormalizer::area('North Dakota'));
        $this->assertSame('Dakota', NameNormalizer::area('South Dakota'));
        $this->assertSame('Eastland', NameNormalizer::area('Eastland'));
    }

    public function test_trim_keeps_characters_that_share_a_byte_with_a_non_breaking_space(): void
    {
        // "à" is C3 A0 and "¿" is C2 BF: each shares a byte with U+00A0
        // (C2 A0), which a byte-wise trim would take apart.
        $this->assertSame('Bogotà', NameNormalizer::trim("Bogotà\u{a0}"));
        $this->assertSame('¿Qué?', NameNormalizer::trim(' ¿Qué?'));
        $this->assertSame("\u{a0}", mb_substr(NameNormalizer::trim("x\u{a0}y"), 1, 1), 'Inner spaces stay.');
    }

    public function test_trim_removes_non_breaking_spaces(): void
    {
        $this->assertSame('Navarre', NameNormalizer::trim("\u{a0} Navarre\t\u{a0}"));
        $this->assertSame('', NameNormalizer::trim(null));
        $this->assertSame('12', NameNormalizer::trim(12));
    }
}
