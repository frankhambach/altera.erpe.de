<?php

use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\NameKind;
use App\Enums\NodeLevel;
use App\Enums\PolityKind;
use App\Exceptions\DomainRuleViolation;
use App\Models\Polity;
use App\Models\Script;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorldBuilder;

// The rules that keep the domain consistent. The models refuse every one;
// the database refuses the row-local ones and those a key can express, so
// that a raw insert cannot slip past either.

beforeEach(function () {
    $this->world = new WorldBuilder;
    $this->world->region('Kalmar')->area('Isles');
});

test('a codependency cannot belong to a confederation', function () {
    $this->world->confederation('Unia');

    $this->world->member('Osa', PolityKind::Codependency);
})->throws(DomainRuleViolation::class, 'The codependency \'osa\' cannot belong to a confederation.');

test('a dependency cannot belong to a member', function () {
    $member = $this->world->federation('Unia')->member('Osa')->lastPolity();

    $this->world->dependency('Skerry', of: $member);
})->throws(DomainRuleViolation::class, 'The dependency \'skerry\' cannot belong to a codependency.');

test('a language family cannot be assigned', function () {
    $family = $this->world->group('Unic');
    $this->world->independency('Osa');

    $this->world->lastPolity()->assignments()->create([
        'dimension' => Dimension::Languages, 'role' => AssignmentRole::Primary, 'nodeId' => $family->id,
    ]);
})->throws(DomainRuleViolation::class, 'A polity cannot be assigned a group in the languages dimension.');

test('a member cannot have its own placement', function () {
    $this->world->federation('Unia');

    $this->world->member('Osa', attributes: ['areaId' => 1, 'regionId' => 1]);
})->throws(DomainRuleViolation::class, 'The codependency \'osa\' takes its placement from its parent and cannot have its own.');

test('a member cannot have its own placement in the database either', function () {
    $union = $this->world->federation('Unia')->lastPolity();

    DB::table('polities')->insert([
        'slug' => 'osa', 'kind' => PolityKind::Codependency->value, 'code' => 'OS', 'parent_id' => $union->id,
        'area_id' => $union->areaId, 'region_id' => $union->regionId,
    ]);
})->throws(QueryException::class, 'polities_member_inherits_placement');

test('a name can only be given in a language', function () {
    $script = $this->world->script('Latinic');
    $polity = $this->world->independency('Osa')->lastPolity();

    $this->expectExceptionMessage("Name 'Osa' is given in node {$script->id}, which is not a language.");
    $polity->names()->create(['kind' => NameKind::Short, 'text' => 'Osa', 'languoidId' => $script->id]);
})->throws(DomainRuleViolation::class);

test('a node cannot have a level of another dimension', function () {
    Script::create(['slug' => 'latinic', 'level' => NodeLevel::Language]);
})->throws(DomainRuleViolation::class, 'A scripts node cannot have level language.');

test('a polity has one default short name', function () {
    $polity = $this->world->independency('Osa')->lastPolity();

    $polity->names()->create(['kind' => NameKind::Short, 'text' => 'Osa again']);
})->throws(QueryException::class);

test('a religion cannot be assigned instead of a sect', function () {
    $religion = $this->world->religion('Unism');
    $this->world->independency('Osa');

    $this->world->lastPolity()->assignments()->create([
        'dimension' => Dimension::Religions, 'role' => AssignmentRole::Primary, 'nodeId' => $religion->id,
    ]);
})->throws(DomainRuleViolation::class, 'A polity cannot be assigned a religion in the religions dimension.');

test('a top-level polity cannot have a parent', function () {
    $union = $this->world->federation('Unia')->lastPolity();

    $this->world->independency('Osa', attributes: ['parentId' => $union->id]);
})->throws(DomainRuleViolation::class, 'The independency \'osa\' cannot have a parent.');

test('a top-level polity needs a placement', function () {
    Polity::create(['slug' => 'osa', 'kind' => PolityKind::Independency, 'code' => 'OSA']);
})->throws(DomainRuleViolation::class, 'The independency \'osa\' needs an area and a region.');

test('an area needs its region in the database too', function () {
    DB::table('polities')->insert([
        'slug' => 'osa', 'kind' => PolityKind::Independency->value, 'code' => 'OSA', 'area_id' => 1,
    ]);
})->throws(QueryException::class, 'polities_placement_complete');

test('an interdependency cannot belong to a federation', function () {
    $this->world->federation('Unia');

    $this->world->member('Osa', PolityKind::Interdependency);
})->throws(DomainRuleViolation::class, 'The interdependency \'osa\' cannot belong to a federation.');

test('nothing can be assigned in a structural dimension', function () {
    $script = $this->world->script('Latinic');
    $this->world->independency('Osa');

    $this->world->lastPolity()->assignments()->create([
        'dimension' => Dimension::Regions, 'role' => AssignmentRole::Primary, 'nodeId' => $script->id,
    ]);
})->throws(DomainRuleViolation::class, 'Nothing can be assigned in the regions dimension.');

test('the node of an assignment must be of its dimension', function () {
    $script = $this->world->script('Latinic');
    $this->world->independency('Osa');

    $this->expectExceptionMessage("Node {$script->id} is not a languages node.");
    $this->world->lastPolity()->assignments()->create([
        'dimension' => Dimension::Languages, 'role' => AssignmentRole::Primary, 'nodeId' => $script->id,
    ]);
})->throws(DomainRuleViolation::class);

test('the node of an assignment must be of its dimension in the database too', function () {
    $script = $this->world->script('Latinic');
    $polity = $this->world->independency('Osa')->lastPolity();

    DB::table('assignments')->insert([
        'polity_id' => $polity->id, 'node_id' => $script->id,
        'dimension' => Dimension::Languages->value, 'role' => AssignmentRole::Primary->value,
    ]);
})->throws(QueryException::class);

test('two top-level polities cannot share a code', function () {
    $this->world->independency('Osa', code: 'OSA');

    $this->world->independency('Osaland', code: 'OSA');
})->throws(QueryException::class);
