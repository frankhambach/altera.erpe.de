<?php

namespace App\Map;

use App\Enums\AssignmentRole;
use App\Enums\Dimension;
use App\Enums\PolityKind;
use App\Support\JoinsNames;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The globe's data for one dimension, in the vocabulary every dimension
 * shares: groups with their subgroups, and the drawn polities with the groups
 * and subgroups they belong to. Nothing downstream learns what a group is.
 *
 * Queries bypass Eloquent: this runs over every polity on each map load.
 */
class DimensionMap
{
    use JoinsNames;

    /**
     * @return array{groups: array[], polities: array[]}
     */
    public function build(Dimension $dimension): array
    {
        [$groups, $polities] = match ($dimension) {
            Dimension::Federations => $this->federations(),
            Dimension::Regions => $this->regions(),
            Dimension::Languages => $this->taxonomy($dimension, $this->decorateLanguages(...)),
            Dimension::Scripts => $this->taxonomy($dimension, $this->decorateScripts(...)),
            Dimension::Religions => $this->taxonomy($dimension, $this->decorateReligions(...)),
            Dimension::Epidoxies => $this->taxonomy($dimension),
        };

        return [
            'groups' => $groups->values()->all(),
            'polities' => $polities->values()->all(),
        ];
    }

    /** The drawn polities: everything but unions, whose land is their members'. */
    private function atomicPolities(): Builder
    {
        return DB::table('polities')
            ->whereNotIn('polities.kind', array_map(
                fn (PolityKind $kind) => $kind->value,
                array_filter(PolityKind::cases(), fn (PolityKind $kind) => $kind->isFederal()),
            ));
    }

    /** Six hex digits: the stored colour, else one derived from the name. */
    private function color(?string $stored, ?string $name): string
    {
        return $stored ?? Str::substr(md5($name ?? ''), 0, 6);
    }

    /**
     * Adds each polity's language in the tooltip's short form, and the
     * script it writes.
     */
    private function decorateLanguages(Collection $groups, Collection $polities): array
    {
        $languoids = DB::table('nodes')
            ->leftJoin('sources', 'sources.node_id', '=', 'nodes.id')
            ->leftJoin('languoid_sources', 'languoid_sources.source_id', '=', 'sources.id')
            ->where('nodes.dimension', Dimension::Languages->value)
            ->whereIn('nodes.id', $polities->pluck('nodeId')->filter()->unique()->values())
            ->tap(fn (Builder $query) => $this->joinName($query, 'node_names', 'node', 'nodes.id'))
            ->select('nodes.id', 'nodes.slug', 'node_names.text as name', 'languoid_sources.iso_code')
            ->get()
            ->keyBy('id');

        $scripts = $this->primaryNodeNames(Dimension::Scripts);

        $polities = $polities->map(function (array $polity) use ($languoids, $scripts) {
            $languoid = $languoids->get($polity['nodeId']);
            $polity['languoid'] = $languoid ? [
                'id' => $languoid->id,
                'slug' => $languoid->slug,
                'name' => Str::afterLast($languoid->name, ' '),
                'code' => $languoid->iso_code,
            ] : null;
            $polity['script'] = $scripts->get($polity['id']);

            return $polity;
        });

        return [$groups, $polities];
    }

    /** Adds each polity's epidoxy, which the religions tooltip names. */
    private function decorateReligions(Collection $groups, Collection $polities): array
    {
        $epidoxies = $this->primaryNodeNames(Dimension::Epidoxies);

        return [$groups, $polities->map(fn (array $polity) => [...$polity, 'epidoxy' => $epidoxies->get($polity['id'])])];
    }

    /** Adds each script's ISO 15924 code and its type to its group. */
    private function decorateScripts(Collection $groups, Collection $polities): array
    {
        $details = DB::table('nodes')
            ->leftJoin('script_typologies', 'script_typologies.node_id', '=', 'nodes.id')
            ->leftJoin('sources', 'sources.node_id', '=', 'nodes.id')
            ->leftJoin('script_sources', 'script_sources.source_id', '=', 'sources.id')
            ->where('nodes.dimension', Dimension::Scripts->value)
            ->select('nodes.id', 'script_sources.iso_code', 'script_typologies.type')
            ->get()
            ->keyBy('id');

        $groups = $groups->map(fn (array $group) => [
            'id' => $group['id'],
            'slug' => $group['slug'],
            'name' => $group['name'],
            'code' => $details->get($group['id'])?->iso_code,
            'color' => $group['color'],
            'type' => $details->get($group['id'])?->type,
            'subGroups' => $group['subGroups'],
        ]);

        return [$groups, $polities];
    }

