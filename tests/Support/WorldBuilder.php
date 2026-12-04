<?php

namespace Tests\Support;

use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\GrammaticalNumber;
use App\Enums\NameKind;
use App\Enums\NodeLevel;
use App\Enums\PolityKind;
use App\Models\Area;
use App\Models\Continent;
use App\Models\Epidoxy;
use App\Models\Faith;
use App\Models\Landmass;
use App\Models\Languoid;
use App\Models\Node;
use App\Models\Polity;
use App\Models\Quarter;
use App\Models\Region;
use App\Models\Script;
use App\Support\Graph\NodeGraph;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

/**
 * Builds a small world for a test, since the domain has no model factories.
 *
 * Placement is fluent: `region()` and `area()` set where the next top-level
 * polity or dependency goes, a union collects the members created after it,
 * and `speaks()`, `writes()`, `follows()` and `holds()` assign a node to the
 * polity created last.
 *
 *     $world = new WorldBuilder();
 *     $lect = $world->language('Osan', parents: [$world->group('Unic')]);
 *     $world->region('Kalmar')->area('Isles')
 *         ->federation('Unia', code: 'UNI')
 *         ->member('Osa')->speaks($lect);
 *     $world->rebuildGraphs();
 *
 * Every entity gets a slug and a default English short name derived from its
 * name. Call `rebuildGraphs()` after adding nodes and edges, before reading
 * kinds or the closure.
 *
 * Nothing here writes geometry. A test that needs some must wind it as d3
 * expects (see CLAUDE.md): a ring wound the wrong way is the whole sphere
 * minus the shape.
 */
class WorldBuilder
{
    private ?Area $area = null;

    private int $code = 0;

    private ?Continent $continent = null;

    private ?Polity $last = null;

    private ?Region $region = null;

    private ?Polity $union = null;

    public function area(string $name, ?string $quarter = null): static
    {
        $quarterId = $quarter === null ? null : $this->named(Quarter::create([
            'slug' => Str::slug($quarter),
            'regionId' => $this->currentRegion()->id,
        ]), $quarter)->id;

        $this->area = $this->named(Area::create(['slug' => Str::slug($name), 'quarterId' => $quarterId]), $name);

        return $this;
    }

    public function confederation(string $name, ?string $code = null, array $attributes = []): static
    {
        return $this->union(PolityKind::Confederation, $name, $code, $attributes);
    }

    /** A dependency of `$of`, placed in the current area and region. */
    public function dependency(string $name, Polity $of, ?string $code = null, array $attributes = []): static
    {
        return $this->polity(PolityKind::Dependency, $name, $code, [
            'parentId' => $of->id,
            'areaId' => $this->currentArea()->id,
            'regionId' => $this->currentRegion()->id,
            ...$attributes,
        ]);
    }

    public function epidoxy(string $name): Epidoxy
    {
        return $this->node(Epidoxy::class, NodeLevel::Epidoxy, $name);
    }

    public function federation(string $name, ?string $code = null, array $attributes = []): static
    {
        return $this->union(PolityKind::Federation, $name, $code, $attributes);
    }

    public function follows(Faith $sect): static
    {
        return $this->assign(Dimension::Religions, $sect);
    }

    /** A language group; `$color` is six hex digits for its map colour. */
    public function group(string $name, array $parents = [], ?string $color = null): Languoid
    {
        $group = $this->node(Languoid::class, NodeLevel::Group, $name, $parents);
        if ($color !== null) {
            $group->style()->create(['color' => $color]);
        }

        return $group;
    }

    public function holds(Epidoxy $epidoxy): static
    {
        return $this->assign(Dimension::Epidoxies, $epidoxy);
    }

    public function independency(string $name, ?string $code = null, array $attributes = []): static
    {
        return $this->topLevel(PolityKind::Independency, $name, $code, $attributes);
    }

    public function language(string $name, array $parents = []): Languoid
    {
        return $this->node(Languoid::class, NodeLevel::Language, $name, $parents);
    }

    /** The polity created last. */
    public function lastPolity(): Polity
    {
        return $this->last ?? throw new LogicException('No polity has been created yet.');
    }

    public function mandate(string $name, ?string $code = null, array $attributes = []): static
    {
        return $this->topLevel(PolityKind::Mandate, $name, $code, $attributes);
    }

    /** A member of the union created last. It takes its placement from the union. */
    public function member(string $name, PolityKind $kind = PolityKind::Codependency, ?string $code = null, array $attributes = []): static
    {
        $union = $this->union ?? throw new LogicException("No union to hold the member $name.");
        $this->polity($kind, $name, $code, ['parentId' => $union->id, ...$attributes]);
        $this->union = $union;

        return $this;
    }

