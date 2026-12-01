<?php

namespace Tests\Unit\Domain;

use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\NameKind;
use App\Enums\NodeLevel;
use App\Enums\PolityKind;
use App\Exceptions\DomainRuleViolation;
use App\Models\Polity;
use App\Models\Script;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorldBuilder;
use Tests\TestCase;

/**
 * The rules that keep the domain consistent. The models refuse every one;
 * the database refuses the row-local ones and those a key can express, so
 * that a raw insert cannot slip past either.
 */
class DomainRulesTest extends TestCase
{
    use RefreshDatabase;

    private WorldBuilder $world;

    protected function setUp(): void
    {
        parent::setUp();

        $this->world = new WorldBuilder();
        $this->world->region('Kalmar')->area('Isles');
    }

    public function test_a_codependency_cannot_belong_to_a_confederation(): void
    {
        $this->world->confederation('Unia');

        $this->expectRefusal('The codependency \'osa\' cannot belong to a confederation.');
        $this->world->member('Osa', PolityKind::Codependency);
    }

    public function test_a_dependency_cannot_belong_to_a_member(): void
    {
        $member = $this->world->federation('Unia')->member('Osa')->lastPolity();

        $this->expectRefusal('The dependency \'skerry\' cannot belong to a codependency.');
        $this->world->dependency('Skerry', of: $member);
    }

    public function test_a_language_family_cannot_be_assigned(): void
    {
        $family = $this->world->group('Unic');
        $this->world->independency('Osa');

        $this->expectRefusal('A polity cannot be assigned a group in the languages dimension.');
        $this->world->lastPolity()->assignments()->create([
            'dimension' => Dimension::Languages, 'role' => AssignmentRole::Primary, 'nodeId' => $family->id,
        ]);
    }

    public function test_a_member_cannot_have_its_own_placement(): void
    {
        $this->world->federation('Unia');

        $this->expectRefusal('The codependency \'osa\' takes its placement from its parent and cannot have its own.');
        $this->world->member('Osa', attributes: ['areaId' => 1, 'regionId' => 1]);
    }

    public function test_a_member_cannot_have_its_own_placement_in_the_database_either(): void
    {
        $union = $this->world->federation('Unia')->lastPolity();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/polities_member_inherits_placement/');
        DB::table('polities')->insert([
            'slug' => 'osa', 'kind' => PolityKind::Codependency->value, 'code' => 'OS', 'parent_id' => $union->id,
            'area_id' => $union->areaId, 'region_id' => $union->regionId,
        ]);
    }

    public function test_a_name_can_only_be_given_in_a_language(): void
    {
        $script = $this->world->script('Latinic');
        $polity = $this->world->independency('Osa')->lastPolity();

        $this->expectRefusal("Name 'Osa' is given in node {$script->id}, which is not a language.");
        $polity->names()->create(['kind' => NameKind::Short, 'text' => 'Osa', 'languoidId' => $script->id]);
    }

    public function test_a_node_cannot_have_a_level_of_another_dimension(): void
    {
        $this->expectRefusal('A scripts node cannot have level language.');
        Script::create(['slug' => 'latinic', 'level' => NodeLevel::Language]);
    }

    public function test_a_polity_has_one_default_short_name(): void
    {
        $polity = $this->world->independency('Osa')->lastPolity();

        $this->expectException(QueryException::class);
        $polity->names()->create(['kind' => NameKind::Short, 'text' => 'Osa again']);
    }

    public function test_a_religion_cannot_be_assigned_instead_of_a_sect(): void
    {
        $religion = $this->world->religion('Unism');
        $this->world->independency('Osa');

        $this->expectRefusal('A polity cannot be assigned a religion in the religions dimension.');
        $this->world->lastPolity()->assignments()->create([
            'dimension' => Dimension::Religions, 'role' => AssignmentRole::Primary, 'nodeId' => $religion->id,
        ]);
    }

    public function test_a_top_level_polity_cannot_have_a_parent(): void
    {
        $union = $this->world->federation('Unia')->lastPolity();

        $this->expectRefusal('The independency \'osa\' cannot have a parent.');
        $this->world->independency('Osa', attributes: ['parentId' => $union->id]);
    }

    public function test_a_top_level_polity_needs_a_placement(): void
    {
        $this->expectRefusal('The independency \'osa\' needs an area and a region.');
        Polity::create(['slug' => 'osa', 'kind' => PolityKind::Independency, 'code' => 'OSA']);
    }

    public function test_an_area_needs_its_region_in_the_database_too(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/polities_placement_complete/');
        DB::table('polities')->insert([
            'slug' => 'osa', 'kind' => PolityKind::Independency->value, 'code' => 'OSA', 'area_id' => 1,
        ]);
    }

    public function test_an_interdependency_cannot_belong_to_a_federation(): void
    {
        $this->world->federation('Unia');

        $this->expectRefusal('The interdependency \'osa\' cannot belong to a federation.');
        $this->world->member('Osa', PolityKind::Interdependency);
    }

    public function test_nothing_can_be_assigned_in_a_structural_dimension(): void
    {
        $script = $this->world->script('Latinic');
        $this->world->independency('Osa');

        $this->expectRefusal('Nothing can be assigned in the regions dimension.');
        $this->world->lastPolity()->assignments()->create([
            'dimension' => Dimension::Regions, 'role' => AssignmentRole::Primary, 'nodeId' => $script->id,
        ]);
    }

    public function test_the_node_of_an_assignment_must_be_of_its_dimension(): void
    {
        $script = $this->world->script('Latinic');
        $this->world->independency('Osa');

        $this->expectRefusal("Node {$script->id} is not a languages node.");
        $this->world->lastPolity()->assignments()->create([
            'dimension' => Dimension::Languages, 'role' => AssignmentRole::Primary, 'nodeId' => $script->id,
        ]);
    }

    public function test_the_node_of_an_assignment_must_be_of_its_dimension_in_the_database_too(): void
    {
        $script = $this->world->script('Latinic');
        $polity = $this->world->independency('Osa')->lastPolity();

        $this->expectException(QueryException::class);
        DB::table('assignments')->insert([
            'polity_id' => $polity->id, 'node_id' => $script->id,
            'dimension' => Dimension::Languages->value, 'role' => AssignmentRole::Primary->value,
        ]);
    }

    public function test_two_top_level_polities_cannot_share_a_code(): void
    {
        $this->world->independency('Osa', code: 'OSA');

        $this->expectException(QueryException::class);
        $this->world->independency('Osaland', code: 'OSA');
    }

    private function expectRefusal(string $message): void
    {
        $this->expectException(DomainRuleViolation::class);
        $this->expectExceptionMessage($message);
    }
}