    /**
     * Groups are the unions, grey until highlighted. Members belong to their
     * union; a union's dependency lies apart from it and belongs to none.
     */
    private function federations(): array
    {
        $groups = DB::table('polities')
            ->whereIn('polities.kind', [PolityKind::Federation->value, PolityKind::Confederation->value])
            ->tap(fn (Builder $query) => $this->joinName($query, 'polity_names', 'polity', 'polities.id'))
            ->orderBy('polities.id')
            ->select('polities.id', 'polities.slug', 'polity_names.text as name')
            ->get()
            ->map(fn (object $polity) => [
                'id' => $polity->id,
                'slug' => $polity->slug,
                'name' => $polity->name,
                'color' => 'ababab',
                'subGroups' => [],
            ]);

        $members = array_map(
            fn (PolityKind $kind) => $kind->value,
            array_filter(PolityKind::cases(), fn (PolityKind $kind) => $kind->isMember()),
        );
        $polities = $this->atomicPolities()
            ->leftJoin('flags', 'flags.polity_id', '=', 'polities.id')
            ->orderBy('polities.id')
            ->select('polities.id', 'polities.kind', 'polities.parent_id', 'flags.shape')
            ->get()
            ->map(fn (object $polity) => [
                'id' => $polity->id,
                'flag' => ['shape' => $polity->shape],
                'groups' => in_array($polity->kind, $members, true) ? [$polity->parent_id] : [],
                'subGroups' => [],
            ]);

        return [$groups, $polities];
    }

    /**
     * Polity id => the name of its primary node in `$dimension`.
     *
     * @return Collection<int, string>
     */
    private function primaryNodeNames(Dimension $dimension): Collection
    {
        return DB::table('assignments')
            ->where('assignments.dimension', $dimension->value)
            ->where('assignments.role', AssignmentRole::Primary->value)
            ->where('assignments.rank', 1)
            ->tap(fn (Builder $query) => $this->joinName($query, 'node_names', 'node', 'assignments.node_id'))
            ->pluck('node_names.text', 'assignments.polity_id');
    }

    /**
     * Groups are the regions, subgroups the areas within them. A member lies
     * where its union lies.
     */
    private function regions(): array
    {
        $areas = DB::table('polities')
            ->whereNotNull('polities.area_id')
            ->join('areas', 'areas.id', '=', 'polities.area_id')
            ->leftJoin('quarters', 'quarters.id', '=', 'areas.quarter_id')
            ->tap(fn (Builder $query) => $this->joinName($query, 'area_names', 'area', 'areas.id'))
            ->tap(fn (Builder $query) => $this->joinName($query, 'quarter_names', 'quarter', 'quarters.id'))
            ->select('polities.region_id', 'polities.area_id', 'area_names.text as area_name', 'quarter_names.text as quarter_name')
            ->distinct()
            ->orderBy('polities.area_id')
            ->get()
            ->groupBy('region_id');

        $groups = DB::table('regions')
            ->join('continents', 'continents.id', '=', 'regions.continent_id')
            ->tap(fn (Builder $query) => $this->joinName($query, 'region_names', 'region', 'regions.id'))
            ->tap(fn (Builder $query) => $this->joinName($query, 'continent_names', 'continent', 'continents.id'))
            ->tap(fn (Builder $query) => $this->joinName($query, 'landmass_names', 'landmass', 'continents.landmass_id'))
            ->orderBy('regions.id')
            ->select('regions.id', 'regions.slug', 'regions.color', 'region_names.text as name',
                'continent_names.text as continent_name', 'landmass_names.text as landmass_name')
            ->get()
            ->map(fn (object $region) => [
                'id' => $region->id,
                'slug' => $region->slug,
                'name' => $region->name,
                'continentName' => $region->continent_name,
                'landmassName' => $region->landmass_name,
                'color' => $this->color($region->color, $region->name),
                'subGroups' => $areas->get($region->id, collect())->map(fn (object $area) => [
                    'id' => $area->area_id,
                    'name' => $area->area_name,
                    'quarterName' => $area->quarter_name,
                ])->values()->all(),
            ]);

        $polities = $this->atomicPolities()
            ->leftJoin('polities as parents', 'parents.id', '=', 'polities.parent_id')
            ->orderBy('polities.id')
            ->select('polities.id',
                DB::raw('coalesce(polities.region_id, parents.region_id) as region_id'),
                DB::raw('coalesce(polities.area_id, parents.area_id) as area_id'))
            ->get()
            ->map(fn (object $polity) => [
                'id' => $polity->id,
                'groups' => [$polity->region_id],
                'subGroups' => [$polity->area_id],
            ]);

        return [$groups, $polities];
    }

