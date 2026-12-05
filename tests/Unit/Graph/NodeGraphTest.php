<?php

use App\Enums\Dimension;
use App\Enums\NodeKind;
use App\Enums\NodeLevel;
use App\Exceptions\DomainRuleViolation;
use App\Models\Faith;
use App\Models\Languoid;
use App\Models\Node;
use App\Models\Script;
use App\Support\Graph\NodeGraph;
use Illuminate\Support\Facades\DB;

test('a creole reaches every family it descends from', function () {
    buildLanguages();

    $this->assertEqualsCanonicalizing(['north', 'south'], languoidNamed('creole')->families()->pluck('slug')->all());
    $this->assertSame(['northish'], languoidNamed('creole')->genera()->pluck('slug')->all());
});

test('cross-dimension edges are refused', function () {
    $language = languoid('lang', NodeLevel::Language);
    $script = Script::create(['slug' => 'script', 'level' => NodeLevel::Script]);
    DB::table('node_edges')->insert(['parent_id' => $script->id, 'child_id' => $language->id]);

    rebuildLanguages();
})->throws(DomainRuleViolation::class, 'script → lang crosses out of the languages dimension');

test('cycles are refused and named', function () {
    languoid('a', NodeLevel::Group);
    languoid('b', NodeLevel::Group, parents: ['a']);
    languoid('c', NodeLevel::Group, parents: ['b']);
    languoidNamed('a')->parents()->attach(languoidNamed('c'));

    try {
        rebuildLanguages();
        $this->fail('The cycle was not detected.');
    } catch (DomainRuleViolation $exception) {
        $this->assertMatchesRegularExpression('/cycle: (a → c → b → a|b → a → c → b|c → b → a → c)\./', $exception->getMessage());
    }
    $this->assertSame(0, DB::table('node_ancestors')->count(), 'A failed rebuild must not write.');
});

test('every kind is derived from level and edges', function () {
    buildLanguages();

    assertKinds([
        'north' => NodeKind::Family,
        'south' => NodeKind::Family,
        'northish' => NodeKind::Genus,
        'inner' => NodeKind::Branch,
        'lect' => NodeKind::Lect,
        'dialect' => NodeKind::Dialect,
        'southern' => NodeKind::Lect,
        'creole' => NodeKind::Creole,
        'creole-dialect' => NodeKind::Dialect,
        'isolate' => NodeKind::Lect,
    ]);
});

test('kinds follow the edges when they change', function () {
    buildLanguages();

    languoidNamed('northish')->parents()->detach();
    rebuildLanguages();

    assertKinds(['northish' => NodeKind::Family, 'inner' => NodeKind::Genus, 'north' => NodeKind::Family]);
    $this->assertEqualsCanonicalizing(['northish', 'south'], languoidNamed('creole')->families()->pluck('slug')->all());
});

test('other dimensions take their kind from their level and keep their closure', function () {
    $religion = Faith::create(['slug' => 'faith', 'level' => NodeLevel::Religion]);
    $sect = Faith::create(['slug' => 'sect', 'level' => NodeLevel::Sect]);
    $sect->parents()->attach($religion);
    (new NodeGraph)->rebuild(Dimension::Religions);
    buildLanguages();

    $this->assertSame(NodeKind::Religion, $religion->fresh()->kind);
    $this->assertSame(NodeKind::Sect, $sect->fresh()->kind);
    $this->assertSame(['faith', 'sect'], $sect->ancestors()->orderBy('slug')->pluck('slug')->all(),
        'Rebuilding languages must not touch the closure of religions.');
});

test('rebuilding twice gives the same result', function () {
    buildLanguages();
    $first = graphSnapshot();

    rebuildLanguages();

    $this->assertSame($first, graphSnapshot());
});

test('the closure records the shortest path', function () {
    buildLanguages();

    $this->assertSame([
        'creole' => 0, 'lect' => 1, 'southern' => 1, 'inner' => 2, 'south' => 2, 'northish' => 3, 'north' => 4,
    ], depthsAbove('creole'));
    // Reachable directly and through `dialect`: the direct edge wins.
    $this->assertSame(1, depthsAbove('mixed')['lect']);
    $this->assertSame(['isolate' => 0], depthsAbove('isolate'));
});

test('the family members outside creoles leave out creole lines', function () {
    buildLanguages();

    $members = languoidNamed('north')->descendants()->outsideCreoles()->pluck('slug')->all();

    $this->assertEqualsCanonicalizing(['north', 'northish', 'inner', 'lect', 'dialect'], $members);
});

test('the subgroups are the ancestors directly below a root', function () {
    buildLanguages();

    $this->assertEqualsCanonicalizing(['northish', 'southern'], languoidNamed('creole')->subGroups()->pluck('slug')->all());
    $this->assertSame(['northish'], languoidNamed('dialect')->subGroups()->pluck('slug')->all());
    $this->assertSame(['northish'], languoidNamed('northish')->subGroups()->pluck('slug')->all());
    $this->assertSame([], languoidNamed('north')->subGroups()->pluck('slug')->all());
});

/** @param  array<string, NodeKind>  $expected */
function assertKinds(array $expected): void
{
    $actual = Node::query()->whereIn('slug', array_keys($expected))->pluck('kind', 'slug')->all();
    ksort($expected);
    ksort($actual);
    test()->assertSame($expected, $actual);
}

/**
 * Two families. `north` descends through a genus and a branch to a lect
 * with a dialect; `south` holds a lect directly. A creole of the two lects
 * has a dialect of its own, and `mixed` is a creole of a lect and that
 * lect's own dialect. `isolate` is a language with no parent.
 */
function buildLanguages(): void
{
    languoid('north', NodeLevel::Group);
    languoid('northish', NodeLevel::Group, parents: ['north']);
    languoid('inner', NodeLevel::Group, parents: ['northish']);
    languoid('lect', NodeLevel::Language, parents: ['inner']);
    languoid('dialect', NodeLevel::Language, parents: ['lect']);
    languoid('south', NodeLevel::Group);
    languoid('southern', NodeLevel::Language, parents: ['south']);
    languoid('creole', NodeLevel::Language, parents: ['lect', 'southern']);
    languoid('creole-dialect', NodeLevel::Language, parents: ['creole']);
    languoid('mixed', NodeLevel::Language, parents: ['lect', 'dialect']);
    languoid('isolate', NodeLevel::Language);

    rebuildLanguages();
}

/** @return array<string, int> ancestor slug => depth */
function depthsAbove(string $slug): array
{
    return languoidNamed($slug)->ancestors()
        ->orderBy('node_ancestors.depth')->orderBy('slug')
        ->get()
        ->mapWithKeys(fn (Node $ancestor) => [$ancestor->slug => $ancestor->pivot->depth])
        ->all();
}

function graphSnapshot(): array
{
    return [
        DB::table('node_ancestors')->orderBy('ancestor_id')->orderBy('descendant_id')->get()->map(fn ($row) => (array) $row)->all(),
        DB::table('nodes')->orderBy('id')->pluck('kind', 'id')->all(),
    ];
}

function languoid(string $slug, NodeLevel $level, array $parents = []): Languoid
{
    $languoid = Languoid::create(['slug' => $slug, 'level' => $level]);
    foreach ($parents as $parent) {
        $languoid->parents()->attach(languoidNamed($parent));
    }

    return $languoid;
}

function languoidNamed(string $slug): Languoid
{
    return Languoid::where('slug', $slug)->firstOrFail();
}

function rebuildLanguages(): void
{
    (new NodeGraph)->rebuild(Dimension::Languages);
}
