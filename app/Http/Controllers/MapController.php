<?php

namespace App\Http\Controllers;

use App\Models\Culture;
use App\Models\Dependency;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class MapController extends BaseController
{
    public function data(Request $request)
    {
        $perPage = (int) $request->query('per_page', 100);
        $page = (int) $request->query('page', 1);

        // Paginate cultures with only the relations we need for the page
        $query = Culture::with([
            'languoid.source',
            'script',
            'state.geometries' => function ($q) {
                $q->where('resolution', 'low')
                    ->select(['id', 'territory_id', 'territory_type', 'land']);
            },
        ])->orderBy('slug');

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $cultures = $paginator->items();

        // Collect start languoid ids referenced on this page
        $startIds = collect($cultures)->pluck('languoid.id')->filter()->unique()->values()->all();

        // We'll collect genuses per start languoid id: startId => [genusId, ...]
        $startGenusMap = [];

        if (! empty($startIds)) {
            $placeholders = implode(',', array_fill(0, count($startIds), '?'));

            // Recursive CTE walks ancestors up to depth 12 and carries the immediate child
            // (next_down) used to reach each ancestor. When the ancestor has no parent
            // (i.e. is a family), next_down is the immediate child under that family
            // => the genus. We therefore only select start_id and next_down (genus_id).
            $sql = "WITH RECURSIVE ancestors AS (
                SELECT ll.child_languoid_id AS start_id,
                       ll.parent_languoid_id AS ancestor_id,
                       ll.child_languoid_id    AS next_down,
                       1 AS depth
                FROM languoids_languoids ll
                WHERE ll.child_languoid_id IN ($placeholders)

                UNION ALL

                SELECT a.start_id,
                       ll.parent_languoid_id AS ancestor_id,
                       ll.child_languoid_id  AS next_down,
                       a.depth + 1 AS depth
                FROM languoids_languoids ll
                JOIN ancestors a ON ll.child_languoid_id = a.ancestor_id
                WHERE a.depth < 12
            )
            SELECT a.start_id, a.next_down AS genus_id
            FROM ancestors a
            LEFT JOIN languoids_languoids possible_parent ON possible_parent.child_languoid_id = a.ancestor_id
            WHERE possible_parent.child_languoid_id IS NULL
            ";

            $rows = DB::select($sql, $startIds);

            foreach ($rows as $r) {
                $start = (int) $r->start_id;
                $genus = isset($r->genus_id) ? (int) $r->genus_id : null;
                if ($genus !== null) {
                    $startGenusMap[$start][] = $genus;
                }
            }

            // Deduplicate genus ids per start
            foreach ($startGenusMap as $sid => $ids) {
                $startGenusMap[$sid] = array_values(array_unique($ids));
            }
        }

        // Determine which Languoid ids we must load to render the page
        /*$neededLanguoidIds = [];
        foreach ($startGenusMap as $start => $subGroupIds) {
            $neededLanguoidIds[] = $start;
            foreach ($subGroupIds as $g) {
                $neededLanguoidIds[] = $g;
            }
        }
        $neededLanguoidIds = array_values(array_unique($neededLanguoidIds));*/

        // Load only the needed Languoid models (with source)
        /*$languoids = [];
        if (! empty($neededLanguoidIds)) {
            $languoids = Languoid::with('source')->whereIn('id', $neededLanguoidIds)->get()->keyBy('id');
        }*/

        // Build payload for the page
        $payload = [];
        foreach ($cultures as $culture) {
            $l = $culture->languoid;
            $languoidData = [];
            $subGroupIds = [];

            if ($l) {
                $name = $l->name;
                // if $name has a space then set $name to the part after the last space
                if (strpos($name, ' ') !== false) {
                    $name = substr($name, strrpos($name, ' ') + 1);
                }

                $languoidData = [
                    'id' => $l->id,
                    'slug' => $l->slug,
                    'name' => $name,
                    'code' => $l->source->isoCode ?? null,
                ];

                $subGroupIds = $startGenusMap[$l->id] ?? [];
            }

            $name = $culture->state ? $culture->state->name->name : '';
            $countryName = '';
            if ($culture->state->federalState) {
                $countryName = $culture->state->federalState->name->name;
            } elseif ($culture->state instanceof Dependency) {
                $countryName = $culture->state->country->state->name->name;
            }

            $payload[] = [
                'id' => $culture->id,
                'name' => $name,
                'countryName' => $countryName,
                'slug' => $culture->state ? $culture->state->slug : null,
                'geometry' => $culture->state && $culture->state->geometries->count() > 0 ? ['land' => $culture->state->geometries[0]->land] : [],
                'languoid' => $languoidData,
                'script' => $culture->script?->name,
                // families intentionally omitted here; only genuses are returned
                'subGroups' => $subGroupIds,
            ];
        }

        return response()->json([
            'data' => $payload,
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function map(string $aspect = null)
    {
        $groups = collect();
        $cultures = collect();
        switch ($aspect) {
            case 'languages':
                $languoids = DB::table('languoids')
                    ->leftJoin('languoid_representations', 'languoids.id', '=', 'languoid_representations.languoid_id')
                    ->leftJoin('languoid_sources', 'languoids.id', '=', 'languoid_sources.languoid_id')
                    ->select('languoids.id', 'languoids.slug', 'languoids.name', 'languoid_sources.iso_code', 'languoid_representations.color')
                    ->get()
                    ->keyBy('id');
                $relations = DB::table('languoids_languoids')->get();

                $parentIds = $relations->groupBy('child_languoid_id')->map(fn ($group) => $group->pluck('parent_languoid_id'));
                $childIds = $relations->groupBy('parent_languoid_id')->map(fn ($group) => $group->pluck('child_languoid_id'));

                $groups = $languoids
                    ->filter(fn ($languoid) => empty($parentIds->get($languoid->id) ?? []))
                    ->map(fn ($languoid) => [
                        'id' => $languoid->id,
                        'slug' => $languoid->slug,
                        'name' => $languoid->name,
                        'color' => $languoid->color ? Str::padLeft(dechex($languoid->color), 6, '0') : Str::substr(md5($languoid->name), 0, 6),
                        'subGroups' => ($childIds->get($languoid->id) ?? collect())->map(fn ($childId) => [
                            'id' => $childId,
                            'slug' => $languoids[$childId]->slug,
                            'name' => $languoids[$childId]->name,
                        ]),
                    ]);
                $subGroupIds = $groups->flatMap(fn ($group) => $group['subGroups'])->map(fn ($subGroup) => $subGroup['id'])->values();

                $territories = DB::table('cultures')
                    ->join('scripts', 'cultures.script_id', '=', 'scripts.id')
                    ->select('cultures.id', 'cultures.slug', 'cultures.languoid_id', 'scripts.name as scriptName')
                    ->get();

                $cultures = $territories->map(function ($territory) use ($languoids, $subGroupIds, $parentIds) {
                    $languoid = $languoids->get($territory->languoid_id);

                    return [
                        'id' => $territory->id,
                        'slug' => $territory->slug,
                        //'name' => $culture->state?->name?->name ?? null,
                        'languoid' => $languoid ? [
                            'id' => $languoid->id,
                            'slug' => $languoid->slug,
                            'name' => strpos($languoid->name, ' ') !== false ? substr($languoid->name, strrpos($languoid->name, ' ') + 1) : $languoid->name,
                            'code' => $languoid->iso_code,
                        ] : [],
                        'script' => $territory->scriptName,
                        'subGroups' => $languoid ? $this->findSubGroups($languoid->id, $subGroupIds, $parentIds) : [],
                    ];
                });

                break;
            case 'regions':
                $territories = DB::table('cultures')
                    ->leftJoin('unitary_states', fn (JoinClause $join) => $join->on('unitary_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'unitary_state\'')))
                    ->leftJoin('federated_states', fn (JoinClause $join) => $join->on('federated_states.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'federated_state\'')))
                    ->leftJoin('federal_states', fn (JoinClause $join) => $join->on('federal_states.id', '=', 'federated_states.federal_state_id'))
                    ->leftJoin('dependencies', fn (JoinClause $join) => $join->on('dependencies.id', '=', 'cultures.state_id')->on('cultures.state_type', '=', DB::raw('\'dependency\'')))
                    ->leftJoin('countries as federal_state_countries', fn (JoinClause $join) => $join->on('federal_state_countries.state_id', '=', 'federal_states.id')->on('federal_state_countries.state_type', '=', DB::raw('\'federal_state\'')))
                    ->leftJoin('countries as unitary_state_countries', fn (JoinClause $join) => $join->on('unitary_state_countries.state_id', '=', 'unitary_states.id')->on('unitary_state_countries.state_type', '=', DB::raw('\'unitary_state\'')))
                    ->whereIn('cultures.state_type', ['unitary_state', 'federated_state', 'dependency'])
                    ->select('cultures.id', DB::raw('coalesce(dependencies.region_id, federal_state_countries.region_id, unitary_state_countries.region_id) as region_id'), DB::raw('coalesce(dependencies.area_id, federal_state_countries.area_id, unitary_state_countries.area_id) as area_id'))
                    ->get();

                $regions = DB::table('regions')
                    ->join('territory_names', fn (JoinClause $join) => $join->on('territory_names.territory_id', '=', 'regions.id')->on('territory_names.territory_type', '=', DB::raw('\'region\'')))
                    ->leftJoin('territory_representations', fn (JoinClause $join) => $join->on('territory_representations.territory_id', '=', 'regions.id')->on('territory_representations.territory_type', '=', DB::raw('\'region\'')))
                    ->select('regions.id', 'regions.slug', 'territory_names.name', 'territory_representations.color')
                    ->get();
                $subGroups = DB::table('countries')
                    ->select('countries.region_id', 'countries.area_id')
                    ->distinct()
                    ->union(DB::table('dependencies')
                        ->select('dependencies.region_id', 'dependencies.area_id')
                        ->distinct())
                    ->get()
                    ->groupBy('region_id');
                $groups = $regions->map(fn ($region) => [
                    'id' => $region->id,
                    'slug' => $region->slug,
                    'name' => $region->name,
                    'color' => $region->color ? Str::padLeft(dechex($region->color), 6, '0') : Str::substr(md5($region->name), 0, 6),
                    'subGroups' => ($subGroups->get($region->id) ?? [])->map(fn ($subGroup) => ['id' => $subGroup->area_id])->values()->all(),
                ]);

                $cultures = $territories->map(fn ($territory) => [
                    'id' => $territory->id,
                    'groups' => [$territory->region_id],
                    'subGroups' => [$territory->area_id],
                ]);

                break;
        }

        return Inertia::render('ExploreMap', [
            'groups' => $groups->values()->all(),
            'cultures' => $cultures->values()->all(),
            'aspect' => $aspect ?? '',
        ]);
    }

    private function findSubGroups(int $startId, Collection $subGroupIds, Collection $parentIds): array
    {
        $subGroups = collect();
        $stack = [$startId];
        $visited = [];

        while (! empty($stack)) {
            $id = array_pop($stack);
            if (isset($visited[$id])) {
                continue;
            }

            $visited[$id] = true;

            if ($subGroupIds->contains($id)) {
                $subGroups->push($id);
            } else {
                foreach ($parentIds[$id] ?? [] as $parentId) {
                    $stack[] = $parentId;
                }
            }
        }

        return $subGroups->unique()->values()->all();
    }
}