    /**
     * Groups are the roots of the dimension's graph, subgroups their
     * children. A polity belongs to the subgroups its primary node descends
     * from, itself included; a creole can descend from several. A polity
     * whose node is itself a root, as every script is, belongs to that group
     * directly.
     *
     * `$decorate` receives the groups and polities and returns both with
     * whatever the dimension's tooltip reads. A polity's `nodeId` is there for
     * it and removed afterwards.
     *
     * @param  (Closure(Collection, Collection): array{Collection, Collection})|null  $decorate
     */
    private function taxonomy(Dimension $dimension, ?Closure $decorate = null): array
    {
        // Plain arrays from here on: grouping a few thousand rows with
        // collections costs more than the queries.
        $nodes = [];
        foreach (DB::table('nodes')
            ->leftJoin('node_styles', 'node_styles.node_id', '=', 'nodes.id')
            ->where('nodes.dimension', $dimension->value)
            ->tap(fn (Builder $query) => $this->joinName($query, 'node_names', 'node', 'nodes.id'))
            ->orderBy('nodes.id')
            ->select('nodes.id', 'nodes.slug', 'node_names.text as name', 'node_styles.color')
            ->get() as $node) {
            $nodes[$node->id] = $node;
        }

        $childIds = [];
        $hasParent = [];
        foreach (DB::table('node_edges')
            ->join('nodes', 'nodes.id', '=', 'node_edges.child_id')
            ->where('nodes.dimension', $dimension->value)
            ->orderBy('node_edges.child_id')
            ->get(['node_edges.parent_id', 'node_edges.child_id']) as $edge) {
            $childIds[$edge->parent_id][] = $edge->child_id;
            $hasParent[$edge->child_id] = true;
        }

        $roots = array_diff_key($nodes, $hasParent);
        $groups = collect($roots)->map(fn (object $root) => [
            'id' => $root->id,
            'slug' => $root->slug,
            'name' => $root->name,
            'color' => $this->color($root->color, $root->name),
            'subGroups' => array_map(fn (int $childId) => [
                'id' => $childId,
                'slug' => $nodes[$childId]->slug,
                'name' => $nodes[$childId]->name,
            ], $childIds[$root->id] ?? []),
        ]);

        $subGroupIds = [];
        foreach (array_keys($roots) as $rootId) {
            foreach ($childIds[$rootId] ?? [] as $childId) {
                $subGroupIds[$childId] = true;
            }
        }

        // One query for every polity's subgroups: the ancestors, itself
        // included, of each assigned node that sit directly below a root. A
        // flat dimension, such as scripts, has none to look for.
        $subGroupsByNode = [];
        if ($subGroupIds !== []) {
            foreach (DB::table('node_ancestors')
                ->whereIn('node_ancestors.ancestor_id', array_keys($subGroupIds))
                ->whereIn('node_ancestors.descendant_id', fn ($query) => $query
                    ->select('node_id')
                    ->from('assignments')
                    ->where('dimension', $dimension->value)
                    ->where('role', AssignmentRole::Primary->value))
                ->orderBy('node_ancestors.ancestor_id')
                ->get(['node_ancestors.descendant_id', 'node_ancestors.ancestor_id']) as $row) {
                $subGroupsByNode[$row->descendant_id][] = $row->ancestor_id;
            }
        }

        $polities = $this->atomicPolities()
            ->leftJoin('assignments', fn (JoinClause $join) => $join
                ->on('assignments.polity_id', '=', 'polities.id')
                ->where('assignments.dimension', '=', $dimension->value)
                ->where('assignments.role', '=', AssignmentRole::Primary->value)
                ->where('assignments.rank', '=', 1))
            ->orderBy('polities.id')
            ->select('polities.id', 'polities.slug', 'assignments.node_id')
            ->get()
            ->map(function (object $polity) use ($roots, $subGroupsByNode) {
                $entry = ['id' => $polity->id, 'slug' => $polity->slug, 'nodeId' => $polity->node_id];
                if ($polity->node_id !== null && isset($roots[$polity->node_id])) {
                    $entry['groups'] = [$polity->node_id];
                }
                $entry['subGroups'] = $subGroupsByNode[$polity->node_id] ?? [];

                return $entry;
            });

        if ($decorate) {
            [$groups, $polities] = $decorate($groups, $polities);
        }

        return [$groups, $polities->map(function (array $polity) {
            unset($polity['nodeId']);

            return $polity;
        })];
    }
}
