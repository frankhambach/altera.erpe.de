<?php

namespace Tests\Unit\Graph;

use App\Enums\Dimension;
use App\Enums\NodeKind;
use App\Enums\NodeLevel;
use App\Exceptions\DomainRuleViolation;
use App\Models\Faith;
use App\Models\Languoid;
use App\Models\Node;
use App\Models\Script;
use App\Support\Graph\NodeGraph;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NodeGraphTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Languoid> */
    private array $nodes = [];

    public function test_a_creole_reaches_every_family_it_descends_from(): void
    {
        $this->buildLanguages();

        $this->assertEqualsCanonicalizing(['north', 'south'], $this->node('creole')->families()->pluck('slug')->all());
        $this->assertSame(['northish'], $this->node('creole')->genera()->pluck('slug')->all());
    }

    public function test_cross_dimension_edges_are_refused(): void
    {
        $language = $this->languoid('lang', NodeLevel::Language);
        $script = Script::create(['slug' => 'script', 'level' => NodeLevel::Script]);
        DB::table('node_edges')->insert(['parent_id' => $script->id, 'child_id' => $language->id]);

        $this->expectException(DomainRuleViolation::class);
        $this->expectExceptionMessage('script → lang crosses out of the languages dimension');
        $this->rebuild();
    }

    public function test_cycles_are_refused_and_named(): void
    {
        $this->languoid('a', NodeLevel::Group);
        $this->languoid('b', NodeLevel::Group, parents: ['a']);
        $this->languoid('c', NodeLevel::Group, parents: ['b']);
        $this->node('a')->parents()->attach($this->node('c'));

        try {
            $this->rebuild();
            $this->fail('The cycle was not detected.');
        } catch (DomainRuleViolation $exception) {
            $this->assertMatchesRegularExpression('/cycle: (a → c → b → a|b → a → c → b|c → b → a → c)\./', $exception->getMessage());
        }
        $this->assertSame(0, DB::table('node_ancestors')->count(), 'A failed rebuild must not write.');
    }

    public function test_every_kind_is_derived_from_level_and_edges(): void
    {
        $this->buildLanguages();

        $this->assertKinds([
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
    }

    public function test_kinds_follow_the_edges_when_they_change(): void
    {
        $this->buildLanguages();

        $this->node('northish')->parents()->detach();
        $this->rebuild();

        $this->assertKinds(['northish' => NodeKind::Family, 'inner' => NodeKind::Genus, 'north' => NodeKind::Family]);
        $this->assertEqualsCanonicalizing(['northish', 'south'], $this->node('creole')->families()->pluck('slug')->all());
    }

    public function test_other_dimensions_take_their_kind_from_their_level_and_keep_their_closure(): void
    {
        $religion = Faith::create(['slug' => 'faith', 'level' => NodeLevel::Religion]);
        $sect = Faith::create(['slug' => 'sect', 'level' => NodeLevel::Sect]);
        $sect->parents()->attach($religion);
        (new NodeGraph)->rebuild(Dimension::Religions);
        $this->buildLanguages();

        $this->assertSame(NodeKind::Religion, $religion->fresh()->kind);
        $this->assertSame(NodeKind::Sect, $sect->fresh()->kind);
        $this->assertSame(['faith', 'sect'], $sect->ancestors()->orderBy('slug')->pluck('slug')->all(),
            'Rebuilding languages must not touch the closure of religions.');
    }

    public function test_rebuilding_twice_gives_the_same_result(): void
    {
        $this->buildLanguages();
        $first = $this->snapshot();

        $this->rebuild();

        $this->assertSame($first, $this->snapshot());
    }

    public function test_the_closure_records_the_shortest_path(): void
    {
        $this->buildLanguages();

        $this->assertSame([
            'creole' => 0, 'lect' => 1, 'southern' => 1, 'inner' => 2, 'south' => 2, 'northish' => 3, 'north' => 4,
        ], $this->depthsAbove('creole'));
        // Reachable directly and through `dialect`: the direct edge wins.
        $this->assertSame(1, $this->depthsAbove('mixed')['lect']);
        $this->assertSame(['isolate' => 0], $this->depthsAbove('isolate'));
    }

    public function test_the_family_members_outside_creoles_leave_out_creole_lines(): void
    {
        $this->buildLanguages();

        $members = $this->node('north')->descendants()->outsideCreoles()->pluck('slug')->all();

        $this->assertEqualsCanonicalizing(['north', 'northish', 'inner', 'lect', 'dialect'], $members);
    }

    public function test_the_subgroups_are_the_ancestors_directly_below_a_root(): void
    {
        $this->buildLanguages();

        $this->assertEqualsCanonicalizing(['northish', 'southern'], $this->node('creole')->subGroups()->pluck('slug')->all());
        $this->assertSame(['northish'], $this->node('dialect')->subGroups()->pluck('slug')->all());
        $this->assertSame(['northish'], $this->node('northish')->subGroups()->pluck('slug')->all());
        $this->assertSame([], $this->node('north')->subGroups()->pluck('slug')->all());
    }

    /** @param  array<string, NodeKind>  $expected */
    private function assertKinds(array $expected): void
    {
        $actual = Node::query()->whereIn('slug', array_keys($expected))->pluck('kind', 'slug')->all();
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    /**
     * Two families. `north` descends through a genus and a branch to a lect
     * with a dialect; `south` holds a lect directly. A creole of the two lects
     * has a dialect of its own, and `mixed` is a creole of a lect and that
     * lect's own dialect. `isolate` is a language with no parent.
     */
    private function buildLanguages(): void
    {
        $this->languoid('north', NodeLevel::Group);
        $this->languoid('northish', NodeLevel::Group, parents: ['north']);
        $this->languoid('inner', NodeLevel::Group, parents: ['northish']);
        $this->languoid('lect', NodeLevel::Language, parents: ['inner']);
        $this->languoid('dialect', NodeLevel::Language, parents: ['lect']);
        $this->languoid('south', NodeLevel::Group);
        $this->languoid('southern', NodeLevel::Language, parents: ['south']);
        $this->languoid('creole', NodeLevel::Language, parents: ['lect', 'southern']);
        $this->languoid('creole-dialect', NodeLevel::Language, parents: ['creole']);
        $this->languoid('mixed', NodeLevel::Language, parents: ['lect', 'dialect']);
        $this->languoid('isolate', NodeLevel::Language);

        $this->rebuild();
    }

    /** @return array<string, int> ancestor slug => depth */
    private function depthsAbove(string $slug): array
    {
        return $this->node($slug)->ancestors()
            ->orderBy('node_ancestors.depth')->orderBy('slug')
            ->get()
            ->mapWithKeys(fn (Node $ancestor) => [$ancestor->slug => $ancestor->pivot->depth])
            ->all();
    }

    private function languoid(string $slug, NodeLevel $level, array $parents = []): Languoid
    {
        $languoid = Languoid::create(['slug' => $slug, 'level' => $level]);
        foreach ($parents as $parent) {
            $languoid->parents()->attach($this->node($parent));
        }

        return $this->nodes[$slug] = $languoid;
    }

    private function node(string $slug): Languoid
    {
        return $this->nodes[$slug];
    }

    private function rebuild(): void
    {
        (new NodeGraph)->rebuild(Dimension::Languages);
    }

    private function snapshot(): array
    {
        return [
            DB::table('node_ancestors')->orderBy('ancestor_id')->orderBy('descendant_id')->get()->map(fn ($row) => (array) $row)->all(),
            DB::table('nodes')->orderBy('id')->pluck('kind', 'id')->all(),
        ];
    }
}