    /** Gives the polity created last an official name. */
    public function officially(string $name, GrammaticalNumber $number = GrammaticalNumber::None): static
    {
        $this->lastPolity()->names()->create(['kind' => NameKind::Official, 'text' => $name, 'grammaticalNumber' => $number]);

        return $this;
    }

    /** Rebuilds every taxonomy's closure and derived kinds. */
    public function rebuildGraphs(): void
    {
        foreach (Dimension::taxonomies() as $dimension) {
            (new NodeGraph)->rebuild($dimension);
        }
    }

    /**
     * A region, on a continent and landmass created with the first region.
     * `$color` is six hex digits; without it the map derives one.
     */
    public function region(string $name, ?string $color = null): static
    {
        if ($this->continent === null) {
            $landmass = $this->named(Landmass::create(['slug' => 'ecumina']), 'Ecumina');
            $this->continent = $this->named(Continent::create(['slug' => 'africa', 'landmassId' => $landmass->id]), 'Africa');
        }

        $this->region = $this->named(Region::create([
            'slug' => Str::slug($name),
            'continentId' => $this->continent->id,
            'color' => $color,
        ]), $name);
        $this->area = null;

        return $this;
    }

    public function religion(string $name): Faith
    {
        return $this->node(Faith::class, NodeLevel::Religion, $name);
    }

    public function script(string $name, array $typology = []): Script
    {
        $script = $this->node(Script::class, NodeLevel::Script, $name);
        if ($typology !== []) {
            $script->typology()->create($typology);
        }

        return $script;
    }

    public function sect(string $name, Faith $of): Faith
    {
        return $this->node(Faith::class, NodeLevel::Sect, $name, [$of]);
    }

    /** A polity's language: its own, or a union's lingua franca. */
    public function speaks(Languoid $languoid): static
    {
        $role = $this->lastPolity()->kind->isFederal() ? AssignmentRole::LinguaFranca : AssignmentRole::Primary;

        return $this->assign(Dimension::Languages, $languoid, $role);
    }

    public function writes(Script $script): static
    {
        return $this->assign(Dimension::Scripts, $script);
    }

    private function assign(Dimension $dimension, Node $node, AssignmentRole $role = AssignmentRole::Primary): static
    {
        $this->lastPolity()->assignments()->create([
            'dimension' => $dimension,
            'role' => $role,
            'rank' => 1,
            'nodeId' => $node->id,
        ]);

        return $this;
    }

    private function currentArea(): Area
    {
        return $this->area ?? throw new LogicException('Call area() before placing a polity.');
    }

    private function currentRegion(): Region
    {
        return $this->region ?? throw new LogicException('Call region() before area().');
    }

    /**
     * @template T of Model
     *
     * @param  T  $model
     * @return T
     */
    private function named(Model $model, string $name, GrammaticalNumber $number = GrammaticalNumber::None): Model
    {
        $model->names()->create(['kind' => NameKind::Short, 'text' => $name, 'grammaticalNumber' => $number]);

        return $model;
    }

    /**
     * @template T of Node
     *
     * @param  class-string<T>  $class
     * @param  Node[]  $parents
     * @return T
     */
    private function node(string $class, NodeLevel $level, string $name, array $parents = []): Node
    {
        $node = $this->named($class::create(['slug' => Str::slug($name), 'level' => $level]), $name);
        foreach ($parents as $parent) {
            $node->parents()->attach($parent);
        }

        return $node;
    }

    /** `grammaticalNumber` in `$attributes` goes to the short name. */
    private function polity(PolityKind $kind, string $name, ?string $code, array $attributes): static
    {
        $number = $attributes['grammaticalNumber'] ?? GrammaticalNumber::None;
        unset($attributes['grammaticalNumber']);

        $this->last = $this->named(Polity::create([
            'slug' => Str::slug($name),
            'kind' => $kind,
            'code' => $code ?? sprintf('X%02d', ++$this->code),
            ...$attributes,
        ]), $name, $number);
        $this->union = null;

        return $this;
    }

    private function topLevel(PolityKind $kind, string $name, ?string $code, array $attributes): static
    {
        return $this->polity($kind, $name, $code, [
            'areaId' => $this->currentArea()->id,
            'regionId' => $this->currentRegion()->id,
            ...$attributes,
        ]);
    }

    private function union(PolityKind $kind, string $name, ?string $code, array $attributes): static
    {
        $this->topLevel($kind, $name, $code, $attributes);
        $this->union = $this->last;

        return $this;
    }
}
